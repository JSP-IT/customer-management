<?php

namespace App\Customers;

use App\Enums\AuditAction;
use App\Models\AuditEvent;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Saves customers with their tags and main contact, and writes the audit log of it. */
final class CustomerWriter
{
    /**
     * @param  array<string, mixed>  $data  Columns of the customer.
     * @param  list<string>  $tags
     */
    public function create(array $data, array $tags, User $user, AuditAction $event = AuditAction::Created): Customer
    {
        return DB::transaction(function () use ($data, $tags, $user, $event) {
            $customer = new Customer($data);
            $customer->forceFill(['created_by' => $user->id])->save();
            $this->tags($customer, $tags);
            AuditEvent::record($event, $user, $customer);

            return $customer;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>|null  $tags  Null leaves the tags as they are.
     * @return list<string> The names of the changed fields.
     */
    public function update(Customer $customer, array $data, ?array $tags, User $user, AuditAction $event = AuditAction::Updated): array
    {
        return DB::transaction(function () use ($customer, $data, $tags, $user, $event) {
            $customer->fill($data);
            $changed = array_values(array_intersect(array_keys($customer->getDirty()), $customer->getFillable()));
            $customer->save();
            if ($tags !== null && $this->tags($customer, $tags)) {
                $changed[] = 'tags';
            }
            if ($changed !== []) {
                AuditEvent::record($event, $user, $customer, $changed);
            }

            return $changed;
        });
    }

    /**
     * Gives the customer exactly these tags; a new word becomes a tag, and a tag without customers is removed.
     *
     * @param  list<string>  $names
     */
    public function tags(Customer $customer, array $names): bool
    {
        $ids = [];
        // Compared here: SQLite's lower() does not know letters such as Ä.
        $known = $names === [] ? collect() : Tag::query()->get()->keyBy(fn (Tag $t) => mb_strtolower($t->name));
        foreach ($names as $name) {
            $tag = $known->get(mb_strtolower($name));
            if ($tag === null) {
                $tag = new Tag(['name' => $name]);
                $tag->forceFill(['demo' => $customer->demo])->save();
                $known->put(mb_strtolower($name), $tag);
            }
            $ids[$tag->id] = ['demo' => $customer->demo];
        }
        $changes = $customer->tags()->sync($ids);
        if ($changes['detached'] !== []) {
            Tag::query()->whereKey($changes['detached'])->whereDoesntHave('customers')->delete();
        }

        return $changes['attached'] !== [] || $changes['detached'] !== [];
    }

    /** Makes the contact the customer's main one, and only it. */
    public static function makePrimary(Contact $contact): void
    {
        Contact::query()->where('customer_id', $contact->customer_id)->whereKeyNot($contact->id)->where('is_primary', true)->update(['is_primary' => false]);
        if (! $contact->is_primary) {
            $contact->update(['is_primary' => true]);
        }
    }

    /** A customer with contacts always has a main one: the first of them, when there is none. */
    public static function ensurePrimary(int $customerId): void
    {
        $contacts = Contact::query()->where('customer_id', $customerId);
        if (! (clone $contacts)->where('is_primary', true)->exists()) {
            $contacts->orderBy('id')->first()?->update(['is_primary' => true]);
        }
    }
}
