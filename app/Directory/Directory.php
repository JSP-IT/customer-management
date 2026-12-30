<?php

namespace App\Directory;

use App\Oidc\Settings;
use App\Suite\CallState;
use App\Suite\SuiteCalls;
use App\Support\Text;
use Illuminate\Http\Request;

/**
 * Searches the directories of the apps in SUITE_DIRECTORY_URLS (GET /api/suite/directory, integration contract 1), such
 * as Quotation Calculator's customers and Contract Reminder's partners, to bring customers from them. The answers are not
 * trusted: types and lengths are checked, entries that do not fit are left out, and only http and https addresses are
 * kept.
 */
final class Directory
{
    public const PATH = '/api/suite/directory';

    public const MAX_QUERY = 100;

    /** The most entries of one answer: the endpoint's own maximum. It has no pages, so the rest are found by searching. */
    public const LIMIT = 50;

    public function __construct(private readonly SuiteCalls $calls) {}

    /** The search is available: SUITE_DIRECTORY_URLS is set and single sign-on is on. */
    public static function enabled(): bool
    {
        return Settings::directoryEnabled();
    }

    /** @return list<DirectoryResult> One for each app, in the order of the setting. */
    public function search(Request $request, string $query, string $locale): array
    {
        if (! self::enabled()) {
            return [];
        }
        $calls = array_map(fn (string $url) => ['url' => $url, 'query' => ['q' => mb_substr(trim($query), 0, self::MAX_QUERY), 'limit' => self::LIMIT]], Settings::directoryUrls());

        return array_map(function (array $answer) {
            $entries = [];
            foreach (array_slice($answer['json']['items'] ?? [], 0, self::LIMIT) as $item) {
                $entry = self::entry($item);
                if ($entry !== null) {
                    $entries[] = $entry;
                }
            }

            return new DirectoryResult($answer['state'], $answer['app'], $answer['name'], $answer['state'] === CallState::Ok ? $entries : []);
        }, $this->calls->get($request, self::PATH, $calls, $locale));
    }

    private static function entry(mixed $item): ?DirectoryEntry
    {
        if (! is_array($item)) {
            return null;
        }
        $id = $item['id'] ?? null;
        $name = Text::line($item['name'] ?? null, 200);
        $url = Text::webAddress($item['url'] ?? null);
        if (! is_string($id) || preg_match('/^[A-Za-z0-9_.:-]{1,80}$/', $id) !== 1 || $name === '' || $url === null) {
            return null;
        }
        $term = $item['paymentTermDays'] ?? null;

        return new DirectoryEntry(
            $id,
            $name,
            Text::line($item['businessId'] ?? null, 50),
            Text::line($item['contactPerson'] ?? null, 150),
            Text::line($item['email'] ?? null, 255),
            Text::line($item['phone'] ?? null, 50),
            Text::lines($item['address'] ?? null, 500),
            $url,
            ($item['kind'] ?? null) === 'person' ? 'person' : 'organization',
            Text::line($item['customerNumber'] ?? null, 40),
            Text::lines($item['billingAddress'] ?? null, 500),
            Text::line($item['billingEmail'] ?? null, 255),
            is_int($term) && $term >= 0 && $term <= 365 ? $term : null,
        );
    }
}
