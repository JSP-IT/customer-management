<?php

namespace App\Customers;

use App\Enums\AuditAction;
use App\Models\AuditEvent;
use App\Models\Customer;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a customer permanently, when an administrator has confirmed it: the customer with its contacts, notes and
 * references, the customers that were merged into it, and its rows in imports. The audit log keeps that a customer with
 * this id was deleted, by whom and when. It has never had the customer's details.
 */
final class Deletion
{
    public function run(Customer $customer, User $user): void
    {
        DB::transaction(function () use ($customer, $user) {
            $merged = $customer->merged()->pluck('id')->all();
            $ids = [$customer->id, ...$merged];
            DB::table('customer_import_rows')->whereIn('customer_id', $ids)->orWhereIn('match_id', $ids)->delete();
            Customer::query()->whereKey($merged)->get()->each(function (Customer $old) use ($customer, $user) {
                $old->delete();
                AuditEvent::record(AuditAction::Deleted, $user, $old, other: $customer->id);
            });
            $customer->delete();
            Tag::query()->whereDoesntHave('customers')->delete();
            AuditEvent::record(AuditAction::Deleted, $user, $customer);
        });
    }
}
