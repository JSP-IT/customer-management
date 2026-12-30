<?php

namespace App\Demo;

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
use Illuminate\Support\Facades\DB;

/**
 * The demo data of the Business Suite (POST and DELETE /api/suite/demo): the customers of a small Finnish company, with
 * dates relative to today, so that the dashboard, the suite summary and the "Today" feed all have something to show.
 * Every row it adds is marked with the `demo` column, so that it can be removed again without touching real data; demo
 * rows are never recognised by their content.
 *
 * The administrator who adds the data has written a natural share of it. The other people are demo users with fictitious
 * names and `.invalid` email addresses, without a password or a single sign-on subject: they cannot sign in, and single
 * sign-on never links a person to them.
 */
final class SuiteDemo
{
    /** The tables with demo rows. The rows of customer_tag have the mark too, but count as a part of the customer. */
    private const MODELS = [Customer::class, Contact::class, Activity::class, CustomerReference::class, CustomerDistinction::class, AuditEvent::class, Tag::class, Category::class, User::class, Setting::class];

    /** The organisation name the demo gives to empty settings, in both languages. */
    public const ORGANIZATION = ['fi' => 'Esimerkki Oy', 'en' => 'Example Ltd'];

    /** The number of demo rows stored. */
    public function count(): int
    {
        return array_sum(array_map(fn (string $model) => $model::query()->where('demo', true)->count(), self::MODELS));
    }

    /**
     * Adds a fresh set of demo data (an earlier set is removed first), in one transaction.
     *
     * @param  User  $caller  The administrator who adds the data.
     * @param  string  $zone  The IANA time zone that defines today.
     * @param  string  $locale  The language of the content, fi or en.
     */
    public function add(User $caller, string $zone, string $locale): void
    {
        DB::transaction(function () use ($caller, $zone, $locale) {
            $this->removeAll();
            (new SuiteDemoContent($caller, $zone, $locale))->create();
            $this->fillOrganization($locale);
        });
    }

    /**
     * Removes every demo row and nothing else. What a person has added to a demo customer goes with it, as when a customer
     * is deleted. A real customer that has a demo category loses it, and a demo tag that a real customer has stays as a
     * real one.
     */
    public function remove(): void
    {
        DB::transaction(fn () => $this->removeAll());
    }

    private function removeAll(): void
    {
        $users = User::query()->select('id')->where('demo', true);
        $customers = DB::table('customers')->where('demo', true)->select('id');

        foreach (['contacts', 'activities', 'customer_references', 'customer_tag', 'customer_distinctions'] as $table) {
            DB::table($table)->where('demo', true)->orWhereIn('customer_id', $customers)->delete();
        }
        DB::table('customer_distinctions')->whereIn('other_id', $customers)->delete();
        DB::table('audit_events')->where('demo', true)->delete();
        // The merged ones first: they refer to the remaining ones.
        DB::table('customers')->where('demo', true)->whereNotNull('merged_into_id')->delete();
        DB::table('customers')->where('demo', true)->delete();

        DB::table('tags')->where('demo', true)->whereIn('id', DB::table('customer_tag')->select('tag_id'))->update(['demo' => false]);
        DB::table('tags')->where('demo', true)->delete();
        DB::table('customers')->whereIn('category_id', DB::table('categories')->where('demo', true)->select('id'))->update(['category_id' => null]);
        DB::table('categories')->where('demo', true)->delete();
        foreach (['customers' => 'created_by', 'activities' => 'created_by', 'audit_events' => 'user_id'] as $table => $column) {
            DB::table($table)->whereIn($column, $users)->update([$column => null]);
        }
        DB::table('sessions')->whereIn('user_id', $users)->delete();
        User::query()->where('demo', true)->delete();

        // The organisation name goes back to empty, unless someone has changed it since.
        $settings = Setting::query()->where('demo', true)->first();
        if ($settings !== null) {
            $settings->forceFill([
                'organization_name' => in_array($settings->organization_name, self::ORGANIZATION, true) ? null : $settings->organization_name,
                'demo' => false,
            ])->save();
        }
    }

    /** An empty organisation name in the settings gets the demo company's name. */
    private function fillOrganization(string $locale): void
    {
        $settings = Setting::current();
        if (trim((string) $settings->organization_name) === '') {
            $settings->forceFill(['organization_name' => self::ORGANIZATION[$locale] ?? self::ORGANIZATION['en'], 'demo' => true])->save();
        }
    }
}
