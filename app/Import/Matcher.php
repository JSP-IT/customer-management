<?php

namespace App\Import;

use App\Customers\Duplicates;
use App\Customers\Keys;
use Illuminate\Support\Facades\DB;

/**
 * Finds the customer that is already here for a row of an import, and an earlier row of the same import that looks like
 * the same customer. Example data is not compared.
 */
final class Matcher
{
    /** @var array<string, int> Customer ids by "app id" of their references. */
    private array $references = [];

    /** @var array<string, array<string, int>> Customer ids by reason and key. */
    private array $customers = [];

    /** @var array<string, array<string, int>> Row numbers by reason and key. */
    private array $rows = [];

    public function __construct()
    {
        foreach (DB::table('customer_references')->where('demo', false)->get(['app', 'record_id', 'customer_id']) as $reference) {
            $this->references[$reference->app.' '.$reference->record_id] = (int) $reference->customer_id;
        }
        $query = DB::table('customers')->where('demo', false)->whereNull('merged_into_id')->orderByDesc('id');
        foreach ($query->get(['id', ...array_values(Duplicates::REASONS)]) as $customer) {
            foreach (Duplicates::REASONS as $reason => $column) {
                if ($customer->{$column} !== '') {
                    $this->customers[$reason][$customer->{$column}] = (int) $customer->id;
                }
            }
        }
    }

    /**
     * @param  array<string, string>  $details
     * @return array{match_id: int|null, match_reason: string|null, same_as_row: int|null}
     */
    public function find(int $number, array $details): array
    {
        $result = ['match_id' => null, 'match_reason' => null, 'same_as_row' => null];
        if (isset($details['source_app'], $details['source_id'])) {
            $reference = $details['source_app'].' '.$details['source_id'];
            if (isset($this->references[$reference])) {
                $result = ['match_id' => $this->references[$reference], 'match_reason' => 'reference', 'same_as_row' => null];
            }
            $result['same_as_row'] = $this->rows['reference'][$reference] ?? null;
            $this->rows['reference'][$reference] ??= $number;
        }
        $keys = Keys::of($details['name'] ?? '', $details['business_id'] ?? null, $details['customer_number'] ?? null, $details['email'] ?? null);
        foreach (Duplicates::REASONS as $reason => $column) {
            $key = $keys[$column];
            if ($key === '') {
                continue;
            }
            if ($result['match_id'] === null && isset($this->customers[$reason][$key])) {
                $result['match_id'] = $this->customers[$reason][$key];
                $result['match_reason'] = $reason;
            }
            $result['same_as_row'] ??= $this->rows[$reason][$key] ?? null;
            $this->rows[$reason][$key] ??= $number;
        }

        return $result;
    }
}
