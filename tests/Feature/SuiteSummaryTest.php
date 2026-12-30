<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeOidcProvider;
use Tests\TestCase;

/** GET /api/suite/summary for the Business Suite dashboard (integration contract 1). */
class SuiteSummaryTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENT_ID = 'customer-management';

    private FakeOidcProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 3, 10)->setTime(9, 0));
    }

    private function summary(?string $token, ?string $language = null): TestResponse
    {
        $headers = ['Accept' => 'application/json'];
        if ($token !== null) {
            $headers['Authorization'] = 'Bearer '.$token;
        }
        if ($language !== null) {
            $headers['Accept-Language'] = $language;
        }

        return $this->get('/api/suite/summary', $headers);
    }

    /** @return array<string, array{id: string, label: string, value: int, tone: string, url: string}> */
    private function items(TestResponse $response): array
    {
        return collect($response->json('items'))->keyBy('id')->all();
    }

    public function test_the_endpoint_is_not_there_without_single_sign_on(): void
    {
        Http::preventStrayRequests();

        $this->summary('anything')->assertNotFound();
    }

    public function test_a_missing_or_invalid_token_gets_401(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $admin = $this->provider->person('sub-admin', 'admin@example.com', 'admin');

        $this->summary(null)->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer')->assertHeader('Cache-Control', 'no-store, private');
        $invalid = [
            'garbage' => 'not.a.token',
            'unknown key' => $this->provider->signWithUnknownKey($admin),
            'bad signature' => $this->provider->signWithWrongKey($admin),
            'wrong issuer' => $this->provider->sign(['iss' => 'https://elsewhere.example.test/realms/suite'] + $admin),
            'wrong audience' => $this->provider->sign(['aud' => ['suite-portal', 'another-app']] + $admin),
            'expired' => $this->provider->sign(['exp' => now()->getTimestamp() - 120] + $admin),
            'no subject' => $this->provider->sign(['sub' => ''] + $admin),
        ];
        foreach ($invalid as $name => $token) {
            $response = $this->summary($token);
            $this->assertSame(401, $response->status(), $name);
            $response->assertHeader('WWW-Authenticate', 'Bearer error="invalid_token"');
        }
        $this->assertSame(0, User::query()->count());
    }

    public function test_a_person_without_a_role_or_a_deactivated_user_gets_403(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);

        $this->summary($this->provider->sign($this->provider->person('sub-x', 'x@example.com', 'supervisor')))->assertForbidden();

        $this->viewer(['email' => 'gone@example.com', 'is_active' => false]);
        $this->summary($this->provider->sign($this->provider->person('sub-gone', 'gone@example.com', 'viewer')))->assertForbidden();

        $this->editor(['email' => 'unverified@example.com']);
        $claims = $this->provider->person('sub-u', 'unverified@example.com', 'editor');
        $claims['email_verified'] = false;
        $this->summary($this->provider->sign($claims))->assertForbidden();
    }

    public function test_the_summary_has_translated_items_that_link_to_the_pages(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $old = Customer::factory()->create(['name' => 'Pinecourt', 'created_at' => '2025-12-01 12:00:00']);
        Customer::factory()->create(['name' => 'Pinecourt Ltd', 'created_at' => '2026-03-01 12:00:00']);
        Customer::factory()->archived()->create();
        Customer::factory()->mergedInto($old)->create();

        // The suite dashboard's token has several audiences.
        $claims = $this->provider->person('sub-admin', 'admin@example.com', 'admin');
        $claims['aud'] = ['suite-portal', self::CLIENT_ID, 'another-app'];
        $token = $this->provider->sign($claims);

        $response = $this->summary($token, 'fi')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame([], $response->headers->getCookies(), 'The endpoint is stateless.');
        $response->assertJsonPath('contract', 1)->assertJsonPath('app', self::CLIENT_ID);
        $items = $this->items($response);
        $this->assertSame(['customers' => [2, 'neutral'], 'new_customers' => [1, 'neutral'], 'duplicates' => [1, 'warning']], array_map(fn (array $i) => [$i['value'], $i['tone']], $items));
        $this->assertSame(FakeOidcProvider::BASE_URL.'/customers', $items['customers']['url']);
        $this->assertSame(FakeOidcProvider::BASE_URL.'/duplicates', $items['duplicates']['url']);
        foreach (['fi' => 'fi', 'en-GB,en;q=0.8' => 'en', 'de-DE,de;q=0.9' => 'fi'] as $header => $locale) {
            foreach ($this->items($this->summary($token, $header)->assertOk()) as $id => $item) {
                $this->assertSame(__('sso.summary.'.$id, ['days' => 30], $locale), $item['label']);
            }
        }

        // The person was created at the first call, with the role from the token.
        $this->assertSame(UserRole::Admin, User::query()->where('oidc_subject', 'sub-admin')->sole()->role);
    }

    public function test_viewers_do_not_get_the_number_of_duplicates_and_zero_is_neutral(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $summary = fn (string $role) => $this->items($this->summary($this->provider->sign($this->provider->person('sub-'.$role, $role.'@example.com', $role)))->assertOk());

        $this->assertSame(['customers', 'new_customers'], array_keys($summary('viewer')));
        $items = $summary('editor');
        $this->assertSame(['customers', 'new_customers', 'duplicates'], array_keys($items));
        foreach ($items as $item) {
            $this->assertSame([0, 'neutral'], [$item['value'], $item['tone']]);
        }
    }
}
