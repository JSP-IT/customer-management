<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerImport;
use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Every page renders for every role in both languages, with the demo data and without untranslated keys. */
class PagesTest extends TestCase
{
    use RefreshDatabase;

    private const KEY_PATTERN = '/\b(?:app|auth|account|admin|customers|dashboard|duplicates|enums|errors|imports|references|sso|validation)\.[a-z_]+(?:\.[a-z_]+)*\b/';

    public static function localesAndRoles(): array
    {
        $cases = [];
        foreach (['fi', 'en'] as $locale) {
            foreach (['admin', 'editor', 'viewer'] as $role) {
                $cases["{$locale} {$role}"] = [$locale, $role];
            }
        }

        return $cases;
    }

    #[DataProvider('localesAndRoles')]
    public function test_pages_render_without_missing_translations(string $locale, string $role): void
    {
        $this->travelTo(now()->setDate(2026, 3, 10)->setTime(9, 0));
        config(['app.locale' => $locale]);
        $this->seed(DemoDataSeeder::class);
        $user = User::query()->where('email', "{$role}@example.com")->firstOrFail();

        $customers = Customer::query()->current()->pluck('id');
        $customer = Customer::query()->where('customer_number', '1001')->sole();
        $pages = [
            route('dashboard'),
            route('customers.index'),
            route('customers.index', ['state' => 'all', 'q' => 'ä', 'kind' => 'organization', 'category' => $customer->category_id]),
            route('customers.index', ['q' => 'nothing like this']),
            route('project-references'),
            route('account'),
            ...$customers->map(fn ($id) => route('customers.show', $id)),
        ];
        if ($user->canEdit()) {
            array_push(
                $pages,
                route('customers.create'),
                route('customers.edit', $customer),
                route('customers.contacts.create', $customer),
                route('customers.contacts.edit', [$customer, $customer->contacts()->firstOrFail()]),
                route('duplicates'),
                route('duplicates.compare', Customer::query()->where('business_id', '0000003-5')->pluck('id')->all()),
                route('imports.index'),
                ...$this->imports($user),
            );
        }
        if ($user->isAdmin()) {
            $pages[] = route('customers.activities.edit', [$customer, $customer->activities()->firstOrFail()]);
            $pages[] = route('customers.confirm-delete', $customer);
            $pages[] = route('categories.index');
            $pages[] = route('users.index');
            $pages[] = route('users.create');
            $pages[] = route('users.edit', $user);
            $pages[] = route('settings');
            $pages[] = route('audit');
            $pages[] = route('audit', ['customer' => $customer->id]);
        }

        $this->actingAs($user)->withSession(['locale' => $locale]);
        foreach ($pages as $url) {
            $response = $this->get($url);
            $response->assertOk();
            $this->assertNoTranslationKeys($response->getContent(), $url);
        }
    }

    /** An import in each state, with every kind of issue. @return list<string> */
    private function imports(User $user): array
    {
        $csv = "Nimi;Y-tunnus;Sähköposti;Luokka\nUusi Oy;1234567-8;ei osoite;Tuntematon\nKahvila Pikkukuppi;0000003-5;;\n;1234567-1;;\nUusi;;;\n";
        $pages = [];
        foreach ([CustomerImport::COLUMNS, CustomerImport::PREVIEW, CustomerImport::DONE] as $status) {
            $this->actingAs($user)->post(route('imports.csv'), ['csv' => UploadedFile::fake()->createWithContent('asiakkaat.csv', $csv)])->assertSessionHasNoErrors();
            $import = CustomerImport::query()->latest('id')->firstOrFail();
            if ($status !== CustomerImport::COLUMNS) {
                $this->put(route('imports.columns', $import), ['columns' => ['name', 'business_id', 'email', 'category']])->assertSessionHasNoErrors();
            }
            if ($status === CustomerImport::PREVIEW) {
                $pages[] = route('imports.confirm', $import);
                $pages[] = route('imports.show', [$import, 'show' => 'problems']);
            }
            if ($status === CustomerImport::DONE) {
                $this->post(route('imports.run', $import))->assertSessionHasNoErrors();
            }
            $this->assertSame($status, $import->refresh()->status);
            $pages[] = route('imports.show', $import);
        }

        return $pages;
    }

    public function test_guest_pages_render_in_both_languages(): void
    {
        foreach (['fi', 'en'] as $locale) {
            $this->withSession(['locale' => $locale]);
            $setup = $this->get(route('setup'))->assertOk();
            $this->assertNoTranslationKeys($setup->getContent(), 'setup');

            User::factory()->create();
            $login = $this->get(route('login'))->assertOk();
            $this->assertNoTranslationKeys($login->getContent(), 'login');
            User::query()->delete();
        }
    }

    public function test_error_pages_are_translated(): void
    {
        $user = $this->viewer(['locale' => 'fi']);
        $response = $this->actingAs($user)->get(route('customers.show', 999999));
        $response->assertNotFound()->assertSee(__('errors.404.title', [], 'fi'));
        $this->assertNoTranslationKeys($response->getContent(), '404');

        $this->get(route('users.index'))->assertForbidden()->assertSee(__('errors.403.title', [], 'fi'));
    }

    private function assertNoTranslationKeys(string $html, string $url): void
    {
        $text = strip_tags(preg_replace('#<(script|style)\b.*?</\1>#s', '', $html) ?? '');
        $this->assertSame(0, preg_match(self::KEY_PATTERN, $text, $match), 'Untranslated key "'.($match[0] ?? '')."\" on {$url}");
    }
}
