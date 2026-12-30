<?php

namespace App\Records;

use App\Models\Customer;
use App\Oidc\Settings;
use App\Suite\CallState;
use App\Suite\SuiteCalls;
use App\Support\Text;
use Illuminate\Http\Request;

/**
 * What the other apps of the suite have about a customer: quotations, contracts, projects, invoices and meetings (GET
 * /api/suite/customer-records, integration contract 1), read when the customer's page is opened. Nothing is stored. The
 * answers are not trusted: types and lengths are checked, and only http and https addresses are kept.
 *
 * Another app may still know the customer by the id of one that was merged into it. The endpoint takes one id, so those
 * ids are asked as well.
 */
final class CustomerRecords
{
    public const PATH = '/api/suite/customer-records';

    /** Records shown from one app. */
    public const LIMIT = 20;

    /** The ids of merged customers that are asked besides the customer's own, the newest merges first. */
    public const MAX_MERGED = 4;

    private const KINDS = ['quotation', 'contract', 'project', 'invoice', 'meeting'];

    public function __construct(private readonly SuiteCalls $calls) {}

    /** The records are shown: SUITE_CUSTOMER_RECORDS_URLS is set and single sign-on is on. */
    public static function enabled(): bool
    {
        return Settings::customerRecordsEnabled();
    }

    /** @return list<RecordsResult> One for each app, in the order of the setting. */
    public function of(Request $request, Customer $customer, string $locale): array
    {
        if (! self::enabled()) {
            return [];
        }
        $ids = [$customer->reference(), ...$customer->merged()->reorder()->orderByDesc('merged_at')->orderByDesc('id')->limit(self::MAX_MERGED)->get()->map->reference()->all()];
        $calls = [];
        foreach (Settings::customerRecordsUrls() as $url) {
            foreach ($ids as $id) {
                $query = ['customer' => $id, 'limit' => self::LIMIT];
                // The records with the same business ID come with the first question.
                if ($id === $ids[0] && trim((string) $customer->business_id) !== '') {
                    $query['businessId'] = trim((string) $customer->business_id);
                }
                $calls[] = ['url' => $url, 'query' => $query];
            }
        }

        return array_map(self::result(...), array_chunk($this->calls->get($request, self::PATH, $calls, $locale), count($ids)));
    }

    /**
     * One app's answers as one result. If any of them failed, the result is that failure: a part of the records would look
     * like all of them.
     *
     * @param  list<array{state: CallState, app: string, name: string, json: array<string, mixed>}>  $answers
     */
    private static function result(array $answers): RecordsResult
    {
        $items = [];
        $more = false;
        foreach ($answers as $answer) {
            if ($answer['state'] !== CallState::Ok) {
                return new RecordsResult($answer['state'], $answer['app'], $answer['name']);
            }
            $found = array_slice($answer['json']['items'], 0, self::LIMIT);
            $total = $answer['json']['total'] ?? null;
            $more = $more || (is_int($total) && $total > count($found));
            foreach ($found as $item) {
                $item = self::item($item);
                if ($item !== null) {
                    $items[$item['id']] = $item;
                }
            }
        }
        $items = array_values($items);
        usort($items, fn (array $a, array $b) => [$b['date'], $b['id']] <=> [$a['date'], $a['id']]);

        return new RecordsResult(CallState::Ok, $answers[0]['app'], $answers[0]['name'], array_slice($items, 0, self::LIMIT), $more || count($items) > self::LIMIT);
    }

    /** @return array{id: string, kind: string, title: string, statusText: string, date: string, url: string}|null */
    private static function item(mixed $item): ?array
    {
        if (! is_array($item)) {
            return null;
        }
        $id = $item['id'] ?? null;
        $kind = $item['kind'] ?? null;
        $title = Text::line($item['title'] ?? null, 300);
        $url = Text::webAddress($item['url'] ?? null);
        $date = $item['date'] ?? null;
        if (! is_string($id) || preg_match('/^[A-Za-z0-9_.:-]{1,80}$/', $id) !== 1 || ! in_array($kind, self::KINDS, true) || $title === '' || $url === null) {
            return null;
        }

        return [
            'id' => $id,
            'kind' => $kind,
            'title' => $title,
            'statusText' => Text::line($item['statusText'] ?? null, 100),
            'date' => is_string($date) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $date : '',
            'url' => $url,
        ];
    }
}
