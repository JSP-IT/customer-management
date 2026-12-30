<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeOidcProvider;
use Tests\TestCase;

/** GET /api/suite/feed for the "Today" feed of the Business Suite dashboard (integration contract 1). */
class SuiteFeedTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENT_ID = 'customer-management';

    private FakeOidcProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        // 9.00 in the application's time zone, Europe/Helsinki.
        $this->travelTo(now()->setDate(2026, 3, 10)->setTime(9, 0));
    }

    /** @param array<string, mixed> $query */
    private function feed(?string $token, array $query = [], ?string $language = null): TestResponse
    {
        $headers = ['Accept' => 'application/json'];
        if ($token !== null) {
            $headers['Authorization'] = 'Bearer '.$token;
        }
        if ($language !== null) {
            $headers['Accept-Language'] = $language;
        }

        return $this->get('/api/suite/feed'.($query === [] ? '' : '?'.http_build_query($query)), $headers);
    }

    private function token(string $subject, string $email, string $role): string
    {
        return $this->provider->sign($this->provider->person($subject, $email, $role));
    }

    /** @return array<string, array<string, mixed>> */
    private function items(TestResponse $response): array
    {
        return collect($response->assertOk()->json('items'))->keyBy('id')->all();
    }

    /** A customer added at the given time in the application's time zone. */
    private function customer(string $createdAt, array $attributes = []): Customer
    {
        return Customer::factory()->create(['created_at' => $createdAt] + $attributes);
    }

    public function test_the_endpoint_is_not_there_without_single_sign_on(): void
    {
        Http::preventStrayRequests();

        $this->feed('anything')->assertNotFound();
    }

    public function test_a_missing_or_invalid_token_gets_401(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $admin = $this->provider->person('sub-admin', 'admin@example.com', 'admin');

        $this->feed(null)->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer')->assertHeader('Cache-Control', 'no-store, private');
        $this->feed('not.a.token')->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer error="invalid_token"');
        $this->feed($this->provider->signWithWrongKey($admin))->assertUnauthorized();
        $this->feed($this->provider->sign(['aud' => ['suite-portal']] + $admin))->assertUnauthorized();
        $this->feed($this->provider->sign(['exp' => now()->getTimestamp() - 120] + $admin))->assertUnauthorized();
        $this->assertSame(0, User::query()->count());
    }

    public function test_a_person_without_a_role_or_a_deactivated_user_gets_403(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);

        $this->feed($this->token('sub-x', 'x@example.com', 'supervisor'))->assertForbidden()->assertHeader('Cache-Control', 'no-store, private');

        $this->viewer(['email' => 'gone@example.com', 'is_active' => false]);
        $this->feed($this->token('sub-gone', 'gone@example.com', 'viewer'))->assertForbidden();
    }

    public function test_an_invalid_date_or_time_zone_gets_400(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $token = $this->token('sub-v', 'v@example.com', 'viewer');

        foreach (['2026-02-30', '2026-3-10', 'today', '10.03.2026', '2026-03-10T00:00:00'] as $date) {
            $this->feed($token, ['date' => $date], 'en')->assertStatus(400)->assertExactJson(['error' => 'validation', 'message' => 'date must be a day (YYYY-MM-DD).'])->assertHeader('Cache-Control', 'no-store, private');
        }
        foreach (['Mars/Olympus', '+02:00', 'EET2', 'europe/helsinki'] as $zone) {
            $this->feed($token, ['date' => '2026-03-10', 'tz' => $zone], 'fi')->assertStatus(400)->assertExactJson(['error' => 'validation', 'message' => __('sso.errors.tz', [], 'fi')]);
        }
        $this->feed($token, ['date' => ['2026-03-10']])->assertStatus(400);
        $this->feed($token, ['date' => '2026-03-10', 'tz' => 'Europe/Helsinki'])->assertOk();
    }

    public function test_customers_added_and_activity_written_during_the_day_up_to_now(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $creator = $this->editor(['name' => 'Carl Creator', 'email' => 'carl@example.com', 'oidc_subject' => 'sub-c']);
        $early = $this->customer('2026-03-10 01:30:00', ['name' => 'Early', 'created_by' => $creator->id]); // 2026-03-09 23:30 UTC.
        $morning = $this->customer('2026-03-10 08:15:00', ['name' => 'Morning']);
        $yesterday = $this->customer('2026-03-09 23:59:59', ['name' => 'Yesterday']);
        $this->customer('2026-03-10 10:00:00', ['name' => 'Later today']); // After now.
        $this->customer('2026-03-10 08:00:00', ['name' => 'Merged', 'merged_into_id' => $morning->id]);
        $activity = new Activity(['kind' => 'meeting', 'happened_on' => '2026-03-01', 'body' => 'Confidential text']);
        $activity->forceFill(['customer_id' => $yesterday->id, 'created_by' => $creator->id, 'created_at' => '2026-03-10 08:30:00'])->save();
        $token = $this->token('sub-v', 'v@example.com', 'viewer');

        $response = $this->feed($token, ['date' => '2026-03-10', 'tz' => 'Europe/Helsinki'], 'fi')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('contract', 1)->assertJsonPath('app', self::CLIENT_ID)->assertJsonPath('date', '2026-03-10')->assertDontSee('Confidential text');
        $this->assertSame([], $response->headers->getCookies(), 'The endpoint is stateless.');
        $items = $this->items($response);
        $this->assertSame(['customer:'.$early->id.':added', 'customer:'.$morning->id.':added', 'activity:'.$activity->id], array_keys($items));
        $this->assertSame([
            'id' => 'customer:'.$early->id.':added',
            'kind' => 'activity',
            'time' => '2026-03-10T01:30:00+02:00',
            'allDay' => false,
            'title' => 'Asiakas lisätty: Early',
            'detail' => __('sso.feed.by', ['name' => 'Carl Creator'], 'fi'),
            'tone' => 'neutral',
            'url' => FakeOidcProvider::BASE_URL.'/customers/'.$early->id,
            'mine' => false,
        ], $items['customer:'.$early->id.':added']);
        $this->assertArrayNotHasKey('detail', $items['customer:'.$morning->id.':added']);
        $this->assertSame([__('sso.feed.meeting', ['name' => 'Yesterday'], 'fi'), FakeOidcProvider::BASE_URL.'/customers/'.$yesterday->id], [$items['activity:'.$activity->id]['title'], $items['activity:'.$activity->id]['url']]);
        $this->assertSame([true, false, true], array_column($this->feed($this->token('sub-c', 'carl@example.com', 'editor'))->json('items'), 'mine'));

        // In UTC the early customer was added the day before.
        $utc = $this->items($this->feed($token, ['date' => '2026-03-10', 'tz' => 'UTC']));
        $this->assertSame(['customer:'.$morning->id.':added', 'activity:'.$activity->id], array_keys($utc));
        $this->assertSame('2026-03-10T06:15:00+00:00', $utc['customer:'.$morning->id.':added']['time']);
        $this->assertSame(['customer:'.$yesterday->id.':added', 'customer:'.$early->id.':added'], array_keys($this->items($this->feed($token, ['date' => '2026-03-09', 'tz' => 'UTC']))));

        // Without a date the day is today, and a day in the future has no activity yet.
        $this->assertSame('2026-03-10', $this->feed($token)->json('date'));
        $this->assertCount(3, $this->feed($token)->json('items'));
        $this->assertSame([], $this->feed($token, ['date' => '2026-03-11'])->json('items'));
    }

    public function test_the_titles_are_translated(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $this->customer('2026-03-10 08:00:00', ['name' => 'Pinecourt']);
        $token = $this->token('sub-v', 'v@example.com', 'viewer');

        $this->assertSame('Asiakas lisätty: Pinecourt', $this->feed($token, [], 'fi')->json('items.0.title'));
        $this->assertSame('Customer added: Pinecourt', $this->feed($token, [], 'en-GB,en;q=0.8')->json('items.0.title'));
        // Other languages get the application's default language.
        $this->assertSame('Asiakas lisätty: Pinecourt', $this->feed($token, [], 'de-DE')->json('items.0.title'));
    }

    public function test_the_feed_has_at_most_50_items_sorted_by_time_with_absolute_urls(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        foreach (range(1, 55) as $minute) {
            $this->customer(sprintf('2026-03-10 08:%02d:00', 59 - $minute), ['name' => str_repeat('Long name ', 18)]);
        }

        $items = $this->feed($this->token('sub-a', 'admin@example.com', 'admin'))->assertOk()->json('items');

        $this->assertCount(50, $items);
        $times = array_map(fn (array $i) => strtotime($i['time']), $items);
        $sorted = $times;
        sort($sorted);
        $this->assertSame($sorted, $times);
        $this->assertSame(50, count(array_unique(array_column($items, 'id'))));
        foreach ($items as $item) {
            $this->assertMatchesRegularExpression('/^[a-z0-9_.:-]{1,80}$/', $item['id']);
            $this->assertLessThanOrEqual(160, mb_strlen($item['title']));
            $path = (string) parse_url($item['url'], PHP_URL_PATH);
            $this->assertStringStartsWith(FakeOidcProvider::BASE_URL.'/customers/', $item['url']);
            $this->assertTrue(Route::getRoutes()->match(request()->create($path))->named('customers.show'), $item['url']);
        }
        $this->assertSame('2026-03-10T08:58:00+02:00', $items[49]['time'], 'The newest ones are kept.');
    }
}
