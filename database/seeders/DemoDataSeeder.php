<?php

namespace Database\Seeders;

use App\Demo\SuiteDemo;
use App\Demo\SuiteDemoContent;
use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Fictional sample data for trying the application: three users who can sign in, and the customers of the suite demo
 * (App\Demo\SuiteDemoContent). Written in Finnish or English depending on APP_LOCALE. Unlike the suite demo the rows are
 * not marked, so they behave like the organisation's own. Does nothing if there are customers already.
 */
class DemoDataSeeder extends Seeder
{
    public const PASSWORD = 'demo-password';

    private const TABLES = ['customers', 'contacts', 'activities', 'customer_references', 'customer_tag', 'audit_events', 'tags', 'categories', 'users'];

    public function run(): void
    {
        if (Customer::query()->exists()) {
            $this->command?->warn('Customers already exist: the demo data was not added.');

            return;
        }
        $locale = config('app.locale') === 'fi' ? 'fi' : 'en';
        $t = fn (string $fi, string $en): string => $locale === 'fi' ? $fi : $en;

        DB::transaction(function () use ($locale, $t) {
            Setting::current()->update(['organization_name' => SuiteDemo::ORGANIZATION[$locale]]);
            $password = Hash::make(self::PASSWORD);
            $admin = $this->user('admin@example.com', $t('Aino Ylläpitäjä', 'Alex Admin'), UserRole::Admin, $password, $locale);
            $this->user('editor@example.com', $t('Eero Muokkaaja', 'Emma Editor'), UserRole::Editor, $password, $locale);
            $this->user('viewer@example.com', $t('Liisa Lukija', 'Victor Viewer'), UserRole::Viewer, $password, $locale);

            (new SuiteDemoContent($admin, (string) config('app.timezone'), $locale))->create();
            foreach (self::TABLES as $table) {
                DB::table($table)->where('demo', true)->update(['demo' => false]);
            }
        });

        $this->command?->info('Demo data added. Sign in as admin@example.com, editor@example.com or viewer@example.com with the password "'.self::PASSWORD.'".');
    }

    private function user(string $email, string $name, UserRole $role, string $password, string $locale): User
    {
        return User::query()->firstOrCreate(['email' => $email], ['name' => $name, 'role' => $role, 'password' => $password, 'locale' => $locale, 'is_active' => true]);
    }
}
