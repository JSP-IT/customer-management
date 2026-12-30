<?php

namespace App\Customers;

/**
 * The forms of a customer's details that are compared when duplicates are looked for. Two customers with the same key
 * may be the same one: a person always decides.
 */
final class Keys
{
    /** Company forms that are left out of a name, as whole words. */
    private const FORMS = ['oy', 'oyj', 'ab', 'abp', 'ky', 'tmi', 'ry', 'rf', 'ltd', 'limited', 'plc', 'inc', 'llc', 'corp', 'gmbh', 'aps', 'oü'];

    /** @return array{name_key: string, business_id_key: string, number_key: string, email_key: string} */
    public static function of(string $name, ?string $businessId, ?string $number, ?string $email): array
    {
        return [
            'name_key' => self::name($name),
            'business_id_key' => mb_substr(BusinessId::key($businessId), 0, 50),
            'number_key' => self::number($number),
            'email_key' => self::email($email),
        ];
    }

    /** Lower case, words only, without the company form: "Example  Oy" and "example" are the same. */
    public static function name(string $name): string
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (($words[0] ?? '') === 'as' && ($words[1] ?? '') === 'oy') {
            $words[0] = 'asunto';
        }
        $kept = array_values(array_diff($words, self::FORMS));

        return mb_substr(implode(' ', $kept === [] ? $words : $kept), 0, 200);
    }

    public static function number(?string $number): string
    {
        return mb_strtolower(trim((string) $number));
    }

    public static function email(?string $email): string
    {
        return mb_strtolower(trim((string) $email));
    }
}
