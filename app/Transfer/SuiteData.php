<?php

namespace App\Transfer;

use App\Customers\Keys;
use App\Demo\SuiteDemo;
use App\Enums\ActivityKind;
use App\Enums\AuditAction;
use App\Enums\CustomerKind;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What Customer Management's suite export holds (see SuiteExport and SuiteImport): the settings, the categories and tags,
 * the customers with their contacts, notes and references to other applications, the customers that were merged into
 * others, the pairs found to be different customers, and the audit log. Customers keep their ids, so the references that
 * other applications have to them keep working. Imports in progress and their copies of files are not exported.
 */
final class SuiteData
{
    public const FORMAT = 'customer-management-suite-export';

    /** The newest format version; the import reads every version up to it. */
    public const FORMAT_VERSION = 1;

    /** Ids stay below what JSON numbers and the databases hold exactly. */
    private const MAX_ID = 9007199254740991;

    public function __construct(private readonly SuiteDemo $demo) {}

    /**
     * The exported tables, each after the tables it refers to. A customer that was merged refers to another customer,
     * which may come after it.
     *
     * @return list<Table>
     */
    public static function tables(): array
    {
        $timestamps = ['created_at' => '?datetime', 'updated_at' => '?datetime'];
        $max = Customer::LENGTHS;

        return [
            new Table('categories', 'categories', [
                'name' => 'string:100',
                'color' => 'in:'.implode(':', Category::COLORS),
                'description' => '?text:255',
                ...$timestamps,
            ], unique: [['name']]),
            new Table('tags', 'tags', ['name' => 'string:50', ...$timestamps], unique: [['name']]),
            new Table('customers', 'customers', [
                'kind' => 'enum:'.CustomerKind::class,
                'name' => 'string:'.$max['name'],
                'business_id' => '?text:'.$max['business_id'],
                'customer_number' => '?text:'.$max['customer_number'],
                'email' => '?email:'.$max['email'],
                'phone' => '?text:'.$max['phone'],
                'website' => '?url:'.$max['website'],
                'address' => '?text:'.$max['address'],
                'billing_address' => '?text:'.$max['billing_address'],
                'billing_email' => '?email:'.$max['billing_email'],
                'payment_term_days' => '?int:0:'.Customer::MAX_PAYMENT_TERM,
                'category_id' => '?ref:categories',
                'notes' => '?text:'.$max['notes'],
                'archived_at' => '?datetime',
                'merged_into_id' => '?ref:customers',
                'merged_at' => '?datetime',
                'created_by' => '?user',
                ...$timestamps,
            ]),
            new Table('contacts', 'contacts', [
                'customer_id' => 'ref:customers',
                'name' => 'string:150',
                'title' => '?text:100',
                'email' => '?email:255',
                'phone' => '?text:50',
                'is_primary' => 'bool',
                ...$timestamps,
            ]),
            new Table('customerTags', 'customer_tag', ['customer_id' => 'ref:customers', 'tag_id' => 'ref:tags'], unique: [['customer_id', 'tag_id']]),
            new Table('activities', 'activities', [
                'customer_id' => 'ref:customers',
                'kind' => 'enum:'.ActivityKind::class,
                'happened_on' => 'date',
                'body' => 'string:5000',
                'created_by' => '?user',
                ...$timestamps,
            ]),
            // The records of the same customers in other applications. Their addresses change with the installation.
            new Table('references', 'customer_references', [
                'customer_id' => 'ref:customers',
                'app' => 'string:40',
                'record_id' => 'string:80',
                'title' => 'string:200',
                'url' => '?url:500',
                ...$timestamps,
            ], links: ['url'], unique: [['app', 'record_id']]),
            new Table('distinctions', 'customer_distinctions', [
                'customer_id' => 'ref:customers',
                'other_id' => 'ref:customers',
                ...$timestamps,
            ], unique: [['customer_id', 'other_id']]),
            // The ids are plain numbers here: the customer may have been deleted.
            new Table('auditEvents', 'audit_events', [
                'event' => 'enum:'.AuditAction::class,
                'customer_id' => '?int:1:'.self::MAX_ID,
                'other_id' => '?int:1:'.self::MAX_ID,
                'user_id' => '?user',
                'fields' => '?text:500',
                'count' => '?int:0:2000000000',
                'happened_at' => 'datetime',
            ], keepsIds: false),
        ];
    }

    /**
     * The organisation's own rows of a table, which make the application not empty. Of the audit log these are the rows
     * about customers, also about deleted ones: an id that has been used here cannot be given to another customer.
     */
    public static function own(Table $table): Builder
    {
        return DB::table($table->table)->where('demo', false)->when($table->key === 'auditEvents', fn (Builder $q) => $q->whereNotNull('customer_id'));
    }

    /** The shared settings (the single settings row), exported as one object. */
    public static function settings(): Table
    {
        return new Table('settings', 'settings', ['organization_name' => '?text:200']);
    }

    /**
     * The personal settings of each user, exported as the user's `prefs`.
     *
     * @return array<string, string>
     */
    public static function prefs(): array
    {
        return ['locale' => '?in:'.implode(':', config('app.supported_locales'))];
    }

    /** The role of a user that the import creates: the least privileged one. Single sign-on gives the real one. */
    public static function newUserRole(): UserRole
    {
        return UserRole::Viewer;
    }

    /** Removes the example data, exactly as DELETE /api/suite/demo does. */
    public function removeDemo(User $caller): void
    {
        $this->demo->remove();
    }

    /**
     * An exported record (database columns) after its references to example data were cleared, completed as removing
     * the example data would leave it. The settings lose an organisation name that the example data filled in.
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $original  The row as it is stored.
     * @return array<string, mixed>
     */
    public static function tidy(string $key, array $row, array $original): array
    {
        if ($key === 'settings' && (bool) $row['demo'] && in_array($row['organization_name'], SuiteDemo::ORGANIZATION, true)) {
            $row['organization_name'] = null;
        }

        return $row;
    }

    /**
     * What the application's own validation would refuse in an imported record (database columns), or null.
     *
     * @param  array<string, mixed>  $row
     */
    public static function problem(string $key, array $row): ?string
    {
        return match ($key) {
            'customers' => match (true) {
                $row['merged_into_id'] === $row['id'] => 'mergedIntoId is the customer itself',
                ($row['merged_into_id'] === null) !== ($row['merged_at'] === null) => 'mergedIntoId and mergedAt go together',
                default => null,
            },
            'references' => match (true) {
                preg_match('/^[a-z0-9-]{1,40}$/', $row['app']) !== 1 => 'app is not an app id',
                preg_match('/^[A-Za-z0-9_.:-]{1,80}$/', $row['record_id']) !== 1 => 'recordId is not a record id',
                default => null,
            },
            'distinctions' => $row['customer_id'] >= $row['other_id'] ? 'customerId must be smaller than otherId' : null,
            'auditEvents' => $row['fields'] !== null && preg_match('/^[a-z_,]+$/', $row['fields']) !== 1 ? 'fields is not a list of field names' : null,
            default => null,
        };
    }

    /**
     * What is wrong with the records together, or null: a merged customer leads to one that is not merged itself, so that
     * its id gives the remaining customer at once.
     *
     * @param  array<string, list<array<string, mixed>>>  $tables
     */
    public static function problemTogether(array $tables): ?string
    {
        $merged = array_filter(array_column($tables['customers'], 'merged_into_id', 'id'), fn (?int $id) => $id !== null);
        foreach ($merged as $id => $into) {
            if (isset($merged[$into])) {
                return 'data.customers id '.$id.': mergedIntoId '.$into.' has been merged itself';
            }
        }

        return null;
    }

    /** After the import: the calculated columns, and the ids of deleted customers, which must not be given again. */
    public static function imported(): void
    {
        foreach (DB::table('customers')->where('demo', false)->lazyById() as $row) {
            DB::table('customers')->where('id', $row->id)->update(Keys::of($row->name, $row->business_id, $row->customer_number, $row->email));
        }
    }

    /** The greatest id that has been used in a table, also by a record that has been deleted since. */
    public static function lastId(string $table): int
    {
        $last = (int) DB::table($table)->max('id');

        return $table !== 'customers' ? $last : max($last, (int) DB::table('audit_events')->max('customer_id'), (int) DB::table('audit_events')->max('other_id'));
    }
}
