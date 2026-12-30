<?php

namespace App\Customers;

use App\Enums\AuditAction;
use App\Models\Activity;
use App\Models\AuditEvent;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\CustomerDistinction;
use App\Models\CustomerReference;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Merges a customer into another one, when a person has compared them and confirmed it. The contacts, notes, references
 * and tags move to the remaining customer. The other one is kept with its details but is no longer listed: its id leads
 * to the remaining customer, so that references in other applications keep working.
 */
final class Merge
{
    /** The details of which the person chooses one or the other. */
    public const FIELDS = ['name', 'kind', 'business_id', 'customer_number', 'email', 'phone', 'website', 'address', 'billing_address', 'billing_email', 'payment_term_days', 'category_id', 'notes'];

    public function __construct(private readonly CustomerWriter $writer) {}

    /** Whether the two can be merged: different ones, neither merged before, and not example data with real data. */
    public static function allowed(Customer $remaining, Customer $other): bool
    {
        return $remaining->id !== $other->id && ! $remaining->isMerged() && ! $other->isMerged() && $remaining->demo === $other->demo;
    }

    /**
     * The details that differ, with the one that is suggested: the remaining customer's, or the other's when it has none.
     *
     * @return array<string, bool> By field: true suggests the other customer's detail.
     */
    public static function differences(Customer $remaining, Customer $other): array
    {
        $differences = [];
        foreach (self::FIELDS as $field) {
            $own = $remaining->getAttribute($field);
            $theirs = $other->getAttribute($field);
            if ($own !== $theirs && ! (self::blank($own) && self::blank($theirs))) {
                $differences[$field] = self::blank($own);
            }
        }

        return $differences;
    }

    /** @param list<string> $fromOther The fields whose detail is taken from the other customer. */
    public function run(Customer $remaining, Customer $other, array $fromOther, User $user): void
    {
        DB::transaction(function () use ($remaining, $other, $fromOther, $user) {
            // Locked, so that two merges at the same time cannot make a ring.
            $locked = Customer::query()->whereKey([$remaining->id, $other->id])->orderBy('id')->lockForUpdate()->get();
            abort_if($locked->contains(fn (Customer $c) => $c->isMerged()), 409);

            $data = [];
            foreach (array_intersect(self::FIELDS, $fromOther) as $field) {
                $data[$field] = $other->getAttribute($field);
            }
            $tags = $remaining->tags->merge($other->tags)->pluck('name')->unique()->values()->all();
            $remaining->fill($data);
            $changed = array_values(array_intersect(array_keys($remaining->getDirty()), $remaining->getFillable()));
            $remaining->save();
            $this->writer->tags($remaining, array_values($tags));

            // A contact that is there already stays with the merged customer.
            $same = fn (Contact $a, Contact $b) => [$a->name, $a->title, $a->email, $a->phone] === [$b->name, $b->title, $b->email, $b->phone];
            $own = $remaining->contacts()->get();
            foreach ($other->contacts()->get() as $contact) {
                if (! $own->contains(fn (Contact $c) => $same($c, $contact))) {
                    $contact->forceFill(['customer_id' => $remaining->id, 'is_primary' => false])->save();
                }
            }
            CustomerWriter::ensurePrimary($remaining->id);
            Activity::query()->where('customer_id', $other->id)->toBase()->update(['customer_id' => $remaining->id]);
            CustomerReference::query()->where('customer_id', $other->id)->toBase()->update(['customer_id' => $remaining->id]);
            CustomerDistinction::query()->where('customer_id', $other->id)->orWhere('other_id', $other->id)->delete();

            // Customers that were merged into the other one earlier lead straight to the remaining one.
            Customer::query()->where('merged_into_id', $other->id)->toBase()->update(['merged_into_id' => $remaining->id]);
            $other->forceFill(['merged_into_id' => $remaining->id, 'merged_at' => now()])->save();

            AuditEvent::record(AuditAction::Merged, $user, $remaining, $changed, $other->id);
        });
    }

    private static function blank(mixed $value): bool
    {
        return $value === null || $value === '';
    }
}
