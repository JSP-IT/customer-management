<?php

namespace Tests\Feature;

use App\Customers\BusinessId;
use App\Customers\Duplicates;
use App\Models\Activity;
use App\Models\AuditEvent;
use App\Models\Category;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\CustomerReference;
use App\Models\Setting;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeOidcProvider;
use Tests\TestCase;

/** GET, POST and DELETE /api/suite/demo: the demo data of the Business Suite (integration contract 1). */
class SuiteDemoTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENT_ID = 'customer-management';

    /** The models that get demo rows. */
    private const MODELS = [User::class, Category::class, Tag::class, Customer::class, Contact::class, Activity::class, CustomerReference::class, AuditEvent::class, Setting::class];

    private FakeOidcProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        // 9.00 in the application's time zone, Europe/Helsinki.
        $this->travelTo(now()->setDate(2026, 3, 10)->setTime(9, 0));
    }

    /** @param array<string, string> $query */
    private function demo(string $method, ?string $token, array $query = [], string $language = 'fi'): TestResponse
    {
        $headers = ['Accept' => 'application/json', 'Accept-Language' => $language];
        if ($token !== null) {
            $headers['Authorization'] = 'Bearer '.$token;
        }

        return $this->json($method, '/api/suite/demo'.($query === [] ? '' : '?'.http_build_query($query)), [], $headers);
    }

    private function token(string $subject, string $email, string $role): string
    {
        return $this->provider->sign($this->provider->person($subject, $email, $role));
    }

    private function adminToken(): string
    {
        return $this->token('sub-a', 'admin@example.com', 'admin');
    }

    private function caller(): User
    {
        return User::query()->where('oidc_subject', 'sub-a')->sole();
    }

    /** The number of demo rows in each table. @return array<string, int> */
    private function demoRows(): array
    {
        return collect(self::MODELS)->mapWithKeys(fn (string $model) => [class_basename($model) => $model::query()->where('demo', true)->count()])->all();
    }

    public function test_the_endpoint_is_not_there_without_single_sign_on(): void
    {
        Http::preventStrayRequests();

        foreach (['GET', 'POST', 'DELETE'] as $method) {
            $this->demo($method, 'anything')->assertNotFound();
        }
    }

    public function test_viewers_and_editors_may_only_look_and_a_missing_token_gets_401(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);

        foreach (['GET', 'POST', 'DELETE'] as $method) {
            $this->demo($method, null)->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer');
            $this->demo($method, 'not.a.token')->assertUnauthorized();
            $this->demo($method, $this->token('sub-x', 'x@example.com', 'supervisor'))->assertForbidden();
        }
        foreach (['viewer', 'editor'] as $role) {
            $token = $this->token('sub-'.$role, $role.'@example.com', $role);
            $this->demo('GET', $token)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
                ->assertExactJson(['contract' => 1, 'app' => self::CLIENT_ID, 'demo' => ['present' => false, 'items' => 0]]);
            $this->demo('POST', $token)->assertForbidden()->assertHeader('Cache-Control', 'no-store, private');
            $this->demo('DELETE', $token)->assertForbidden();
        }
        $this->assertSame(0, Customer::query()->count());

        // A viewer sees the demo data an administrator added, but cannot remove it.
        $this->demo('POST', $this->adminToken())->assertOk();
        $viewer = $this->token('sub-viewer', 'viewer@example.com', 'viewer');
        $this->demo('GET', $viewer)->assertOk()->assertJsonPath('demo.present', true);
        $this->demo('DELETE', $viewer)->assertForbidden();
        $this->assertSame(12, Customer::query()->count());
    }

    public function test_post_adds_marked_demo_data_and_a_second_post_leaves_one_set(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);

        $started = microtime(true);
        $response = $this->demo('POST', $this->adminToken())->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertLessThan(2.0, microtime(true) - $started, 'Adding the demo data is fast.');

        $rows = $this->demoRows();
        $this->assertSame(['User' => 2, 'Category' => 4, 'Tag' => 3, 'Customer' => 12, 'Contact' => 9, 'Activity' => 8, 'CustomerReference' => 2, 'AuditEvent' => 15, 'Setting' => 1], $rows);
        $response->assertExactJson(['contract' => 1, 'app' => self::CLIENT_ID, 'demo' => ['present' => true, 'items' => array_sum($rows), 'records' => $this->records()]]);
        foreach ([Customer::class, Contact::class, Activity::class, Tag::class, Category::class, AuditEvent::class] as $model) {
            $this->assertSame(0, $model::query()->where('demo', false)->count(), 'Every row the demo adds is marked: '.$model);
        }

        // Every Finnish business ID has a right check digit, and one pair is there for trying out the merge.
        foreach (Customer::query()->whereNotNull('business_id')->where('business_id', 'not like', 'DE%')->pluck('business_id') as $id) {
            $this->assertFalse(BusinessId::looksWrong($id), $id);
        }
        $this->assertSame(1, app(Duplicates::class)->count());
        $this->assertSame(1, Customer::query()->whereNotNull('merged_into_id')->count());

        // The caller is linked like at sign-in, is not a demo user and has added a customer.
        $caller = $this->caller();
        $this->assertFalse($caller->demo);
        $this->assertSame(['admin@example.com'], User::query()->where('demo', false)->pluck('email')->all());
        $this->assertSame(1, Customer::query()->where('created_by', $caller->id)->count());

        // The other people are fictitious demo users who cannot sign in.
        $people = User::query()->where('demo', true)->orderBy('name')->get();
        $this->assertSame(['Juha Nieminen', 'Maija Virtanen'], $people->pluck('name')->all());
        foreach ($people as $person) {
            $this->assertStringEndsWith('@demo.invalid', $person->email);
            $this->assertNull($person->getRawOriginal('password'));
            $this->assertNull($person->oidc_subject);
        }

        // A second POST replaces the set.
        $this->demo('POST', $this->adminToken())->assertOk()->assertJsonPath('demo.items', array_sum($rows));
        $this->assertSame($rows, $this->demoRows());
        $this->assertSame(12, Customer::query()->count());
        $this->assertSame(1, User::query()->whereRaw('lower(email) = ?', ['maija.virtanen@demo.invalid'])->count());

        $this->demo('GET', $this->adminToken())->assertOk()->assertJsonPath('demo', ['present' => true, 'items' => array_sum($rows), 'records' => $this->records()]);
    }

    public function test_the_demo_does_not_change_real_data(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $category = Category::query()->create(['name' => 'Taloyhtiöt', 'color' => 'rose']);
        $tag = Tag::query()->create(['name' => 'avainasiakas']);
        // The same number and business ID as in the demo.
        $real = Customer::factory()->create(['name' => 'Asunto Oy Koivurinne', 'business_id' => '0000001-9', 'customer_number' => '1001', 'category_id' => $category->id, 'created_at' => '2026-01-05 10:00:00', 'updated_at' => '2026-01-05 10:00:00']);
        Setting::current()->update(['organization_name' => 'Oikea Yritys Oy']);
        $state = fn () => [$real->fresh()?->toArray(), $category->fresh()?->toArray(), $tag->fresh()?->toArray(), Setting::current()->organization_name];
        $before = $state();

        $this->demo('POST', $this->adminToken())->assertOk();

        // The real category and tag of the same name are used, not changed or marked.
        $this->assertSame($before, $state());
        $this->assertSame([3, 2], [Category::query()->where('demo', true)->count(), Tag::query()->where('demo', true)->count()]);
        $this->assertTrue(Customer::query()->where('demo', true)->where('category_id', $category->id)->exists());
        $this->assertFalse(Setting::current()->demo);
        $this->assertSame(1, app(Duplicates::class)->count(), 'An example is never a duplicate of a real customer.');

        $this->demo('DELETE', $this->adminToken())->assertOk()->assertJsonPath('demo', ['present' => false, 'items' => 0]);
        $this->assertSame($before, $state());
    }

    public function test_delete_removes_only_the_demo_rows_and_keeps_real_records_that_refer_to_them(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $this->demo('POST', $this->adminToken())->assertOk();
        $caller = $this->caller();
        $this->assertSame('Esimerkki Oy', Setting::current()->organization_name);

        // Real records added while the demo data was there, referring to demo records.
        $maija = User::query()->where('demo', true)->where('name', 'Maija Virtanen')->sole();
        $category = Category::query()->where('demo', true)->firstOrFail();
        $tag = Tag::query()->where('demo', true)->firstOrFail();
        $real = Customer::factory()->contact('Real Contact')->create(['name' => 'Real customer', 'category_id' => $category->id, 'created_by' => $maija->id]);
        $real->tags()->attach($tag);
        $this->actingAs($caller);
        $demoCustomer = Customer::query()->current()->where('demo', true)->firstOrFail();
        $this->post(route('customers.activities.store', $demoCustomer), ['activity_kind' => 'note', 'happened_on' => '2026-03-10', 'body' => 'Written on an example'])->assertSessionHasNoErrors();

        $this->demo('DELETE', $this->adminToken())->assertOk()
            ->assertExactJson(['contract' => 1, 'app' => self::CLIENT_ID, 'demo' => ['present' => false, 'items' => 0]]);

        $this->assertSame(array_fill_keys(array_map('class_basename', self::MODELS), 0), $this->demoRows());
        $this->assertSame([$real->id], Customer::query()->pluck('id')->all());
        $real->refresh();
        $this->assertSame([null, null, [$tag->name]], [$real->category_id, $real->created_by, $real->tags->pluck('name')->all()]);
        $this->assertSame([$caller->id], User::query()->pluck('id')->all());
        $this->assertSame([0, 0, 1], [Category::query()->count(), Activity::query()->count(), Contact::query()->count()]);
        $this->assertNull(Setting::current()->organization_name);
        $this->assertFalse(Setting::current()->demo);

        // The application works as before.
        foreach (['dashboard', 'customers.index', 'duplicates', 'imports.index', 'project-references', 'audit'] as $name) {
            $this->get(route($name))->assertOk();
        }
        $this->get(route('customers.show', $real))->assertOk()->assertSee('Real customer');

        // DELETE without demo data changes nothing.
        $this->demo('DELETE', $this->adminToken())->assertOk()->assertJsonPath('demo.items', 0);
    }

    public function test_after_post_the_summary_and_todays_feed_have_something_for_the_caller(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $token = $this->adminToken();
        $this->demo('POST', $token, ['tz' => 'Europe/Helsinki'], 'en')->assertOk();
        $headers = ['Authorization' => 'Bearer '.$token, 'Accept-Language' => 'en'];

        $summary = collect($this->get('/api/suite/summary', $headers)->assertOk()->json('items'))->pluck('value', 'id')->all();
        $this->assertSame(['customers' => 10, 'new_customers' => 2, 'duplicates' => 1], $summary);

        $feed = collect($this->get('/api/suite/feed', $headers)->assertOk()->assertJsonPath('date', '2026-03-10')->json('items'));
        $this->assertContains('Customer added: Aurinkoinen Day Care', $feed->pluck('title')->all());
        $this->assertCount(3, $feed);
        $this->assertCount(2, $feed->where('mine', true));

        // The other apps find the example customer that their examples are about too.
        $this->assertSame(['Koivurinne Housing Company'], array_column($this->get('/api/suite/directory?q=koivurinne', $headers)->assertOk()->json('items'), 'name'));
        $this->actingAs($this->caller())->get(route('customers.index'))->assertOk()->assertSee('Koivurinne Housing Company');
    }

    public function test_the_demo_users_cannot_sign_in_or_be_linked_by_single_sign_on(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $this->demo('POST', $this->adminToken())->assertOk();
        $maija = User::query()->where('demo', true)->where('name', 'Maija Virtanen')->sole();

        // No password: no password is valid, and one that an administrator sets is refused too.
        $this->post(route('login'), ['email' => $maija->email, 'password' => 'anything at all'])->assertSessionHasErrors('email');
        $maija->forceFill(['password' => 'a password set later'])->save();
        $this->post(route('login'), ['email' => $maija->email, 'password' => 'a password set later'])->assertSessionHasErrors('email');
        $this->assertGuest();

        // A token with the demo user's address, even a verified one, is not linked to the demo user.
        $this->get('/api/suite/summary', ['Authorization' => 'Bearer '.$this->token('sub-m', $maija->email, 'editor')])->assertForbidden();
        $this->assertNull($maija->fresh()?->oidc_subject);
        $this->assertSame(0, User::query()->where('oidc_subject', 'sub-m')->count());
    }

    public function test_the_content_is_in_the_requested_language_and_the_dates_are_relative_to_today(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $token = $this->adminToken();

        $this->demo('POST', $token, ['tz' => 'Mars/Olympus'])->assertStatus(400)->assertJsonPath('error', 'validation');
        $this->assertSame(0, Customer::query()->count());

        // At 9.00 in Helsinki it is still 9 March in Honolulu.
        $this->demo('POST', $token, ['tz' => 'Pacific/Honolulu'], 'en-GB,en;q=0.8')->assertOk();
        $this->assertTrue(Customer::query()->where('name', 'Koivurinne Housing Company')->exists());
        $this->assertTrue(Category::query()->where('name', 'Businesses')->exists());
        $this->assertSame(['Example Ltd', 'en'], [Setting::current()->organization_name, User::query()->where('demo', true)->value('locale')]);
        $this->assertSame('2026-03-09', Activity::query()->orderByDesc('happened_on')->firstOrFail()->happened_on->toDateString());

        // Other languages get the application's default language, Finnish.
        foreach (['fi', 'de-DE'] as $language) {
            $this->demo('POST', $token, [], $language)->assertOk();
            $this->assertTrue(Customer::query()->where('name', 'Asunto Oy Koivurinne')->exists());
            $this->assertFalse(Customer::query()->where('name', 'Koivurinne Housing Company')->exists());
            $this->assertSame('Esimerkki Oy', Setting::current()->organization_name);
        }
    }

    /** @return array<string, string> The page of the example customer that other apps refer to. */
    private function records(): array
    {
        return ['customer-koivurinne' => FakeOidcProvider::BASE_URL.'/customers/'.Customer::query()->where('demo', true)->whereIn('name', ['Asunto Oy Koivurinne', 'Koivurinne Housing Company'])->sole()->id];
    }

    private function putLinks(?string $token, string $body): TestResponse
    {
        $headers = ['Accept' => 'application/json', 'Content-Type' => 'application/json'] + ($token === null ? [] : ['Authorization' => 'Bearer '.$token]);

        return $this->call('PUT', '/api/suite/demo/links', [], [], [], $this->transformHeadersToServerVars($headers), $body);
    }

    public function test_the_answers_have_the_page_of_the_customer_that_other_apps_refer_to(): void
    {
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        foreach (['fi', 'en'] as $language) {
            $this->demo('POST', $this->adminToken(), [], $language)->assertOk()->assertJsonPath('demo.records', $this->records());
            $this->demo('GET', $this->token('sub-v', 'v@example.com', 'viewer'))->assertOk()->assertJsonPath('demo.records', $this->records());
        }

        // A record that is gone is left out.
        Customer::query()->where('demo', true)->where('customer_number', '1001')->delete();
        $this->demo('GET', $this->adminToken())->assertOk()->assertJsonPath('demo.present', true)->assertJsonMissingPath('demo.records');
    }

    public function test_links_need_the_admin_role_and_the_right_shape(): void
    {
        $this->putLinks('anything', '{"links": {}}')->assertNotFound();
        $this->provider = FakeOidcProvider::install(self::CLIENT_ID);
        $token = $this->adminToken();
        $before = $this->demo('POST', $token)->assertOk()->json();

        $this->putLinks(null, '{"links": {}}')->assertUnauthorized();
        foreach (['viewer', 'editor'] as $role) {
            $this->putLinks($this->token('sub-'.$role, $role.'@example.com', $role), '{"links": {}}')->assertForbidden();
        }
        foreach (['', '[]', '{}', '{"links": []}', '{"links": ["https://a.example"]}', '{"links": "https://a.example"}', '{"links": {"quotation-clubroom": null}}', '{"links": {"quotation-clubroom": 5}}',
            '{"links": {"quotation-clubroom": "/quotes/1"}}', '{"links": {"quotation-clubroom": "javascript:alert(1)"}}', '{"links": {"quotation-clubroom": "ftp://a.example/x"}}', '{"links": {"unknown": "nothing"}}',
            (string) json_encode(['links' => ['quotation-clubroom' => 'https://a.example/'.str_repeat('x', 1983)]]),
            (string) json_encode(['links' => array_combine(array_map(fn (int $i) => 'key-'.$i, range(1, 101)), array_fill(0, 101, 'https://a.example/'))]),
        ] as $body) {
            $this->putLinks($token, $body)->assertStatus(400)->assertJsonPath('error', 'validation');
        }

        // The examples here refer to no other app's example yet, so right links change nothing.
        foreach (['{"links": {}}', '{"links": {"quotation-clubroom": "https://quotes.example.test/quotes/5"}}'] as $body) {
            $this->putLinks($token, $body)->assertOk()->assertExactJson($before);
        }
    }
}
