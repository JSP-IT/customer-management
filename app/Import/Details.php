<?php

namespace App\Import;

use App\Customers\BusinessId;
use App\Models\Customer;
use App\Models\CustomerReference;
use App\Models\Tag;
use App\Support\Text;
use Egulias\EmailValidator\EmailValidator;
use Egulias\EmailValidator\Validation\RFCValidation;

/**
 * The details of a customer in an import: cleaned and checked, whatever the source. A row without a usable name is an
 * error and cannot be brought. Any other detail that is not valid is left out, and the row says which.
 */
final class Details
{
    /** The fields a column of a CSV file can have, with their greatest lengths. */
    public const FIELDS = [
        'name' => 200, 'kind' => 50, 'business_id' => 50, 'customer_number' => 40, 'email' => 255, 'phone' => 50, 'website' => 255,
        'address' => 500, 'billing_address' => 500, 'billing_email' => 255, 'payment_term_days' => 50, 'category' => 100, 'tags' => 1000,
        'notes' => 5000, 'contact_name' => 150, 'contact_title' => 100, 'contact_email' => 255, 'contact_phone' => 50,
        'source_app' => 40, 'source_id' => 80, 'source_url' => 500,
    ];

    private const MULTILINE = ['address', 'billing_address', 'notes'];

    private const EMAILS = ['email', 'billing_email', 'contact_email'];

    private const PERSON = ['person', 'private', 'private person', 'henkilö', 'yksityinen', 'yksityishenkilö', 'yksityisasiakas'];

    /**
     * @param  array<string, mixed>  $raw  Texts by field.
     * @return array{details: array<string, string>, errors: list<string>, warnings: list<string>}
     */
    public static function check(array $raw): array
    {
        $details = [];
        $warnings = [];
        $errors = [];
        foreach (self::FIELDS as $field => $max) {
            $value = is_string($raw[$field] ?? null) ? $raw[$field] : '';
            $clean = in_array($field, self::MULTILINE, true) ? Text::lines($value, $max) : Text::line($value, $max);
            $valid = $clean === '' ? trim($value) === '' : match (true) {
                in_array($field, self::EMAILS, true) => (new EmailValidator)->isValid($clean, new RFCValidation),
                $field === 'website' || $field === 'source_url' => Text::webAddress($clean) !== null || ($field === 'website' && Text::webAddress('https://'.$clean) !== null && str_contains($clean, '.')),
                $field === 'payment_term_days' => preg_match('/^\D*(\d{1,3})\D*$/u', $clean, $m) === 1 && (int) $m[1] <= Customer::MAX_PAYMENT_TERM,
                $field === 'source_app' => preg_match(CustomerReference::APP, $clean) === 1,
                $field === 'source_id' => preg_match(CustomerReference::RECORD_ID, $clean) === 1,
                $field === 'tags' => count(Tag::parse($clean)) <= Tag::MAX_PER_CUSTOMER && max([0, ...array_map(mb_strlen(...), Tag::parse($clean))]) <= Tag::MAX_LENGTH,
                default => true,
            };
            if (! $valid) {
                if ($field === 'name') {
                    $errors[] = 'name_invalid';
                } else {
                    $warnings[] = 'left_out:'.$field;
                }

                continue;
            }
            if ($clean !== '') {
                $details[$field] = match ($field) {
                    'website' => Text::webAddress($clean) !== null ? $clean : 'https://'.$clean,
                    'payment_term_days' => (string) (int) preg_replace('/\D+/u', '', $clean),
                    'kind' => in_array(mb_strtolower($clean), self::PERSON, true) ? 'person' : 'organization',
                    default => $clean,
                };
            }
        }
        if (! isset($details['name']) && $errors === []) {
            $errors[] = 'name_missing';
        }
        // A reference needs both the application and the record.
        if (! isset($details['source_app'], $details['source_id'])) {
            unset($details['source_app'], $details['source_id'], $details['source_url']);
        }
        // The billing address is empty when it is the same.
        if (($details['billing_address'] ?? null) === ($details['address'] ?? '')) {
            unset($details['billing_address']);
        }
        if (BusinessId::looksWrong($details['business_id'] ?? null)) {
            $warnings[] = 'business_id';
        }

        return ['details' => $details, 'errors' => $errors, 'warnings' => $warnings];
    }
}
