<?php

namespace App\Records;

use App\Models\Customer;
use App\Models\CustomerReference;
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
 * An app may know the customer by another record than the one here: its own that the customer was imported from, one of a
 * third app, or a customer that was merged into this one. Those records are told in `refs`.
 */
final class CustomerRecords
{
    public const PATH = '/api/suite/customer-records';

    /** Records shown from one app. */
    public const LIMIT = 20;

    /** The other records of the customer that are told, the newest ones. */
    public const MAX_REFS = 50;

    /** The greatest length of `refs` in the address, so that no server refuses it as too long. */
    public const MAX_REFS_LENGTH = 4000;

    /** This app in `refs`, for the customers that were merged into the customer. */
    private const APP = 'customer-management';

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
        $query = array_filter([
            'customer' => $customer->reference(),
            'limit' => self::LIMIT,
            'businessId' => trim((string) $customer->business_id),
            'refs' => self::refs($customer),
        ], fn (string|int $value) => $value !== '');
        $calls = array_map(fn (string $url) => ['url' => $url, 'query' => $query], Settings::customerRecordsUrls());

        return array_map(self::result(...), $this->calls->get($request, self::PATH, $calls, $locale));
    }

    /**
     * The other records of the same customer as app/id, separated by commas: its references in other apps, and the customers
     * that were merged into it. When there are too many, the oldest are left out. An app refuses the whole question for one
     * that is not valid, so only valid ones are told.
     */
    private static function refs(Customer $customer): string
    {
        // An id of this app in a reference is not one of ours: it was typed by hand, or came from another installation.
        $references = $customer->references()->reorder()->where('app', '!=', self::APP)->latest()->orderByDesc('id')->get()->toBase()
            ->filter(fn (CustomerReference $r) => preg_match(CustomerReference::APP.'D', $r->app) === 1 && preg_match(CustomerReference::RECORD_ID.'D', $r->record_id) === 1)
            ->map(fn (CustomerReference $r) => ['at' => (int) $r->created_at?->getTimestamp(), 'ref' => $r->app.'/'.$r->record_id]);
        $merged = $customer->merged()->reorder()->orderByDesc('merged_at')->orderByDesc('id')->limit(self::MAX_REFS)->get()->toBase()
            ->map(fn (Customer $c) => ['at' => (int) $c->merged_at?->getTimestamp(), 'ref' => self::APP.'/'.$c->reference()]);
        $refs = $references->concat($merged)->sortByDesc('at')->take(self::MAX_REFS)->pluck('ref')->all();
        while (strlen(rawurlencode(implode(',', $refs))) > self::MAX_REFS_LENGTH) {
            array_pop($refs);
        }

        return implode(',', $refs);
    }

    /** @param array{state: CallState, app: string, name: string, json: array<string, mixed>} $answer */
    private static function result(array $answer): RecordsResult
    {
        if ($answer['state'] !== CallState::Ok) {
            return new RecordsResult($answer['state'], $answer['app'], $answer['name']);
        }
        $found = array_slice($answer['json']['items'], 0, self::LIMIT);
        $total = $answer['json']['total'] ?? null;
        $items = [];
        foreach ($found as $item) {
            $item = self::item($item);
            if ($item !== null) {
                $items[$item['id']] = $item;
            }
        }
        $items = array_values($items);
        usort($items, fn (array $a, array $b) => [$b['date'], $b['id']] <=> [$a['date'], $a['id']]);

        return new RecordsResult(CallState::Ok, $answer['app'], $answer['name'], $items, is_int($total) && $total > count($found));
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
