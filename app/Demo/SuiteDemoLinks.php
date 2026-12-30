<?php

namespace App\Demo;

use App\Models\Customer;
use App\Oidc\Settings;
use stdClass;

/**
 * The links between the example records of the suite's apps. An app does not know the others' addresses, so the
 * dashboard carries them: records() gives the page of the example customer here, and parse() checks the pages of the other
 * apps' records. The examples here do not refer to any of those yet.
 */
final class SuiteDemoLinks
{
    /** The most links in one request, and the longest address. */
    public const MAX_LINKS = 100;

    public const MAX_URL = 2000;

    /**
     * The links of a request, `{"links": {"<key>": "https://…"}}`, or null for a body that is not that.
     *
     * @return array<string, string>|null
     */
    public static function parse(string $body): ?array
    {
        $json = json_decode($body);
        if (! $json instanceof stdClass || ! ($json->links ?? null) instanceof stdClass) {
            return null;
        }
        $links = get_object_vars($json->links);
        foreach ($links as $url) {
            if (! self::isWebAddress($url)) {
                return null;
            }
        }

        /** @var array<string, string> $links */
        return count($links) <= self::MAX_LINKS ? $links : null;
    }

    private static function isWebAddress(mixed $url): bool
    {
        return is_string($url) && mb_strlen($url) <= self::MAX_URL && preg_match('/[\s<>"\\\\]/', $url) !== 1
            && filter_var($url, FILTER_VALIDATE_URL) !== false
            && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);
    }

    /**
     * The page of the example customer that the examples of the other apps are about too, if it still exists.
     *
     * @return array<string, string>
     */
    public static function records(): array
    {
        $customer = Customer::query()->current()->where('demo', true)->where('customer_number', SuiteDemoContent::HOUSING_NUMBER)->first();

        return $customer === null ? [] : ['customer-koivurinne' => Settings::baseUrl().route('customers.show', $customer, false)];
    }
}
