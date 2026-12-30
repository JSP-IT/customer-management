<?php

namespace App\Import;

use App\Models\Customer;
use App\Models\CustomerImportRow;
use App\Models\Tag;

/**
 * Compares a row of a finished import with the customer as it is now: the details that the source has and that are
 * missing or different here, also those that were left out because they were not valid.
 */
final class Comparison
{
    /** @return list<string> Names of fields, in the order of Details::FIELDS. */
    public static function differences(CustomerImportRow $row): array
    {
        $customer = $row->customer;
        if ($customer === null) {
            return [];
        }
        $leftOut = $row->warningCodes();

        return array_values(array_filter(
            array_keys(Details::FIELDS),
            fn (string $field) => in_array('left_out:'.$field, $leftOut, true)
                || (isset($row->details[$field]) && ! self::same($customer, $field, $row->details)),
        ));
    }

    /** @param  array<string, string>  $details */
    private static function same(Customer $customer, string $field, array $details): bool
    {
        $value = $details[$field];
        $contact = $customer->contacts->first(fn ($c) => self::equal($c->name, $details['contact_name'] ?? ''));

        return match ($field) {
            'kind' => $customer->kind->value === $value,
            'category' => self::equal($customer->category?->name, $value),
            'tags' => array_udiff(Tag::parse($value), $customer->tags->pluck('name')->all(), fn (string $a, string $b) => mb_strtolower($a) <=> mb_strtolower($b)) === [],
            'contact_name' => $contact !== null,
            'contact_title' => $contact?->title === $value,
            'contact_email' => $contact?->email === $value,
            'contact_phone' => $contact?->phone === $value,
            // The reference to the source is shown on the customer's page.
            'source_app', 'source_id', 'source_url' => true,
            default => (string) $customer->getAttribute($field) === $value,
        };
    }

    private static function equal(?string $one, string $other): bool
    {
        return mb_strtolower((string) $one) === mb_strtolower($other);
    }
}
