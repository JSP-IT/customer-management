<?php

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Enums\CustomerKind;
use App\Models\Activity;
use App\Models\AuditEvent;
use App\Models\Category;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\CustomerReference;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

/** Customers with their contacts, notes and references: what each role may do, and what stays in the audit log. */
class CustomerTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private static function details(): array
    {
        return [
            'kind' => 'organization', 'name' => 'Example Oy', 'business_id' => '1234567-1', 'customer_number' => 'A-100', 'email' => 'info@example.com',
            'phone' => '+358 40 000 0000', 'website' => 'https://www.example.com', 'address' => "Street 1\r\n00100 Helsinki", 'billing_address' => "PO Box 1\r\n00101 Helsinki",
            'billing_email' => 'invoices@example.com', 'payment_term_days' => '14', 'category_id' => '', 'notes' => "One\r\nTwo", 'tags' => 'key customer, winter',
        ];
    }

    /** @return list<string> The events of the audit log in order. */
    private static function events(): array
    {
        return AuditEvent::query()->orderBy('id')->get()->map(fn (AuditEvent $e) => $e->event->value)->all();
    }

    public function test_an_editor_adds_and_changes_a_customer_with_all_details(): void
    {
        $editor = $this->editor(['locale' => 'en']);
        $category = Category::factory()->create(['name' => 'Businesses']);

        $this->actingAs($editor)->post(route('customers.store'), ['category_id' => $category->id] + self::details())->assertSessionHasNoErrors()->assertSessionMissing('warning');

        $customer = Customer::query()->sole();
        $this->assertSame(
            ['Example Oy', '1234567-1', 'A-100', "Street 1\n00100 Helsinki", "PO Box 1\n00101 Helsinki", 14, $category->id, "One\nTwo", $editor->id],
            [$customer->name, $customer->business_id, $customer->customer_number, $customer->address, $customer->billing_address, $customer->payment_term_days, $customer->category_id, $customer->notes, $customer->created_by],
        );
        $this->assertSame(['key customer', 'winter'], $customer->tags->pluck('name')->all());
        $this->get(route('customers.show', $customer))->assertOk()->assertSeeInOrder(['Example Oy', '1234567-1', 'A-100', 'invoices@example.com', '14 days'])->assertSee('winter');

        $this->put(route('customers.update', $customer), ['name' => 'Example Ltd', 'tags' => 'winter', 'email' => ''] + self::details())->assertRedirect(route('customers.show', $customer));
        $customer->refresh();
        $this->assertSame(['Example Ltd', null], [$customer->name, $customer->email]);
        $this->assertSame(['winter'], $customer->tags()->pluck('name')->all());
        $this->assertSame(['winter'], Tag::query()->pluck('name')->all(), 'A tag that nobody has is removed.');

        // The audit log has the names of the changed fields and none of the details.
        $this->assertSame(['created', 'updated'], self::events());
        $changed = AuditEvent::query()->where('event', AuditAction::Updated)->sole();
        $this->assertEqualsCanonicalizing(['name', 'email', 'category_id', 'tags'], explode(',', (string) $changed->fields));
        $this->assertSame([$editor->id, $customer->id], [$changed->user_id, $changed->customer_id]);
        $this->assertStringNotContainsString('Example', (string) json_encode(DB::table('audit_events')->get()));
        $this->get(route('customers.show', $customer))->assertSee('Details changed')->assertSee('Name');
    }

    public function test_a_person_can_be_a_customer_and_only_the_name_is_needed(): void
    {
        $this->actingAs($this->editor())->post(route('customers.store'), ['kind' => 'person', 'name' => 'Pat Example'])->assertSessionHasNoErrors();

        $customer = Customer::query()->sole();
        $this->assertSame([CustomerKind::Person, null, null, null], [$customer->kind, $customer->business_id, $customer->billing_address, $customer->payment_term_days]);
    }

    public function test_the_details_are_validated(): void
    {
        Customer::factory()->create(['customer_number' => 'A-100']);
        $merged = Customer::factory()->mergedInto(Customer::factory()->create())->create(['customer_number' => 'B-1']);
        $this->actingAs($this->editor());

        $invalid = [
            'name' => '', 'kind' => 'company', 'business_id' => str_repeat('1', 51), 'customer_number' => ' a-100 ', 'email' => 'not an address', 'website' => 'javascript:alert(1)',
            'billing_email' => 'x', 'payment_term_days' => '366', 'category_id' => '999', 'notes' => str_repeat('a', 5001), 'tags' => str_repeat('a', 51),
        ];
        foreach ($invalid as $field => $value) {
            $this->post(route('customers.store'), [$field => $value, 'customer_number' => $field === 'customer_number' ? $value : ''] + self::details())->assertSessionHasErrors($field);
        }
        $this->assertSame(3, Customer::query()->count());

        // The number of a merged customer is free again.
        $this->post(route('customers.store'), ['customer_number' => $merged->customer_number] + self::details())->assertSessionHasNoErrors();
    }

    public function test_a_wrong_check_digit_of_the_business_id_is_a_warning_and_not_a_refusal(): void
    {
        $this->actingAs($this->editor(['locale' => 'en']));

        $this->post(route('customers.store'), ['business_id' => '1234567-8'] + self::details())->assertSessionHasNoErrors()->assertSessionHas('warning');
        $customer = Customer::query()->sole();
        $this->assertSame('1234567-8', $customer->business_id);
        $this->get(route('customers.show', $customer))->assertSee('The check digit is not right for a Finnish business ID.');

        $this->put(route('customers.update', $customer), ['business_id' => 'DE000000000'] + self::details())->assertSessionHasNoErrors()->assertSessionMissing('warning');
    }

    public function test_viewers_look_and_only_editors_and_administrators_change(): void
    {
        $viewer = $this->viewer();
        $customer = Customer::factory()->contact('Contact Person')->create();
        $activity = (new Activity)->forceFill(['customer_id' => $customer->id, 'kind' => 'note', 'happened_on' => '2026-01-01', 'body' => 'A note']);
        $activity->save();
        $contact = $customer->contacts()->sole();
        $this->actingAs($viewer);

        $this->get(route('customers.index'))->assertOk()->assertDontSee(route('customers.create'))->assertDontSee(route('customers.export'));
        $this->get(route('customers.show', $customer))->assertOk()->assertSee('Contact Person')->assertSee('A note')
            ->assertDontSee(route('customers.edit', $customer))->assertDontSee('method="POST" action="'.route('customers.archive', $customer), false);

        foreach ([route('customers.create'), route('customers.edit', $customer), route('customers.export'), route('customers.contacts.create', $customer),
            route('customers.contacts.edit', [$customer, $contact]), route('customers.activities.edit', [$customer, $activity]), route('duplicates'), route('imports.index'),
            route('customers.confirm-delete', $customer)] as $url) {
            $this->get($url)->assertForbidden();
        }
        foreach ([route('customers.store'), route('customers.archive', $customer), route('customers.restore', $customer), route('customers.contacts.store', $customer),
            route('customers.activities.store', $customer), route('customers.references.store', $customer), route('imports.csv'), route('imports.file')] as $url) {
            $this->post($url, self::details())->assertForbidden();
        }
        $this->put(route('customers.update', $customer), self::details())->assertForbidden();
        $this->delete(route('customers.contacts.destroy', [$customer, $contact]))->assertForbidden();
        $this->delete(route('customers.destroy', $customer))->assertForbidden();
        $this->assertSame([], self::events());

        // Permanent deletion is for administrators only.
        $this->actingAs($this->editor())->get(route('customers.confirm-delete', $customer))->assertForbidden();
        $this->delete(route('customers.destroy', $customer), ['confirm_name' => $customer->name, 'understood' => '1'])->assertForbidden();
        $this->assertModelExists($customer);
    }

    public function test_the_list_is_searched_filtered_and_paged(): void
    {
        $category = Category::factory()->create();
        Customer::factory()->count(30)->sequence(fn ($s) => ['name' => sprintf('Company %02d', $s->index)])->create();
        $found = Customer::factory()->contact('Åke Öberg', 'ake@example.org')->create([
            'name' => 'Zebra Räätäli', 'business_id' => '1234567-1', 'customer_number' => 'Z-9', 'email' => 'zebra@example.net', 'phone' => '040 777', 'kind' => 'person', 'category_id' => $category->id,
        ]);
        $found->tags()->attach(Tag::query()->create(['name' => 'winter']));
        $archived = Customer::factory()->archived()->create(['name' => 'Zebra Archived']);
        $merged = Customer::factory()->mergedInto($found)->create(['name' => 'Zebra Merged']);
        $this->actingAs($this->viewer());

        $this->get(route('customers.index'))->assertOk()->assertSee('Company 00')->assertDontSee('Zebra')->assertSee('page=2');
        $this->get(route('customers.index', ['page' => 2]))->assertSee('Zebra Räätäli')->assertDontSee('Company 00');
        foreach (['zebra', 'RÄÄTÄLI', '1234567', 'z-9', 'zebra@EXAMPLE', '777', 'öberg', 'ake@'] as $q) {
            $this->get(route('customers.index', ['q' => $q]))->assertSee('Zebra Räätäli')->assertDontSee('Company 00')->assertDontSee($archived->name)->assertDontSee($merged->name);
        }
        foreach (['kind' => 'person', 'category' => $category->id, 'tag' => Tag::query()->sole()->id] as $name => $value) {
            $this->get(route('customers.index', [$name => $value]))->assertSee('Zebra Räätäli')->assertDontSee('Company 00');
        }
        $this->get(route('customers.index', ['state' => 'archived']))->assertSee('Zebra Archived')->assertDontSee('Zebra Räätäli');
        $this->get(route('customers.index', ['state' => 'all', 'q' => 'zebra']))->assertSee('Zebra Archived')->assertSee('Zebra Räätäli')->assertDontSee('Zebra Merged');
        // Wildcards are ordinary characters, and values of another shape do nothing.
        $this->get(route('customers.index', ['q' => '%']))->assertDontSee('Company 00');
        $this->get('/customers?q[]=x&state[]=y&kind=z&category[]=1&tag=abc')->assertOk()->assertSee('Company 00');
    }

    public function test_archiving_takes_a_customer_out_of_use_and_back(): void
    {
        $customer = Customer::factory()->create();
        $this->actingAs($this->editor());

        $this->post(route('customers.archive', $customer))->assertRedirect(route('customers.show', $customer));
        $this->post(route('customers.archive', $customer));
        $this->assertTrue($customer->refresh()->isArchived());
        $this->get(route('customers.show', $customer))->assertOk();

        $this->post(route('customers.restore', $customer));
        $this->assertFalse($customer->refresh()->isArchived());
        $this->assertSame(['archived', 'restored'], self::events());
    }

    public function test_a_customer_has_several_contacts_and_one_of_them_is_the_main_one(): void
    {
        $customer = Customer::factory()->create();
        $other = Customer::factory()->contact('Somebody Else')->create();
        $this->actingAs($this->editor());

        $this->post(route('customers.contacts.store', $customer), ['name' => '', 'email' => 'x'])->assertSessionHasErrors(['name', 'email']);
        $this->post(route('customers.contacts.store', $customer), ['name' => 'First', 'title' => 'Manager', 'email' => 'first@example.com', 'phone' => '1'])->assertRedirect();
        $this->post(route('customers.contacts.store', $customer), ['name' => 'Second'])->assertRedirect();
        $this->assertSame(['First' => true, 'Second' => false], $customer->contacts()->pluck('is_primary', 'name')->all());

        $second = Contact::query()->where('name', 'Second')->sole();
        $this->put(route('customers.contacts.update', [$customer, $second]), ['name' => 'Second', 'is_primary' => '1'])->assertRedirect();
        $this->assertSame(['Second' => true, 'First' => false], $customer->contacts()->pluck('is_primary', 'name')->all());

        // When the main one is removed, another takes its place.
        $this->delete(route('customers.contacts.destroy', [$customer, $second]))->assertRedirect();
        $this->assertSame(['First' => true], $customer->contacts()->pluck('is_primary', 'name')->all());

        // A contact is found only through its own customer.
        $this->put(route('customers.contacts.update', [$customer, $other->contacts()->sole()]), ['name' => 'Taken'])->assertNotFound();
        $this->assertSame(['contact_added', 'contact_added', 'contact_updated', 'contact_removed'], self::events());
    }

    public function test_notes_are_changed_by_their_writer_or_an_administrator(): void
    {
        $this->travelTo(now()->setDate(2026, 3, 10)->setTime(12, 0));
        $customer = Customer::factory()->create();
        $writer = $this->editor(['name' => 'Wanda Writer']);
        $this->actingAs($writer);

        foreach (['activity_kind' => 'party', 'happened_on' => '2026-03-11', 'body' => ''] as $field => $value) {
            $this->post(route('customers.activities.store', $customer), [$field => $value] + ['activity_kind' => 'call', 'happened_on' => '2026-03-10', 'body' => 'x'])->assertSessionHasErrors($field);
        }
        foreach (['fi' => 'Kentän päivä on oltava 10.3.2026 tai sitä ennen.', 'en' => 'The date field must be a date before or equal to 10 Mar 2026.'] as $locale => $message) {
            $writer->update(['locale' => $locale]);
            $this->post(route('customers.activities.store', $customer), ['activity_kind' => 'call', 'happened_on' => '2026-03-11', 'body' => 'x'])
                ->assertSessionHasErrors(['happened_on' => $message]);
        }
        $this->post(route('customers.activities.store', $customer), ['activity_kind' => 'call', 'happened_on' => '2026-03-09', 'body' => "They called.\r\n<b>Bold</b>"])->assertSessionHasNoErrors();
        $activity = Activity::query()->sole();
        $this->assertSame(['call', '2026-03-09', "They called.\n<b>Bold</b>", $writer->id], [$activity->kind->value, $activity->happened_on->toDateString(), $activity->body, $activity->created_by]);
        $this->get(route('customers.show', $customer))->assertSee('Wanda Writer')->assertSee('&lt;b&gt;Bold', false)->assertDontSee('<b>Bold', false);

        $change = ['activity_kind' => 'meeting', 'happened_on' => '2026-03-08', 'body' => 'Changed'];
        $this->actingAs($this->editor())->put(route('customers.activities.update', [$customer, $activity]), $change)->assertForbidden();
        $this->delete(route('customers.activities.destroy', [$customer, $activity]))->assertForbidden();
        $this->actingAs($writer)->put(route('customers.activities.update', [$customer, $activity]), $change)->assertRedirect();
        $this->assertSame('Changed', $activity->refresh()->body);
        $this->actingAs($this->admin())->delete(route('customers.activities.destroy', [$customer, $activity]))->assertRedirect();
        $this->assertSame(['activity_added', 'activity_updated', 'activity_removed'], self::events());
    }

    public function test_a_record_of_another_system_belongs_to_one_customer(): void
    {
        [$customer, $other] = Customer::factory()->count(2)->create();
        $this->actingAs($this->editor());

        foreach (['app' => '???', 'record_id' => 'two words', 'url' => 'javascript:alert(1)'] as $field => $value) {
            $this->post(route('customers.references.store', $customer), [$field => $value] + ['app' => 'accounting', 'record_id' => '55'])->assertSessionHasErrors($field);
        }
        $this->post(route('customers.references.store', $customer), ['app' => 'Our Accounting', 'record_id' => 'C-55', 'url' => 'https://accounting.example.com/55'])->assertSessionHasNoErrors();
        $reference = CustomerReference::query()->sole();
        $this->assertSame(['our-accounting', 'C-55', $customer->name], [$reference->app, $reference->record_id, $reference->title]);
        $this->post(route('customers.references.store', $other), ['app' => 'our-accounting', 'record_id' => 'C-55'])->assertSessionHasErrors('record_id');
        $this->get(route('customers.show', $customer))->assertSee('href="https://accounting.example.com/55"', false);

        $this->delete(route('customers.references.destroy', [$other, $reference]))->assertNotFound();
        $this->delete(route('customers.references.destroy', [$customer, $reference]))->assertRedirect();
        $this->assertSame(['reference_added', 'reference_removed'], self::events());
    }

    public function test_the_csv_export_has_the_filtered_customers_and_no_formulas(): void
    {
        $customer = Customer::factory()->contact('=cmd|calc')->create([
            'name' => '=HYPERLINK("https://evil.example","x")', 'phone' => '+358 40 1', 'notes' => '@SUM(A1)', 'address' => "-1\nTwo; lines", 'customer_number' => 'A-1', 'payment_term_days' => 14,
        ]);
        $customer->tags()->attach(Tag::query()->create(['name' => 'winter']));
        Customer::factory()->archived()->create(['name' => 'Archived Oy']);
        Customer::factory()->mergedInto($customer)->create(['name' => 'Merged Oy']);
        $this->actingAs($this->editor(['locale' => 'fi']));

        $csv = $this->get(route('customers.export'))->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBFTunnus;Laji;Nimi;Y-tunnus;", $csv);
        $this->assertStringNotContainsString('Archived', $csv);
        $this->assertStringNotContainsString('Merged', $csv);
        $handle = fopen('php://memory', 'w+');
        fwrite($handle, substr($csv, 3));
        rewind($handle);
        $row = array_combine(fgetcsv($handle, null, ';', '"', ''), fgetcsv($handle, null, ';', '"', ''));
        $this->assertSame(
            ['customer:'.$customer->id, "'=HYPERLINK(\"https://evil.example\",\"x\")", "'+358 40 1", "'-1\nTwo; lines", "'@SUM(A1)", "'=cmd|calc", 'winter', '14', 'Käytössä'],
            [$row['Tunnus'], $row['Nimi'], $row['Puhelin'], $row['Osoite'], $row['Lisätiedot'], $row['Yhteyshenkilö'], $row['Tunnisteet'], $row['Maksuehto (päivää)'], $row['Tila']],
        );
        foreach ($row as $cell) {
            $this->assertDoesNotMatchRegularExpression('/^[=+\-@\t\r]/', $cell);
        }

        $this->assertStringContainsString('Archived Oy', $this->get(route('customers.export', ['state' => 'all']))->streamedContent());
        $this->assertSame(['exported', 'exported'], self::events());
        $this->assertSame([1, 2], AuditEvent::query()->orderBy('id')->pluck('count')->all());
    }

    public function test_an_administrator_deletes_a_customer_permanently_after_confirming_it(): void
    {
        $admin = $this->admin(['locale' => 'en', 'name' => 'Ada Admin']);
        $customer = Customer::factory()->contact('Secret Person', 'secret@example.com')->create(['name' => 'Secret  Customer', 'notes' => 'Private']);
        $merged = Customer::factory()->mergedInto($customer)->create(['name' => 'Secret Earlier']);
        $customer->references()->create(['app' => 'timesheet', 'record_id' => 'x', 'title' => 'Secret Customer']);
        $customer->tags()->attach(Tag::query()->create(['name' => 'secret tag']));
        $this->actingAs($admin)->post(route('customers.activities.store', $customer), ['activity_kind' => 'note', 'happened_on' => '2026-01-01', 'body' => 'Secret words']);
        $kept = Customer::factory()->create();

        $this->get(route('customers.confirm-delete', $customer))->assertOk()->assertSeeInOrder(['1 contact', '1 note', '1 reference', '1 customer that was merged']);
        $this->delete(route('customers.destroy', $customer), ['confirm_name' => 'Something else', 'understood' => '1'])->assertSessionHasErrors('confirm_name');
        $this->delete(route('customers.destroy', $customer), ['confirm_name' => 'Secret Customer'])->assertSessionHasErrors('understood');
        $this->assertModelExists($customer);

        $this->delete(route('customers.destroy', $customer), ['confirm_name' => 'Secret Customer', 'understood' => '1'])->assertRedirect(route('customers.index'));

        $this->assertSame([$kept->id], Customer::query()->pluck('id')->all());
        foreach (['customers', 'contacts', 'activities', 'customer_references', 'customer_tag', 'tags', 'customer_import_rows', 'audit_events', 'cache'] as $table) {
            $this->assertStringNotContainsStringIgnoringCase('secret', (string) json_encode(DB::table($table)->get()), $table);
        }
        $deleted = AuditEvent::query()->where('event', AuditAction::Deleted)->get();
        $this->assertEqualsCanonicalizing([$customer->id, $merged->id], $deleted->pluck('customer_id')->all());
        $this->assertSame([$admin->id], $deleted->pluck('user_id')->unique()->all());
        $this->get(route('audit', ['customer' => $customer->id]))->assertOk()->assertSee('Deleted (no. '.$customer->id.')')->assertSee('Ada Admin');
        $this->get(route('customers.show', $customer->id))->assertNotFound();

        // The id is not given to another customer.
        $this->assertGreaterThan(max($customer->id, $merged->id), Customer::factory()->create()->id);
    }

    public function test_the_audit_log_is_only_added_to(): void
    {
        $customer = Customer::factory()->create();
        $this->actingAs($this->editor())->post(route('customers.archive', $customer));
        $event = AuditEvent::query()->sole();

        foreach ([fn () => $event->forceFill(['fields' => 'name'])->save(), fn () => $event->delete()] as $change) {
            try {
                $change();
                $this->fail('The audit log was changed.');
            } catch (LogicException) {
                $this->assertNull(AuditEvent::query()->sole()->fields);
            }
        }
        // A user who is removed leaves the event behind.
        User::query()->delete();
        $this->assertNull(AuditEvent::query()->sole()->user_id);
    }
}
