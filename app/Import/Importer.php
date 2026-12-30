<?php

namespace App\Import;

use App\Customers\CustomerWriter;
use App\Customers\Keys;
use App\Enums\AuditAction;
use App\Models\AuditEvent;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerImport;
use App\Models\CustomerImportRow;
use App\Models\CustomerReference;
use App\Models\Tag;
use App\Models\User;
use App\Support\SuiteApps;
use Illuminate\Support\Facades\DB;

/**
 * Brings customers from a file or another application. The rows are first stored for the preview, where the person
 * chooses what is done with each; only run() makes customers of them. Nothing changes in the source.
 */
final class Importer
{
    /** Details that are columns of the customer as such. */
    private const COLUMNS = ['kind', 'name', 'business_id', 'customer_number', 'email', 'phone', 'website', 'address', 'billing_address', 'billing_email', 'payment_term_days', 'notes'];

    public function __construct(private readonly CustomerWriter $writer) {}

    /**
     * Stores the rows for the preview, checked and compared with the customers that are here. A row that looks like a
     * customer here, or like an earlier row, is left out unless the person chooses otherwise.
     *
     * @param  list<array<string, string>>  $rows
     */
    public function preview(CustomerImport $import, array $rows): void
    {
        DB::transaction(function () use ($import, $rows) {
            $import->rows()->delete();
            $matcher = new Matcher;
            $categories = $this->categories();
            $stored = [];
            foreach ($rows as $index => $raw) {
                $number = $index + 1;
                ['details' => $details, 'errors' => $errors, 'warnings' => $warnings] = Details::check($raw);
                if (isset($details['category']) && ! isset($categories[mb_strtolower($details['category'])])) {
                    $warnings[] = 'category';
                }
                $found = $errors === [] ? $matcher->find($number, $details) : ['match_id' => null, 'match_reason' => null, 'same_as_row' => null];
                // Not told of the same customer's own number, unless the number is all that is the same.
                if ($found['match_id'] !== null && isset($details['customer_number']) && $this->numberTaken($details['customer_number'], $found['match_reason'] === 'customer_number' ? null : $found['match_id'])) {
                    $warnings[] = 'number_taken';
                }
                $stored[] = [
                    'customer_import_id' => $import->id,
                    'number' => $number,
                    'details' => json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR | JSON_FORCE_OBJECT),
                    'errors' => implode(',', $errors),
                    'warnings' => mb_substr(implode(',', $warnings), 0, 500),
                    ...$found,
                    'action' => $errors === [] && $found['match_id'] === null && $found['same_as_row'] === null ? CustomerImportRow::CREATE : CustomerImportRow::SKIP,
                ];
            }
            foreach (array_chunk($stored, 200) as $chunk) {
                DB::table('customer_import_rows')->insert($chunk);
            }
            // The file itself is not needed any more.
            $import->forceFill(['status' => CustomerImport::PREVIEW, 'content' => null])->save();
        });
    }

    /** Does what has been chosen for each row, all or nothing. False when the import had been done already. */
    public function run(CustomerImport $import, User $user): bool
    {
        return DB::transaction(function () use ($import, $user) {
            $locked = CustomerImport::query()->whereKey($import->id)->lockForUpdate()->first();
            if ($locked?->status !== CustomerImport::PREVIEW) {
                return false;
            }
            $categories = $this->categories();
            $done = 0;
            foreach ($import->rows()->get() as $row) {
                [$outcome, $customer] = $this->bring($row, $categories, $user);
                $row->forceFill(['outcome' => $outcome, 'customer_id' => $customer?->id])->save();
                $done += $outcome === CustomerImportRow::SKIPPED ? 0 : 1;
            }
            $locked->forceFill(['status' => CustomerImport::DONE, 'completed_at' => now()])->save();
            AuditEvent::record(AuditAction::ImportFinished, $user, count: $done);

            return true;
        });
    }

    /**
     * @param  array<string, int>  $categories
     * @return array{string, Customer|null}
     */
    private function bring(CustomerImportRow $row, array $categories, User $user): array
    {
        $action = in_array($row->action, $row->choices(), true) ? $row->action : CustomerImportRow::SKIP;
        $match = $row->match_id === null ? null : Customer::query()->find($row->match_id);
        // The customer that was here has been merged since the preview.
        $match = $match === null || $match->mergedInto === null ? $match : $match->mergedInto;
        if ($action === CustomerImportRow::SKIP || ($action === CustomerImportRow::COMPLETE && $match === null)) {
            return [CustomerImportRow::SKIPPED, $match];
        }
        $details = $row->details;
        $reference = $this->reference($details);
        $owner = $reference === null ? null : CustomerReference::query()->where('app', $reference['app'])->where('record_id', $reference['record_id'])->first()?->customer;
        // The same record was brought by someone else after the preview, or it is twice in the source.
        if ($action === CustomerImportRow::CREATE && $owner !== null) {
            return [CustomerImportRow::SKIPPED, $owner];
        }

        $data = array_intersect_key($details, array_flip(self::COLUMNS));
        if (isset($details['category'], $categories[mb_strtolower($details['category'])])) {
            $data['category_id'] = $categories[mb_strtolower($details['category'])];
        }
        if (isset($data['payment_term_days'])) {
            $data['payment_term_days'] = (int) $data['payment_term_days'];
        }
        if (isset($data['customer_number']) && $this->numberTaken($data['customer_number'])) {
            unset($data['customer_number']);
        }
        $tags = Tag::parse($details['tags'] ?? null);

        if ($action === CustomerImportRow::CREATE) {
            $customer = $this->writer->create($data, $tags, $user, AuditAction::Imported);
        } else {
            /** @var Customer $customer */
            $customer = $match;
            // Only what is missing. What is here stays.
            $data = array_filter($data, fn (string $column) => in_array($customer->getAttribute($column), [null, ''], true), ARRAY_FILTER_USE_KEY);
            $both = $customer->tags->pluck('name')->merge($tags)->unique(fn (string $t) => mb_strtolower($t))->values()->all();
            $this->writer->update($customer, $data, array_slice(array_values($both), 0, Tag::MAX_PER_CUSTOMER), $user, AuditAction::Completed);
        }

        if (isset($details['contact_name']) && ! $customer->contacts()->get()->contains(fn ($c) => mb_strtolower($c->name) === mb_strtolower($details['contact_name']))) {
            $customer->contacts()->create([
                'name' => $details['contact_name'],
                'title' => $details['contact_title'] ?? null,
                'email' => $details['contact_email'] ?? null,
                'phone' => $details['contact_phone'] ?? null,
            ]);
            CustomerWriter::ensurePrimary($customer->id);
        }
        if ($reference !== null && $owner === null) {
            $customer->references()->create($reference);
        }

        return [$action === CustomerImportRow::CREATE ? CustomerImportRow::CREATED : CustomerImportRow::COMPLETED, $customer];
    }

    /**
     * @param  array<string, string>  $details
     * @return array{app: string, record_id: string, title: string, url: string|null}|null
     */
    private function reference(array $details): ?array
    {
        return isset($details['source_app'], $details['source_id'])
            ? ['app' => $details['source_app'], 'record_id' => $details['source_id'], 'title' => $details['name'], 'url' => $details['source_url'] ?? null]
            : null;
    }

    private function numberTaken(string $number, ?int $except = null): bool
    {
        return Customer::query()->current()->where('demo', false)->where('number_key', Keys::number($number))->where('id', '<>', $except ?? 0)->exists();
    }

    /** @return array<string, int> Category ids by name in lower case. */
    private function categories(): array
    {
        return Category::query()->get()->mapWithKeys(fn (Category $c) => [mb_strtolower($c->name) => $c->id])->all();
    }

    /** The name of where the customers come from. */
    public static function source(CustomerImport $import): string
    {
        return $import->app === null ? __('imports.csv_file') : SuiteApps::name($import->app);
    }
}
