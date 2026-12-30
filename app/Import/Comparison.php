<?php

namespace App\Import;

use App\Models\CustomerImportRow;

/**
 * Compares a row of a finished import with the customer as it is now: the details that the source has and that are
 * missing or different here.
 */
final class Comparison
{
    private const FIELDS = ['name', 'business_id', 'customer_number', 'email', 'phone', 'website', 'address', 'billing_address', 'billing_email', 'payment_term_days', 'notes'];

    /** @return list<string> Names of fields. */
    public static function differences(CustomerImportRow $row): array
    {
        $customer = $row->customer;
        if ($customer === null) {
            return [];
        }
        $differences = [];
        foreach (self::FIELDS as $field) {
            if (isset($row->details[$field]) && (string) $customer->getAttribute($field) !== $row->details[$field]) {
                $differences[] = $field;
            }
        }
        if (isset($row->details['contact_name']) && ! $customer->contacts->contains(fn ($c) => mb_strtolower($c->name) === mb_strtolower($row->details['contact_name']))) {
            $differences[] = 'contact_name';
        }

        return $differences;
    }
}
