<?php

namespace App\Http\Controllers\Api;

use App\Models\Contact;
use App\Models\Customer;
use App\Oidc\Settings;
use App\Support\Search;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/suite/directory?q=&limit= or ?ids=: the customers, for the other apps of Business Suite to fill in their own
 * forms and to ask the current details of the customers they refer to (integration contract 1). Read only; every role
 * sees every customer, as on the customer list.
 *
 * A search gives the customers in use. With `ids` the answer also has archived ones, marked `archived`, and the id of a
 * customer that was merged into another gives the remaining customer with `mergedFrom`. An id that is not there is left
 * out.
 */
class SuiteDirectoryController extends SuiteController
{
    public const MAX_QUERY = 100;

    public const DEFAULT_LIMIT = 20;

    public const MAX_LIMIT = 50;

    public function __invoke(Request $request): JsonResponse
    {
        $locale = $this->locale($request);
        $user = $this->person($request);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $q = $request->query('q', '');
        if (! is_string($q) || ! mb_check_encoding($q, 'UTF-8') || mb_strlen(trim($q)) > self::MAX_QUERY) {
            return $this->error($request, 400, 'validation', __('sso.directory.q', ['max' => self::MAX_QUERY], $locale));
        }
        $ids = $request->has('ids') ? self::ids($request->query('ids') ?? '') : null;
        if ($request->has('ids') && $ids === null) {
            return $this->error($request, 400, 'validation', __('sso.directory.ids', ['max' => self::MAX_LIMIT], $locale));
        }
        $limit = $request->query('limit', (string) ($ids === null ? self::DEFAULT_LIMIT : self::MAX_LIMIT));
        if (! is_string($limit) || preg_match('/^\d{1,3}$/', $limit) !== 1 || (int) $limit < 1 || (int) $limit > self::MAX_LIMIT) {
            return $this->error($request, 400, 'validation', __('sso.directory.limit', ['max' => self::MAX_LIMIT], $locale));
        }

        return $this->answer(['name' => __('app.name', [], $locale), 'items' => $ids === null ? $this->search(trim($q), (int) $limit) : $this->lookup($ids, (int) $limit)]);
    }

    /**
     * The ids of the comma-separated list, or null for one that is not that. An id of another form is valid but nobody's.
     *
     * @return list<string>|null
     */
    private static function ids(mixed $list): ?array
    {
        if (! is_string($list)) {
            return null;
        }
        $ids = array_values(array_unique(array_filter(array_map(trim(...), explode(',', $list)), fn (string $id) => $id !== '')));
        foreach ($ids as $id) {
            if (preg_match('/^[A-Za-z0-9_.:-]{1,80}$/', $id) !== 1) {
                return null;
            }
        }

        return count($ids) <= self::MAX_LIMIT ? $ids : null;
    }

    /** @return list<array<string, mixed>> */
    private function search(string $q, int $limit): array
    {
        return self::sortedByName(Customer::query()->active())
            ->with('mainContact')
            ->when($q !== '', fn (Builder $query) => $query->where(function (Builder $w) use ($q) {
                Search::orWhereContains($w, ['customers.name', 'customers.business_id', 'customers.email'], $q);
                $w->orWhereHas('mainContact', fn (Builder $c) => $c->where(fn (Builder $x) => Search::orWhereContains($x, ['contacts.name', 'contacts.email'], $q)));
            }))
            ->limit($limit)
            ->get()
            ->map(fn (Customer $c) => self::entry($c))
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $ids
     * @return list<array<string, mixed>>
     */
    private function lookup(array $ids, int $limit): array
    {
        $numbers = [];
        foreach ($ids as $id) {
            if (preg_match('/^customer:([1-9]\d{0,17})$/', $id, $m) === 1) {
                $numbers[] = (int) $m[1];
            }
        }
        /** @var Collection<int, Customer> $asked */
        $asked = Customer::query()->whereKey($numbers)->orderBy('id')->get(['id', 'merged_into_id']);
        $from = [];
        foreach ($asked as $customer) {
            if ($customer->merged_into_id !== null) {
                $from[$customer->merged_into_id][] = 'customer:'.$customer->id;
            }
        }
        $remaining = $asked->map(fn (Customer $c) => $c->merged_into_id ?? $c->id)->unique()->values()->all();

        return self::sortedByName(Customer::query()->current()->whereKey($remaining))
            ->with('mainContact')
            ->limit($limit)
            ->get()
            ->map(fn (Customer $c) => self::entry($c)
                + ($c->isArchived() ? ['archived' => true] : [])
                + (isset($from[$c->id]) ? ['mergedFrom' => $from[$c->id]] : []))
            ->values()
            ->all();
    }

    /**
     * @param  Builder<Customer>  $query
     * @return Builder<Customer>
     */
    private static function sortedByName(Builder $query): Builder
    {
        return $query->orderByRaw(Search::lower('customers.name'))->orderBy('customers.id');
    }

    /**
     * A customer as a directory entry: missing details are empty strings. The contact person, and the email address and
     * phone number of a customer that has none of its own, are the main contact's.
     *
     * @return array<string, mixed>
     */
    public static function entry(Customer $customer): array
    {
        /** @var Contact|null $contact */
        $contact = $customer->mainContact;

        return [
            'id' => $customer->reference(),
            'name' => $customer->name,
            'kind' => $customer->kind->value,
            'customerNumber' => (string) $customer->customer_number,
            'businessId' => (string) $customer->business_id,
            'contactPerson' => (string) $contact?->name,
            'email' => (string) ($customer->email ?? $contact?->email),
            'phone' => (string) ($customer->phone ?? $contact?->phone),
            'address' => (string) $customer->address,
            'billingAddress' => (string) $customer->billing_address,
            'billingEmail' => (string) $customer->billing_email,
            'paymentTermDays' => $customer->payment_term_days,
            'url' => Settings::baseUrl().route('customers.show', $customer, false),
        ];
    }
}
