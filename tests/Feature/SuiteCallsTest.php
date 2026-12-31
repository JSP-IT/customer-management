<?php

namespace Tests\Feature;

use App\Directory\Directory;
use App\Models\Customer;
use App\Models\CustomerImport;
use App\Models\CustomerReference;
use App\Models\User;
use App\Oidc\SessionTokens;
use App\Records\CustomerRecords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeOidcProvider;
use Tests\TestCase;

/**
 * What the app asks from other apps of the suite with the person's own token: customers to import (SUITE_DIRECTORY_URLS)
 * and the records of a customer (SUITE_CUSTOMER_RECORDS_URLS).
 */
class SuiteCallsTest extends TestCase
{
    use RefreshDatabase;

    private const QUOTES = 'https://quotes.example.test';

    private const CONTRACTS = 'http://contracts.example.test:8080';

    private FakeOidcProvider $provider;

    /** @var list<Request> */
    private array $requests = [];

    /** @var array<string, mixed> By the base address: a body for 200, a status, or null for no connection. */
    private array $answers = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->provider = FakeOidcProvider::install('customer-management');
        config(['oidc.directory_urls' => self::QUOTES.','.self::CONTRACTS, 'oidc.customer_records_urls' => self::QUOTES.','.self::CONTRACTS]);
        $this->provider->others = function (Request $request) {
            foreach ([self::QUOTES, self::CONTRACTS] as $app) {
                if (str_starts_with($request->url(), $app.'/api/suite/')) {
                    $this->requests[] = $request;
                    $answer = $this->answers[$app] ?? null;
                    $answer = $answer instanceof \Closure ? $answer($request) : $answer;

                    return $answer === null ? Http::failedConnection() : (is_int($answer) ? Http::response('', $answer) : Http::response($answer));
                }
            }

            return null;
        };
    }

    /** @param list<mixed> $items @return array<string, mixed> */
    private static function body(string $app, array $items, array $more = []): array
    {
        return ['contract' => 1, 'app' => $app, 'name' => 'Any', 'items' => $items] + $more;
    }

    private function signedIn(User $user, int $expiresIn = 300, ?string $refresh = 'refresh-1'): static
    {
        return $this->actingAs($user)->withSession([SessionTokens::SESSION_KEY => [
            'user' => $user->id, 'access' => 'access-1', 'refresh' => $refresh, 'expires' => now()->getTimestamp() + $expiresIn,
        ]]);
    }

    /** @return array<string, mixed> */
    private static function customer(int $id = 7): array
    {
        return [
            'id' => 'customer:'.$id, 'name' => 'Northwind Facilities Oy', 'businessId' => '1234567-1', 'contactPerson' => 'Aino Example', 'email' => 'aino@example.com',
            'phone' => '+358 40 765 4321', 'address' => "Example Street 1\r\n\r\n00100 Helsinki", 'url' => self::QUOTES.'/customers?edit='.$id,
        ];
    }

    public function test_customers_are_chosen_from_the_directories_of_other_apps(): void
    {
        $this->answers = [
            self::QUOTES => self::body('quotation-calculator', [self::customer(), ['id' => 'customer:9', 'name' => 'Pine <b>Valley</b>'] + self::customer(9), ['url' => 'javascript:alert(1)'] + self::customer(10), ['name' => ''] + self::customer(11), 'x']),
            self::CONTRACTS => self::body('contract-reminder', [
                ['id' => 'partner:3', 'name' => 'Cloud Ltd', 'url' => self::CONTRACTS.'/partners/3', 'kind' => 'organization', 'customerNumber' => '55', 'billingAddress' => 'PO Box 5', 'billingEmail' => 'bills@example.com', 'paymentTermDays' => 30],
            ]),
        ];
        $editor = $this->editor(['locale' => 'en']);

        $this->signedIn($editor)->get(route('imports.index'))->assertOk()->assertSee(route('imports.directory'));
        $this->get(route('imports.directory'))->assertOk();
        $this->assertSame([], $this->requests, 'Nothing is asked before a search.');

        $this->get(route('imports.directory', ['q' => ' example ']))->assertOk()
            ->assertSeeInOrder(['Quotation Calculator', 'Northwind Facilities Oy', '1234567-1 · Aino Example', 'Contract Reminder', 'Cloud Ltd'])
            ->assertSee('Pine &lt;b&gt;Valley', false)->assertDontSee('customer:10')->assertDontSee('customer:11');
        $this->assertCount(2, $this->requests);
        $this->assertSame(self::QUOTES.'/api/suite/directory?q=example&limit=50', $this->requests[0]->url());
        $this->assertSame([['Bearer access-1'], ['en']], [$this->requests[0]->header('Authorization'), $this->requests[0]->header('Accept-Language')]);

        $choice = ['q' => 'example', 'app' => 'quotation-calculator', 'chosen' => ['customer:7']];
        $this->post(route('imports.choose'), ['chosen' => []] + $choice)->assertSessionHasErrors('chosen');
        $this->post(route('imports.choose'), ['chosen' => ['customer:404']] + $choice)->assertSessionHas('error');
        $this->post(route('imports.choose'), $choice)->assertRedirect();
        $this->assertSame(0, Customer::query()->count(), 'A preview first.');
        $import = CustomerImport::query()->sole();
        $this->get(route('imports.show', $import))->assertOk()->assertSee('Northwind Facilities Oy');
        $this->post(route('imports.run', $import));

        $customer = Customer::query()->sole();
        $this->assertSame(['Northwind Facilities Oy', "Example Street 1\n00100 Helsinki", 'Aino Example'], [$customer->name, $customer->address, $customer->mainContact?->name]);
        $reference = CustomerReference::query()->sole();
        $this->assertSame(['quotation-calculator', 'customer:7', 'Northwind Facilities Oy', self::QUOTES.'/customers?edit=7'], [$reference->app, $reference->record_id, $reference->title, $reference->url]);

        $this->post(route('imports.choose'), ['q' => '', 'app' => 'contract-reminder', 'chosen' => ['partner:3']]);
        $this->post(route('imports.run', CustomerImport::query()->latest('id')->firstOrFail()));
        $cloud = Customer::query()->where('name', 'Cloud Ltd')->sole();
        $this->assertSame(['55', 'PO Box 5', 'bills@example.com', 30], [$cloud->customer_number, $cloud->billing_address, $cloud->billing_email, $cloud->payment_term_days]);
        foreach ($this->requests as $request) {
            $this->assertSame('GET', $request->method(), 'Nothing changes in the source.');
        }
    }

    public function test_the_search_needs_the_setting_and_the_editor_role(): void
    {
        $this->signedIn($this->viewer())->get(route('imports.directory', ['q' => 'x']))->assertForbidden();
        config(['oidc.directory_urls' => '']);
        $this->signedIn($this->editor())->get(route('imports.index'))->assertOk()->assertDontSee(route('imports.directory'));
        $this->get(route('imports.directory', ['q' => 'x']))->assertNotFound();
        $this->assertSame([], $this->requests);
    }

    public function test_the_records_of_a_customer_are_asked_from_every_app_at_the_same_time_and_not_stored(): void
    {
        $viewer = $this->viewer(['locale' => 'en']);
        $customer = Customer::factory()->create(['business_id' => '1234567-1']);
        $merged = Customer::factory()->mergedInto($customer)->create();
        $quote = ['id' => 'quote:1', 'kind' => 'quotation', 'title' => 'Club room', 'status' => 'sent', 'statusText' => 'Sent', 'date' => '2026-03-01', 'url' => self::QUOTES.'/quotes/1'];
        $this->answers = [
            self::QUOTES => fn (Request $r) => self::body('quotation-calculator', $r['customer'] === 'customer:'.$customer->id ? [
                $quote, ['id' => 'quote:2', 'title' => 'Newer', 'date' => '2026-03-05'] + $quote, ['kind' => 'secret', 'title' => 'Unknown kind'] + $quote,
                ['id' => 'quote:3', 'title' => 'Bad link', 'url' => 'javascript:alert(1)'] + $quote, ['id' => 'quote:4', 'title' => 'Bad date', 'date' => '2026-02-30'] + $quote,
            ] : [$quote, ['id' => 'quote:5', 'title' => 'Of the merged one'] + $quote], ['total' => 30]),
            self::CONTRACTS => self::body('contract-reminder', [], ['total' => 0]),
        ];
        $before = DB::table('customers')->count();

        // The page itself asks nothing: its script, or the link without it, gets the list.
        $page = $this->signedIn($viewer)->get(route('customers.show', $customer))->assertOk()->assertSee('data-records="'.e(route('customers.records', [$customer, 'part' => 1])).'"', false)->assertSee(route('customers.records', $customer));
        $page->assertDontSee('Club room');
        $this->assertSame([], $this->requests);

        $list = $this->get(route('customers.records', [$customer, 'part' => 1]))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $list->assertDontSee('<html', false)->assertSeeInOrder(['Quotation Calculator', 'Newer', '5 Mar 2026', 'Club room', 'Sent', 'There are more', 'Contract Reminder', 'Nothing about this customer.'])
            ->assertSee('Of the merged one')->assertSee('Bad date')->assertDontSee('30 Feb')->assertDontSee('Unknown kind')->assertDontSee('Bad link');
        $this->assertSame(1, substr_count((string) $list->getContent(), 'Club room'), 'A record that came for both ids is there once.');
        $this->assertSame([
            self::QUOTES.CustomerRecords::PATH.'?customer=customer%3A'.$customer->id.'&limit=20&businessId=1234567-1',
            self::QUOTES.CustomerRecords::PATH.'?customer=customer%3A'.$merged->id.'&limit=20',
            self::CONTRACTS.CustomerRecords::PATH.'?customer=customer%3A'.$customer->id.'&limit=20&businessId=1234567-1',
            self::CONTRACTS.CustomerRecords::PATH.'?customer=customer%3A'.$merged->id.'&limit=20',
        ], array_map(fn (Request $r) => $r->url(), $this->requests));

        $this->get(route('customers.records', $customer))->assertOk()->assertSee('<html', false)->assertSee('Newer');
        $this->assertSame($before, DB::table('customers')->count());
        foreach (['customers', 'customer_references', 'activities', 'audit_events', 'cache'] as $table) {
            $this->assertStringNotContainsString('Club room', (string) json_encode(DB::table($table)->get()), $table);
        }
    }

    public function test_the_failure_of_one_app_is_told_and_does_not_hide_the_others(): void
    {
        $viewer = $this->viewer(['locale' => 'en']);
        $customer = Customer::factory()->create();
        $record = ['id' => 'contract:1', 'kind' => 'contract', 'title' => 'Maintenance', 'status' => 'active', 'statusText' => 'In force', 'date' => '2026-03-01', 'url' => self::CONTRACTS.'/contracts/1'];
        $this->answers = [self::QUOTES => self::body('quotation-calculator', []), self::CONTRACTS => self::body('contract-reminder', [$record], ['total' => 1])];
        $show = fn () => $this->signedIn($viewer)->get(route('customers.records', $customer))->assertOk()->assertSee('Maintenance');
        $show();

        foreach ([401 => 'Sign in again', 403 => 'You have no access to it.', 404 => 'Its version does not give this information yet.', 405 => 'Its version does not give', 500 => 'It is not reachable right now.', 302 => 'It is not reachable right now.'] as $status => $text) {
            $this->answers[self::QUOTES] = $status;
            // The app is named, although it did not tell its name now.
            $show()->assertSeeInOrder(['Quotation Calculator', $text, 'Contract Reminder', 'Maintenance']);
        }
        foreach ([null, ['contract' => 2] + self::body('quotation-calculator', []), self::body('Quotation Calculator', []), ['items' => ['a' => 1]] + self::body('quotation-calculator', []), ['x']] as $answer) {
            $this->answers[self::QUOTES] = $answer;
            $show()->assertSee('It is not reachable right now.');
        }

        // An app that has never answered is named after its address, also to a person who has no access to it.
        Cache::flush();
        $this->answers = [self::QUOTES => 403, self::CONTRACTS => null];
        $list = $this->signedIn($viewer)->get(route('customers.records', $customer))->assertOk();
        $list->assertSeeInOrder(['Quotation Calculator', 'You have no access to it.', 'Contract Reminder', 'It is not reachable right now.'])->assertDontSee('Another app');
        $this->signedIn($this->editor(['locale' => 'fi']))->get(route('imports.directory', ['q' => 'x']))->assertOk()
            ->assertSeeInOrder(['Tarjouslaskuri', 'Sopimusmuistuttaja'])->assertDontSee('Toinen sovellus');

        // The setting off, or a customer that has been merged.
        $merged = Customer::factory()->mergedInto($customer)->create();
        $this->signedIn($viewer)->get(route('customers.records', $merged))->assertNotFound();
        config(['oidc.customer_records_urls' => '']);
        $this->get(route('customers.records', $customer))->assertNotFound();
        $this->get(route('customers.show', $customer))->assertOk()->assertDontSee('data-records', false);
    }

    public function test_only_the_persons_own_token_is_used_and_it_is_refreshed_when_it_expires(): void
    {
        $editor = $this->editor(['locale' => 'en']);
        $this->answers = [self::QUOTES => self::body('quotation-calculator', [self::customer()]), self::CONTRACTS => self::body('contract-reminder', [])];
        $search = fn () => $this->get(route('imports.directory', ['q' => 'north']))->assertOk();

        $this->signedIn($editor, expiresIn: 10);
        $search()->assertSee('Northwind');
        $this->assertSame([1, ['Bearer access-2']], [$this->provider->refreshes, $this->requests[0]->header('Authorization')]);

        // A password sign-in, another person's tokens, and a refused refresh: nothing is asked.
        $asked = count($this->requests);
        $this->actingAs($editor)->withSession([SessionTokens::SESSION_KEY => null]);
        $search()->assertSee('Sign in again')->assertSee('/auth/oidc/login?next=%2Fimports%2Fdirectory%3Fq%3Dnorth', false);
        $this->actingAs($this->editor(['locale' => 'en']))->withSession([SessionTokens::SESSION_KEY => ['user' => $editor->id, 'access' => 'access-1', 'refresh' => null, 'expires' => now()->getTimestamp() + 300]]);
        $search()->assertSee('Sign in again');
        $this->provider->refuseRefresh = true;
        $this->signedIn($editor, expiresIn: 10, refresh: 'refresh-old');
        $search()->assertSee('Sign in again');
        $this->assertCount($asked, $this->requests);
        $this->assertSame(50, Directory::LIMIT);
    }
}
