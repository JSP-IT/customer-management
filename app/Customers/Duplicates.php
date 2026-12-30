<?php

namespace App\Customers;

use App\Models\Customer;
use App\Models\CustomerDistinction;
use Illuminate\Support\Facades\DB;

/**
 * Finds customers that may be the same one: the same business ID, customer number, email address or name (see Keys). It
 * only shows them. Pairs that a person has found to be different customers are not shown again.
 */
final class Duplicates
{
    /** The most groups shown at a time. */
    public const MAX_GROUPS = 100;

    /** The compared details, the strongest first, with their columns. */
    public const REASONS = ['business_id' => 'business_id_key', 'customer_number' => 'number_key', 'email' => 'email_key', 'name' => 'name_key'];

    public function count(): int
    {
        return count($this->sets());
    }

    /** @return list<DuplicateGroup> */
    public function groups(): array
    {
        $sets = array_slice($this->sets(), 0, self::MAX_GROUPS);
        $customers = Customer::query()->with(['category', 'mainContact'])->whereKey(array_merge(...array_column($sets, 'ids') ?: [[]]))->get()->keyBy('id');

        return array_map(fn (array $set) => new DuplicateGroup(collect($set['ids'])->map(fn (int $id) => $customers->get($id))->filter()->values(), $set['reasons']), $sets);
    }

    /** @return list<array{ids: list<int>, reasons: list<string>}> */
    private function sets(): array
    {
        $different = [];
        foreach (CustomerDistinction::query()->get(['customer_id', 'other_id']) as $pair) {
            $different[$pair->customer_id.'-'.$pair->other_id] = true;
        }
        $sets = [];
        foreach (self::REASONS as $reason => $column) {
            $keys = DB::table('customers')->whereNull('merged_into_id')->where($column, '<>', '')->groupBy($column)->havingRaw('count(*) > 1')->select($column);
            $rows = DB::table('customers')->whereNull('merged_into_id')->whereIn($column, $keys)->orderBy($column)->orderBy('id')->get(['id', 'demo', $column]);
            // Example data is not compared with the organisation's own.
            foreach ($rows->groupBy(fn (object $row) => $row->$column.((bool) $row->demo ? "\0demo" : ''))->filter(fn ($g) => $g->count() > 1) as $group) {
                $ids = $group->map(fn (object $row) => (int) $row->id)->values()->all();
                if (! self::open($ids, $different)) {
                    continue;
                }
                $key = implode('-', $ids);
                $sets[$key] ??= ['ids' => $ids, 'reasons' => []];
                $sets[$key]['reasons'][] = $reason;
            }
        }

        return array_values($sets);
    }

    /**
     * Whether some pair of the customers has not been found to be different.
     *
     * @param  list<int>  $ids  In ascending order.
     * @param  array<string, true>  $different
     */
    private static function open(array $ids, array $different): bool
    {
        foreach ($ids as $i => $a) {
            foreach (array_slice($ids, $i + 1) as $b) {
                if (! isset($different[$a.'-'.$b])) {
                    return true;
                }
            }
        }

        return false;
    }
}
