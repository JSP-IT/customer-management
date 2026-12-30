<?php

namespace Tests\Feature;

use App\Customers\Merge;
use App\Enums\AuditAction;
use App\Models\Activity;
use App\Models\AuditEvent;
use App\Models\Category;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\CustomerDistinction;
use App\Models\CustomerReference;
use App\Models\Setting;
use App\Models\Tag;
use App\Models\User;
use App\Transfer\SuiteData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeOidcProvider;
use Tests\TestCase;

/** GET /api/suite/export, GET and POST /api/suite/import: moving to another suite installation (integration contract 1). */
class SuiteTransferTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENT_ID = 'customer-management';

    /** The tables of the application, in an order in which they can be emptied. */
    private const TABLES = ['audit_events', 'customer_distinctions', 'customer_references', 'activities', 'customer_tag', 'contacts', 'customers', 'tags', 'categories', 'sessions', 'users', 'settings'];

    private FakeOidcProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 3, 10)->setTime(9, 0));
    }

    private function token(string $role = 'admin', string $subject = 'sub-a', string $email = 'admin@example.com'): string
    {
        return $this->provider->sign($this->provider->person($subject, $email, $role));
    }

    /** @param array<string, mixed>|null $body */
    private function api(string $method, string $path, ?string $token, ?array $body = null): TestResponse
    {
        $headers = ['Accept' => 'application/json'];
        if ($token !== null) {
            $headers['Authorization'] = 'Bearer '.$token;
        }

        return $this->json($method, $path, $body ?? [], $headers);
    }

    /** @return array<string, mixed> */
    private function export(): array
    {
        return $this->api('GET', '/api/suite/export', $this->token())->assertOk()
            ->assertHeader('Content-Type', 'application/json')->assertHeader('Cache-Control', 'no-store, private')->json();
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  list<array{from: string, to: string}>  $rewrites
     */
    private function import(array $document, array $rewrites = [], string $exportId = '6f1c2a52-6a39-4a4e-9d55-3c1f0f7c8e21'): TestResponse
    {
        return $this->api('POST', '/api/suite/import', $this->token(), ['contract' => 1, 'exportId' => $exportId, 'document' => $document, 'urlRewrites' => $rewrites]);
    }

    /** An installation without any data, as after a fresh start. */
    private function emptyInstallation(): void
    {
        DB::table('customers')->whereNotNull('merged_into_id')->delete();
        foreach (self::TABLES as $table) {
            DB::table($table)->delete();
        }
    }

    /**
     * Varied own data of every kind, with references between the records: a merged customer that comes before the one it
     * leads to, a deleted customer that only the audit log knows, a deactivated user and personal settings.
     *
     * @return array{maija: User, customer: Customer, merged: Customer, deleted: int}
     */
    private function fill(): array
    {
        $admin = User::query()->where('email', 'admin@example.com')->sole();
        $maija = User::factory()->create(['name' => 'Maija Virtanen', 'email' => 'Maija.Virtanen@Example.com', 'locale' => 'en', 'oidc_subject' => 'sub-m']);
        User::factory()->inactive()->viewer()->create(['name' => 'Former Colleague', 'email' => 'former@example.com', 'locale' => null]);

        $housing = Category::query()->create(['name' => 'Taloyhtiöt', 'color' => 'rose', 'description' => 'Asunto-osakeyhtiöt']);
        Category::query()->create(['name' => 'Muut', 'color' => 'blue']);
        $merged = Customer::factory()->create(['name' => 'As Oy Esimerkki', 'created_by' => null]);
        $customer = Customer::factory()->contact('Anna Laine', 'anna@example.com', '040 2')->create([
            'name' => 'Asunto Oy Esimerkki', 'business_id' => '1234567-1', 'customer_number' => 'A-1', 'email' => 'info@example.com', 'phone' => '+358 40 123 4567',
            'website' => 'https://housing.example.com', 'address' => "Katu 1\n00100 Helsinki", 'billing_address' => "PL 1\n00101 Helsinki", 'billing_email' => 'laskut@example.com',
            'payment_term_days' => 14, 'category_id' => $housing->id, 'notes' => '  Avaimet: aula  ', 'created_by' => $maija->id,
            'created_at' => '2025-01-02 08:30:00', 'updated_at' => '2025-06-30 23:59:59',
        ]);
        $customer->tags()->attach(Tag::query()->create(['name' => 'avainasiakas']));
        $person = Customer::factory()->archived()->create(['kind' => 'person', 'name' => 'Pat Example', 'payment_term_days' => 0]);
        $deleted = Customer::factory()->create();

        app(Merge::class)->run($customer, $merged, [], $admin);
        $activity = new Activity(['kind' => 'call', 'happened_on' => '2026-02-28', 'body' => "Soitto\n\nToinen rivi"]);
        $activity->forceFill(['customer_id' => $customer->id, 'created_by' => $maija->id])->save();
        $reference = new CustomerReference(['app' => 'quotation-calculator', 'record_id' => 'customer:7', 'title' => 'Asunto Oy Esimerkki', 'url' => 'https://quotes.old.example/customers?edit=7']);
        $reference->forceFill(['customer_id' => $customer->id])->save();
        CustomerDistinction::query()->create(['customer_id' => $customer->id, 'other_id' => $person->id]);
        AuditEvent::record(AuditAction::Updated, $maija, $customer, ['name', 'email']);
        AuditEvent::record(AuditAction::Deleted, $admin, $deleted);
        $id = $deleted->id;
        $deleted->delete();
        Setting::current()->forceFill(['organization_name' => 'Oikea Yritys Oy'])->save();

        return ['maija' => $maija, 'customer' => $customer->refresh(), 'merged' => $merged->refresh(), 'deleted' => $id];
    }

    /**
     * The document without `exportedAt`, with every user ref replaced by the user's email address, and the users that
     * the import matched reduced to their email address.
     *
     * @param  array<string, mixed>  $document
     * @param  list<string>  $matched
     * @return array<string, mixed>
     */
    private static function canonical(array $document, array $matched): array
    {
        unset($document['exportedAt']);
        $emails = array_column($document['users'], 'email', 'ref');
        foreach (SuiteData::tables() as $table) {
            foreach ($table->fields as $field) {
                if ($field->type !== 'user') {
                    continue;
                }
                foreach ($document['data'][$table->key] as $i => $record) {
                    $document['data'][$table->key][$i][$field->key] = $record[$field->key] === null ? null : $emails[$record[$field->key]];
                }
            }
        }
        $users = array_map(fn (array $u) => in_array($u['email'], $matched, true) ? ['email' => $u['email']] : array_diff_key($u, ['ref' => true]), $document['users']);
        usort($users, fn (array $a, array $b) => $a['email'] <=> $b['email']);
        $document['users'] = $users;
        // Rows of the audit log get new ids.
        $document['data']['auditEvents'] = array_map(fn (array $e) => array_diff_key($e, ['id' => true]), $document['data']['auditEvents']);

        return $document;
    }

    public function test_the_endpoints_are_not_there_without_single_sign_on(): void
    {
        Http::preventStrayRequests();

        $this->api('GET', '/api/suite/export', 'anything')->assertNotFound();
        $this->api('GET', '/api/suite/import', 'anything')->assertNotFound();
        $this->api('POST', '/api/suite/import', 'anything', ['document' => []])->assertNotFound();
    }

    public function test_only_administrators_may_export_and_import(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);

        foreach (['GET /api/suite/export', 'GET /api/suite/import', 'POST /api/suite/import'] as $endpoint) {
            [$method, $path] = explode(' ', $endpoint);
            $this->api($method, $path, null)->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer');
            foreach (['viewer', 'editor'] as $role) {
                $this->api($method, $path, $this->token($role, 'sub-'.$role, $role.'@example.com'), ['document' => []])
                    ->assertForbidden()->assertHeader('Cache-Control', 'no-store, private');
            }
        }
        $this->assertSame(0, Customer::query()->count());
    }

    public function test_the_round_trip_gives_the_same_document(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $this->api('GET', '/api/suite/import', $this->token())->assertOk();
        ['customer' => $customer, 'merged' => $merged, 'deleted' => $deleted] = $this->fill();
        $first = $this->export();

        $this->assertSame([1, self::CLIENT_ID, 'customer-management-suite-export', 1], [$first['contract'], $first['app'], $first['format'], $first['formatVersion']]);
        $this->assertSame(trim((string) file_get_contents(base_path('VERSION'))), $first['appVersion']);
        $this->assertSame('2026-03-10T07:00:00Z', $first['exportedAt']);
        $this->assertSame(['categories' => 2, 'tags' => 1, 'customers' => 3, 'contacts' => 1, 'customerTags' => 1, 'activities' => 1, 'references' => 1, 'distinctions' => 1, 'auditEvents' => 3], $first['counts']);
        $this->assertSame(['admin@example.com', 'maija.virtanen@example.com', 'former@example.com'], array_column($first['users'], 'email'));
        $this->assertSame([true, true, false], array_column($first['users'], 'active'));
        $this->assertSame(['locale' => 'en'], $first['users'][1]['prefs']);
        $this->assertSame(['organizationName' => 'Oikea Yritys Oy'], $first['data']['settings']);
        [$exportedMerged, $exported] = $first['data']['customers'];
        $this->assertSame([$merged->id, $customer->id, '2026-03-10T07:00:00Z'], [$exportedMerged['id'], $exportedMerged['mergedIntoId'], $exportedMerged['mergedAt']]);
        $this->assertSame([
            'id' => $customer->id, 'kind' => 'organization', 'name' => 'Asunto Oy Esimerkki', 'businessId' => '1234567-1', 'customerNumber' => 'A-1', 'email' => 'info@example.com', 'phone' => '+358 40 123 4567',
            'website' => 'https://housing.example.com', 'address' => "Katu 1\n00100 Helsinki", 'billingAddress' => "PL 1\n00101 Helsinki", 'billingEmail' => 'laskut@example.com', 'paymentTermDays' => 14,
            'categoryId' => $first['data']['categories'][0]['id'], 'notes' => '  Avaimet: aula  ', 'archivedAt' => null, 'mergedIntoId' => null, 'mergedAt' => null, 'createdBy' => $first['users'][1]['ref'],
            'createdAt' => '2025-01-02T06:30:00Z', 'updatedAt' => $exported['updatedAt'],
        ], $exported, 'The columns that are only for finding duplicates are not exported.');
        $this->assertSame(['quotation-calculator', 'customer:7'], [$first['data']['references'][0]['app'], $first['data']['references'][0]['recordId']]);
        $this->assertSame([$deleted, 'deleted'], [$first['data']['auditEvents'][2]['customerId'], $first['data']['auditEvents'][2]['event']]);

        // Into an empty installation, which has example data.
        $this->emptyInstallation();
        $this->api('POST', '/api/suite/demo', $this->token())->assertOk();
        $this->api('GET', '/api/suite/import', $this->token())->assertOk()->assertJson(['empty' => true, 'demo' => true, 'blocking' => [], 'importedFrom' => null]);
        $this->import($first)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertExactJson([
            'contract' => 1, 'app' => self::CLIENT_ID, 'imported' => $first['counts'], 'users' => ['matched' => 1, 'created' => 2],
        ]);
        $this->assertSame(0, Customer::query()->where('demo', true)->count(), 'The import removes the example data.');
        $this->assertSame(0, User::query()->where('demo', true)->count());

        $second = $this->export();
        $this->assertSame(self::canonical($first, ['admin@example.com']), self::canonical($second, ['admin@example.com']));

        // The other apps' references keep working, also those to the merged customer.
        $items = $this->api('GET', '/api/suite/directory?ids=customer:'.$merged->id, $this->token())->assertOk()->json('items');
        $this->assertSame(['customer:'.$customer->id, ['customer:'.$merged->id]], [$items[0]['id'], $items[0]['mergedFrom']]);
        $this->assertSame(['esimerkki', '12345671'], [explode(' ', Customer::query()->findOrFail($customer->id)->name_key)[1], Customer::query()->findOrFail($customer->id)->business_id_key]);

        // The people who were not here before have no password or subject, and new records get new ids: never the id of
        // a deleted customer.
        $maija = User::query()->where('email', 'maija.virtanen@example.com')->sole();
        $this->assertSame([null, null, 'viewer', 'en'], [$maija->getRawOriginal('password'), $maija->oidc_subject, $maija->role->value, $maija->locale]);
        $this->assertFalse(User::query()->where('email', 'former@example.com')->sole()->is_active);
        $this->assertGreaterThan($deleted, Customer::factory()->contact('New')->create()->id);
        $this->assertGreaterThan(max(array_column($first['data']['categories'], 'id')), Category::query()->create(['name' => 'Uusi', 'color' => 'green'])->id);
        $this->assertGreaterThan($first['data']['contacts'][0]['id'], (int) Contact::query()->max('id'));
        $this->api('GET', '/api/suite/import', $this->token())->assertOk()
            ->assertJson(['empty' => false, 'demo' => false, 'importedFrom' => '6f1c2a52-6a39-4a4e-9d55-3c1f0f7c8e21']);
    }

    public function test_the_export_leaves_out_example_data_and_references_to_it(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $this->api('POST', '/api/suite/demo', $this->token())->assertOk();
        $this->assertTrue(Setting::current()->demo);
        $demoUser = User::query()->where('demo', true)->firstOrFail();
        $real = Customer::factory()->create(['name' => 'Real', 'category_id' => Category::query()->where('demo', true)->firstOrFail()->id, 'created_by' => $demoUser->id]);

        $document = $this->export();

        $this->assertSame(['admin@example.com'], array_column($document['users'], 'email'));
        $this->assertSame([1, $real->id], [array_sum($document['counts']), $document['data']['customers'][0]['id']]);
        $this->assertSame([null, null], [$document['data']['customers'][0]['categoryId'], $document['data']['customers'][0]['createdBy']]);
        $this->assertNull($document['data']['settings']['organizationName'], 'The name the example data filled in is not exported.');
        $this->assertStringNotContainsString('demo.invalid', (string) json_encode($document));
        $this->assertSame(['ref', 'email', 'name', 'active', 'prefs'], array_keys($document['users'][0]));
    }

    public function test_an_application_with_its_own_data_refuses_the_import(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $this->api('GET', '/api/suite/import', $this->token())->assertOk()->assertExactJson([
            'contract' => 1, 'app' => self::CLIENT_ID, 'empty' => true, 'blocking' => [], 'demo' => false,
            'accepts' => [['format' => 'customer-management-suite-export', 'formatVersions' => [1]]], 'importedFrom' => null,
        ]);
        $this->assertSame('{}', json_encode($this->api('GET', '/api/suite/import', $this->token())->getData()->blocking));
        $document = $this->export();

        // Users and settings do not count.
        $admin = User::factory()->create();
        Setting::current()->update(['organization_name' => 'Oy']);
        $this->api('GET', '/api/suite/import', $this->token())->assertOk()->assertJsonPath('empty', true);

        $customers = Customer::factory()->count(2)->create();
        $this->api('GET', '/api/suite/import', $this->token())->assertOk()->assertJson(['empty' => false, 'blocking' => ['customers' => 2]]);
        $this->import($document)->assertStatus(409)->assertExactJson(['error' => 'not_empty', 'blocking' => ['customers' => 2]]);

        // The ids of deleted customers have been used here: another customer cannot get them.
        AuditEvent::record(AuditAction::Deleted, $admin, $customers[0]);
        Customer::query()->get()->each->delete();
        $this->import($document)->assertStatus(409)->assertExactJson(['error' => 'not_empty', 'blocking' => ['auditEvents' => 1]]);
        $this->assertSame(['Oy', null], [Setting::current()->organization_name, Setting::current()->suite_import_id]);
    }

    public function test_an_unsupported_or_invalid_document_changes_nothing(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $this->api('GET', '/api/suite/import', $this->token())->assertOk();
        $this->fill();
        $document = $this->export();
        $this->emptyInstallation();
        $this->api('POST', '/api/suite/demo', $this->token())->assertOk();
        $state = fn () => [User::query()->count(), Customer::query()->pluck('id')->all(), Activity::query()->count(), Setting::current()->toArray()];
        $before = $state();

        $this->import(['format' => 'customer-management-suite-export', 'formatVersion' => 2] + $document)->assertStatus(400)->assertExactJson(['error' => 'unsupported_format']);
        $this->import(['format' => 'contract-reminder-suite-export'] + $document)->assertStatus(400)->assertExactJson(['error' => 'unsupported_format']);

        $broken = $document;
        $broken['data']['contacts'][0]['customerId'] = 999;
        $this->import($broken)->assertStatus(400)->assertExactJson(['error' => 'invalid_document', 'detail' => 'data.contacts id '.$document['data']['contacts'][0]['id'].': customerId 999 is not in data.customers']);

        $set = fn (string $table, int $index, array $values) => fn (array $d) => array_replace_recursive($d, ['data' => [$table => [$index => $values]]]);
        $id = fn (int $index) => $document['data']['customers'][$index]['id'];
        $invalid = [
            'an unknown user' => $set('customers', 0, ['createdBy' => 'nobody']),
            'a duplicate id' => $set('customers', 1, ['id' => $id(0)]),
            'a wrong type' => $set('contacts', 0, ['isPrimary' => 'yes']),
            'an empty name' => $set('customers', 1, ['name' => ' ']),
            'an invalid enum' => $set('customers', 1, ['kind' => 'company']),
            'a payment term that is too long' => $set('customers', 1, ['paymentTermDays' => 366]),
            'a website that is not a web address' => $set('customers', 1, ['website' => 'javascript:alert(1)']),
            'a customer merged into itself' => $set('customers', 0, ['mergedIntoId' => $id(0)]),
            'a merge without a time' => $set('customers', 0, ['mergedAt' => null]),
            'a chain of merges' => $set('customers', 1, ['mergedIntoId' => $id(2), 'mergedAt' => '2026-03-10T07:00:00Z']),
            'a merge into a customer that is not there' => $set('customers', 0, ['mergedIntoId' => 999]),
            'an invalid app of a reference' => $set('references', 0, ['app' => 'Quotation Calculator']),
            'an invalid record of a reference' => $set('references', 0, ['recordId' => 'two words']),
            'a reference that is not a web address' => $set('references', 0, ['url' => 'javascript:alert(1)']),
            'the same reference twice' => function (array $d) {
                $d['data']['references'][] = ['id' => 99] + $d['data']['references'][0];

                return $d;
            },
            'a pair in the wrong order' => $set('distinctions', 0, ['customerId' => $id(2), 'otherId' => $id(1)]),
            'text in the audit log' => $set('auditEvents', 1, ['fields' => 'name: Pat Example']),
            'an unknown event' => $set('auditEvents', 1, ['event' => 'read']),
            'a day that does not exist' => $set('activities', 0, ['happenedOn' => '2026-02-30']),
            'a duplicate email' => fn (array $d) => array_replace_recursive($d, ['users' => [1 => ['email' => 'ADMIN@example.com']]]),
            'a missing settings object' => function (array $d) {
                unset($d['data']['settings']);

                return $d;
            },
        ];
        foreach ($invalid as $case => $change) {
            $response = $this->import($change($document));
            $this->assertSame([400, 'invalid_document'], [$response->status(), $response->json('error')], $case);
        }
        $this->api('POST', '/api/suite/import', $this->token(), ['document' => $document, 'urlRewrites' => []])->assertStatus(400)->assertJsonPath('detail', 'exportId must be a string of 1 to 100 characters');
        $this->import($document, [['from' => 'ftp://x', 'to' => 'https://y.example']])->assertStatus(400)->assertJsonPath('error', 'invalid_document');

        $this->assertSame($before, $state(), 'The example data stays too when the import is refused.');
        $this->assertNull(Setting::current()->suite_import_id);
    }

    public function test_users_are_matched_by_email_without_regard_to_case(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $this->api('GET', '/api/suite/import', $this->token())->assertOk();
        ['maija' => $maija, 'customer' => $customer] = $this->fill();
        $document = $this->export();
        $this->emptyInstallation();
        $this->api('GET', '/api/suite/import', $this->token())->assertOk();
        $local = User::factory()->create(['name' => 'Maija V.', 'email' => 'MAIJA.virtanen@EXAMPLE.com', 'locale' => 'fi']);

        $this->import($document)->assertOk()->assertJsonPath('users', ['matched' => 2, 'created' => 1]);

        $this->assertSame(1, User::query()->whereRaw('lower(email) = ?', ['maija.virtanen@example.com'])->count());
        $this->assertSame(['Maija V.', 'fi'], [$local->fresh()?->name, $local->fresh()?->locale], 'A matched user keeps their own details.');
        $this->assertSame($local->id, Customer::query()->findOrFail($customer->id)->created_by);
        $this->assertSame($local->id, Activity::query()->sole()->created_by);
        $this->assertNotSame($maija->id, $local->id);
    }

    public function test_url_rewrites_change_links_to_suite_apps_only(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $this->api('GET', '/api/suite/import', $this->token())->assertOk();
        ['customer' => $customer] = $this->fill();
        foreach (['https://quotes.old.example.org/x', 'https://quotes.old.example/archive/3'] as $i => $url) {
            (new CustomerReference(['app' => 'timesheet', 'record_id' => 'customer:'.$i, 'title' => 'x', 'url' => $url]))->forceFill(['customer_id' => $customer->id])->save();
        }
        $document = $this->export();
        $this->emptyInstallation();

        $this->import($document, [
            ['from' => 'https://quotes.old.example', 'to' => 'https://quotes.new.example'],
            ['from' => 'https://quotes.old.example/archive', 'to' => 'https://archive.new.example/a'],
            ['from' => 'https://housing.example.com', 'to' => 'https://wrong.example'],
        ])->assertOk();

        $this->assertSame(
            ['https://quotes.new.example/customers?edit=7', 'https://quotes.old.example.org/x', 'https://archive.new.example/a/3'],
            CustomerReference::query()->orderBy('id')->pluck('url')->all(),
        );
        $this->assertSame('https://housing.example.com', Customer::query()->findOrFail($customer->id)->website, 'Other links stay.');
    }
}
