<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use App\Oidc\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeOidcProvider;
use Tests\TestCase;

/** GET /api/suite/directory: the customers for the other apps of the suite (integration contract 1). */
class SuiteDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENT_ID = 'customer-management';

    private FakeOidcProvider $provider;

    private function token(string $role = 'viewer'): string
    {
        return $this->provider->sign($this->provider->person('sub-'.$role, $role.'@example.com', $role));
    }

    private function directory(?string $token, string $query = '', ?string $language = null): TestResponse
    {
        return $this->getJson('/api/suite/directory'.$query, array_filter([
            'Authorization' => $token === null ? null : 'Bearer '.$token,
            'Accept-Language' => $language,
        ]));
    }

    /** @return list<string> */
    private function ids(string $query): array
    {
        return array_column($this->directory($this->token(), $query)->assertOk()->json('items'), 'id');
    }

    public function test_the_endpoint_is_not_there_without_single_sign_on(): void
    {
        Http::preventStrayRequests();

        $this->directory('anything')->assertNotFound();
    }

    public function test_a_missing_or_invalid_token_gets_401_and_a_person_without_a_role_gets_403(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $person = $this->provider->person('sub-v', 'v@example.com', 'viewer');

        $this->directory(null, language: 'en')->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson(['error' => 'unauthorized', 'message' => 'Sign in: the request has no access token.']);
        foreach (['not.a.token', $this->provider->signWithWrongKey($person), $this->provider->sign(['aud' => ['suite-portal']] + $person), $this->provider->sign(['exp' => now()->getTimestamp() - 120] + $person)] as $token) {
            $this->directory($token)->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer error="invalid_token"')->assertJsonPath('error', 'invalid_token');
        }
        $noRole = $this->provider->sign($this->provider->person('sub-x', 'x@example.com', 'supervisor'));
        $this->directory($noRole, language: 'fi')->assertForbidden()->assertJsonPath('error', 'forbidden')->assertJsonPath('message', __('sso.errors.forbidden', [], 'fi'));
    }

    public function test_every_role_finds_the_customers_in_use(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $housing = Customer::factory()->contact('Anna Laine', 'anna@example.com', '040 2')->create([
            'name' => 'Asunto Oy Esimerkki', 'business_id' => '1234567-1', 'customer_number' => '1001', 'email' => 'info@example.com', 'phone' => '040 1', 'address' => "Katu 1\n00100 Helsinki",
            'billing_address' => "PL 1\n00101 Helsinki", 'billing_email' => 'laskut@example.com', 'payment_term_days' => 14, 'notes' => 'Salainen huomautus',
        ]);
        $person = Customer::factory()->contact('Pat Example', 'pat@example.com', '040 3')->create(['name' => 'Pat Example', 'kind' => 'person']);
        Customer::factory()->archived()->create(['name' => 'Asunto Oy Arkistoitu']);
        Customer::factory()->mergedInto($housing)->create(['name' => 'Asunto Oy Yhdistetty']);

        $url = FakeOidcProvider::BASE_URL.'/customers/';
        $all = $this->directory($this->token(), language: 'en')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame([], $all->headers->getCookies(), 'The endpoint is stateless.');
        $this->assertSame(['contract' => 1, 'app' => self::CLIENT_ID, 'name' => 'Customer Management', 'items' => [
            [
                'id' => 'customer:'.$housing->id, 'name' => 'Asunto Oy Esimerkki', 'kind' => 'organization', 'customerNumber' => '1001', 'businessId' => '1234567-1',
                'contactPerson' => 'Anna Laine', 'email' => 'info@example.com', 'phone' => '040 1', 'address' => "Katu 1\n00100 Helsinki",
                'billingAddress' => "PL 1\n00101 Helsinki", 'billingEmail' => 'laskut@example.com', 'paymentTermDays' => 14, 'url' => $url.$housing->id,
            ],
            // Without an email address and phone number of its own a customer has those of its main contact.
            [
                'id' => 'customer:'.$person->id, 'name' => 'Pat Example', 'kind' => 'person', 'customerNumber' => '', 'businessId' => '',
                'contactPerson' => 'Pat Example', 'email' => 'pat@example.com', 'phone' => '040 3', 'address' => '',
                'billingAddress' => '', 'billingEmail' => '', 'paymentTermDays' => null, 'url' => $url.$person->id,
            ],
        ]], $all->json(), 'Sorted by name; the notes stay in the app.');
        $this->assertSame('Asiakkuudenhallinta', $this->directory($this->token('editor'), language: 'fi')->json('name'));

        foreach (['ESIMERKKI', '1234567', 'laine', 'INFO@example', '%20asunto%20'] as $q) {
            $this->assertSame(['customer:'.$housing->id], $this->ids('?q='.$q), $q);
        }
        $this->assertSame([], $this->ids('?q=nothing'));
        $this->assertSame([], $this->ids('?q=arkistoitu'));
        $this->assertCount(1, $this->ids('?limit=1'));
        Customer::factory()->count(25)->create();
        $this->assertCount(20, $this->ids(''));
        $this->assertCount(27, $this->ids('?limit=50'));
    }

    public function test_the_current_details_are_asked_with_ids_also_of_archived_and_merged_customers(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $remaining = Customer::factory()->create(['name' => 'Remaining']);
        $first = Customer::factory()->mergedInto($remaining)->create(['name' => 'First']);
        $second = Customer::factory()->mergedInto($remaining)->create(['name' => 'Second']);
        $archived = Customer::factory()->archived()->create(['name' => 'Archived']);
        $active = Customer::factory()->create(['name' => 'Other']);
        $ask = fn (string $ids) => $this->directory($this->token(), '?ids='.$ids)->assertOk()->json('items');

        $items = $ask("customer:{$first->id},customer:{$archived->id},customer:999999,partner:1,customer:0");
        $this->assertSame(['customer:'.$archived->id, 'customer:'.$remaining->id], array_column($items, 'id'));
        $this->assertTrue($items[0]['archived']);
        $this->assertArrayNotHasKey('mergedFrom', $items[0]);
        $this->assertSame(['Remaining', ['customer:'.$first->id]], [$items[1]['name'], $items[1]['mergedFrom']]);
        $this->assertArrayNotHasKey('archived', $items[1]);

        // One item for the remaining customer, also when several of its ids are asked.
        $items = $ask("customer:{$second->id},customer:{$remaining->id},customer:{$first->id}");
        $this->assertCount(1, $items);
        $this->assertSame(['customer:'.$first->id, 'customer:'.$second->id], $items[0]['mergedFrom']);
        $this->assertArrayNotHasKey('mergedFrom', $ask('customer:'.$active->id)[0]);
        $this->assertSame([], $ask(''));

        // Merged through the page: the old id keeps leading to the right customer.
        $this->actingAs($this->editor())->post(route('duplicates.merge', [$active, $remaining]), ['confirmed' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(['customer:'.$active->id, ['customer:'.$first->id]], [$ask('customer:'.$first->id)[0]['id'], $ask('customer:'.$first->id)[0]['mergedFrom']]);
    }

    public function test_invalid_parameters_get_400_with_a_message(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);

        $this->directory($this->token(), '?q='.str_repeat('a', 101), 'en')->assertStatus(400)
            ->assertExactJson(['error' => 'validation', 'message' => 'q must be at most 100 characters.']);
        foreach (['0', '51', 'abc', '-1', '1.5'] as $limit) {
            $this->directory($this->token(), '?limit='.$limit, 'en')->assertStatus(400)
                ->assertExactJson(['error' => 'validation', 'message' => 'limit must be a whole number from 1 to 50.']);
        }
        $many = implode(',', array_map(fn (int $i) => 'customer:'.$i, range(1, 51)));
        foreach ([$many, 'customer:1,two%20words', str_repeat('a', 81)] as $ids) {
            $this->directory($this->token(), '?ids='.$ids, 'en')->assertStatus(400)
                ->assertExactJson(['error' => 'validation', 'message' => 'ids must be at most 50 ids separated by commas.']);
        }
        $this->directory($this->token(), '?q[]=x')->assertStatus(400)->assertJsonPath('error', 'validation');
        $this->directory($this->token(), '?ids[]=x')->assertStatus(400)->assertJsonPath('error', 'validation');
        $this->assertSame(1, User::query()->count());
    }

    public function test_the_app_has_no_agenda_or_notifications(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);

        foreach (['agenda', 'notifications', 'customer-records'] as $path) {
            $this->getJson('/api/suite/'.$path, ['Authorization' => 'Bearer '.$this->token('admin')])->assertNotFound();
        }
    }

    public function test_settings_that_cannot_work_are_reported(): void
    {
        FakeOidcProvider::install(self::CLIENT_ID);
        foreach (['SUITE_DIRECTORY_URLS' => 'oidc.directory_urls', 'SUITE_CUSTOMER_RECORDS_URLS' => 'oidc.customer_records_urls'] as $name => $key) {
            $problem = $name.' must be addresses that start with https:// or http://, separated by commas.';
            config([$key => 'https://a.example,b.example']);
            $this->assertContains($problem, Settings::problems());
            config([$key => ' https://a.example/ , http://b:8080, https://a.example,']);
            $this->assertSame([], Settings::problems());
        }
        $this->assertSame(['https://a.example', 'http://b:8080'], Settings::directoryUrls());
        $this->assertTrue(Settings::directoryEnabled() && Settings::customerRecordsEnabled());

        // Without single sign-on there is no person's token to send, so both are off.
        config(['oidc.issuer' => '']);
        $this->assertFalse(Settings::directoryEnabled() || Settings::customerRecordsEnabled());
    }
}
