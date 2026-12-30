<?php

namespace App\Customers;

/**
 * Finnish business IDs. A customer may be foreign or have another kind of number, so a wrong check digit is only a
 * warning: nothing is refused because of it.
 */
final class BusinessId
{
    private const WEIGHTS = [7, 9, 10, 5, 8, 4, 2];

    /** Whether the text has the form of a Finnish business ID (1234567-1) or VAT number (FI12345671) but its check digit is wrong. */
    public static function looksWrong(?string $id): bool
    {
        $digits = self::finnish($id);
        if ($digits === null) {
            return false;
        }
        $sum = 0;
        foreach (self::WEIGHTS as $i => $weight) {
            $sum += $weight * (int) $digits[$i];
        }
        $rest = $sum % 11;

        return $rest === 1 || (int) $digits[7] !== ($rest === 0 ? 0 : 11 - $rest);
    }

    /** The eight digits of a text in the form of a Finnish business ID or VAT number, or null. */
    private static function finnish(?string $id): ?string
    {
        $text = (string) preg_replace('/\s+/u', '', (string) $id);
        if (preg_match('/^(\d{6,7})-(\d)$/', $text, $m) === 1) {
            return str_pad($m[1], 7, '0', STR_PAD_LEFT).$m[2];
        }

        return preg_match('/^FI(\d{8})$/i', $text, $m) === 1 ? $m[1] : null;
    }

    /** The ID for comparing: letters and digits only, and a Finnish VAT number as the business ID it has. Empty for none. */
    public static function key(?string $id): string
    {
        return self::finnish($id) ?? mb_strtoupper((string) preg_replace('/[^\p{L}\p{N}]+/u', '', (string) $id));
    }
}
