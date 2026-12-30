<?php

namespace Tests\Feature;

use App\Import\Comparison;
use App\Import\CsvFile;
use App\Import\ExportFile;
use App\Models\AuditEvent;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerImport;
use App\Models\CustomerImportRow;
use App\Models\CustomerReference;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Bringing customers from a CSV file and from the export files of other apps: preview, choices, confirmation, comparison. */
class ImportTest extends TestCase
{
    use RefreshDatabase;

    private function csv(string $content, string $name = 'customers.csv'): TestResponse
    {
        return $this->post(route('imports.csv'), ['csv' => UploadedFile::fake()->createWithContent($name, $content)]);
    }

    private function file(mixed $document): TestResponse
    {
        return $this->post(route('imports.file'), ['export' => UploadedFile::fake()->createWithContent('export.json', is_string($document) ? $document : (string) json_encode($document))]);
    }

    private static function latest(): CustomerImport
    {
        return CustomerImport::query()->latest('id')->firstOrFail();
    }

    private static function row(int $number): CustomerImportRow
    {
        return self::latest()->rows()->where('number', $number)->sole();
    }

    /** @param array<int, string> $actions By row number. */
    private function finish(array $actions = []): TestResponse
    {
        $import = self::latest();
        if ($actions !== []) {
            $ids = [];
            foreach ($actions as $number => $action) {
                $ids[self::row($number)->id] = $action;
            }
            $this->put(route('imports.rows', $import), ['actions' => $ids, 'continue' => '1'])->assertRedirect(route('imports.confirm', $import));
        }
        $this->get(route('imports.confirm', $import))->assertOk();

        return $this->post(route('imports.run', $import));
    }

    public function test_a_csv_file_goes_through_columns_preview_and_confirmation(): void
    {
        $editor = $this->editor(['locale' => 'en']);
        $category = Category::factory()->create(['name' => 'Businesses']);
        $here = Customer::factory()->create(['name' => 'Already Here Oy', 'business_id' => '1234567-1', 'email' => 'own@example.com', 'phone' => null]);
        $this->actingAs($editor);

        // Windows-1252, semicolons, an empty line and a quoted line break, as a spreadsheet saves it.
        $content = (string) mb_convert_encoding(implode("\r\n", [
            'Asiakas;Y-tunnus;Sähköposti;Puh.;Osoite;Maksuehto;Ryhmä;Yhteyshenkilö;Extra',
            "Räätäli Ylönen;1234567-8;raatali@example.com;'+358 40 1;\"Katu 1\r\n00100 Helsinki\";14 pv netto;businesses;Åsa Ylönen;left out",
            '',
            'Already here;FI12345671;theirs@example.com;040 2;;;Unknown;Somebody New;',
            'Raatali;;not an address;;;999;;;',
            ';1111111-1;;;;;;;',
            'Räätäli Ylönen Oy;;;;;;;;',
        ]), 'Windows-1252', 'UTF-8');
        $this->csv($content)->assertSessionHasNoErrors();
        $import = self::latest();
        $this->assertSame([CustomerImport::COLUMNS, 0, 1], [$import->status, $import->rows()->count(), Customer::query()->count()]);

        // Familiar headings are chosen already.
        $page = $this->get(route('imports.show', $import))->assertOk()->assertSee('5 customers')->getContent();
        foreach (['name', 'business_id', 'email', 'phone', 'address', 'payment_term_days', 'category', 'contact_name', ''] as $column => $field) {
            $this->assertMatchesRegularExpression('/name="columns\['.$column.'\]".*?'.($field === '' ? 'value=""' : 'value="'.$field.'"\s+selected').'/s', $page);
        }
        $columns = ['name', 'business_id', 'email', 'phone', 'address', 'payment_term_days', 'category', 'contact_name', ''];
        $this->put(route('imports.columns', $import), ['columns' => ['business_id']])->assertSessionHasErrors('columns');
        $this->put(route('imports.columns', $import), ['columns' => ['name', 'name']])->assertSessionHasErrors('columns');
        $this->put(route('imports.columns', $import), ['columns' => ['name', 'password']])->assertSessionHasErrors('columns.1');
        $this->put(route('imports.columns', $import), ['columns' => $columns])->assertSessionHasNoErrors();
        $this->assertSame([CustomerImport::PREVIEW, null], [$import->refresh()->status, $import->content], 'The file is not kept after this.');
        $this->assertSame(1, Customer::query()->count(), 'Nothing is added before the confirmation.');

        $this->assertSame(
            ['Räätäli Ylönen', '1234567-8', '+358 40 1', "Katu 1\n00100 Helsinki", '14'],
            [self::row(1)->name(), self::row(1)->details['business_id'], self::row(1)->details['phone'], self::row(1)->details['address'], self::row(1)->details['payment_term_days']],
        );
        $this->assertSame([['business_id'], 'create'], [self::row(1)->warningCodes(), self::row(1)->action]);
        $this->assertSame([$here->id, 'business_id', 'skip'], [self::row(2)->match_id, self::row(2)->match_reason, self::row(2)->action]);
        $this->assertSame(['left_out:email', 'left_out:payment_term_days'], self::row(3)->warningCodes());
        $this->assertSame([['name_missing'], ['skip'], 'skip'], [self::row(4)->errorCodes(), self::row(4)->choices(), self::row(4)->action]);
        $this->assertSame([1, 'skip'], [self::row(5)->same_as_row, self::row(5)->action]);

        $this->get(route('imports.show', $import))->assertOk()->assertSee('Räätäli Ylönen')->assertSee('Looks like (same business ID):')->assertSee(route('customers.show', $here))
            ->assertSee('Looks like row 1 of this source')->assertSee('The name is missing.')->assertSee('Left out, because it is not valid: Email.');
        $this->get(route('imports.show', [$import, 'show' => 'new']))->assertSee('Räätäli Ylönen')->assertDontSee('Already here');
        $this->get(route('imports.show', [$import, 'show' => 'similar']))->assertDontSee('data-row="1"', false)->assertSee('data-row="2"', false)->assertSee('data-row="5"', false);

        // A row with an error cannot be chosen; the customer that is here gets only what it is missing.
        $this->finish([2 => 'complete', 3 => 'create', 4 => 'create'])->assertRedirect(route('imports.show', $import))->assertSessionHas('status');

        $new = Customer::query()->where('name', 'Räätäli Ylönen')->sole();
        $this->assertSame([$category->id, 14, 'Åsa Ylönen', $editor->id], [$new->category_id, $new->payment_term_days, $new->mainContact?->name, $new->created_by]);
        $here->refresh();
        $this->assertSame(['Already Here Oy', 'own@example.com', '040 2', 'Somebody New'], [$here->name, $here->email, $here->phone, $here->mainContact?->name]);
        $this->assertSame(3, Customer::query()->count());

        // The comparison tells what came and what differs, also what was left out.
        $this->get(route('imports.show', $import))->assertOk()->assertSee('Same as in the source')->assertSee('Name, Business ID, Email, Category')->assertSee('Email, Payment term')->assertSee('Could not be brought');
        $this->assertSame([[], ['name', 'business_id', 'email', 'category'], ['email', 'payment_term_days']], [Comparison::differences(self::row(1)), Comparison::differences(self::row(2)), Comparison::differences(self::row(3))]);
        $this->assertEqualsCanonicalizing(['created', 'completed', 'created', 'skipped', 'skipped'], $import->rows()->pluck('outcome')->all());
        $this->assertSame(['imported', 'completed', 'imported', 'import_finished'], AuditEvent::query()->orderBy('id')->get()->map(fn ($e) => $e->event->value)->all());

        // Once only.
        $this->post(route('imports.run', $import))->assertSessionHas('error');
        $this->put(route('imports.rows', $import), ['actions' => []])->assertNotFound();
        $this->assertSame(3, Customer::query()->count());
    }

    public function test_the_exported_csv_can_be_imported_again_and_everything_is_recognized(): void
    {
        foreach (['fi', 'en'] as $locale) {
            Customer::query()->delete();
            Customer::factory()->contact('Contact Person', 'contact@example.com', '+358 1')->create([
                'name' => '=Formula Oy', 'kind' => 'person', 'business_id' => '1234567-1', 'customer_number' => '10', 'email' => 'x@example.com', 'phone' => '+358 40', 'website' => 'https://x.example.com',
                'address' => "One\nTwo", 'billing_address' => 'Three', 'billing_email' => 'b@example.com', 'payment_term_days' => 14, 'notes' => "- a\n- b",
            ]);
            $this->actingAs($this->editor(['locale' => $locale]));
            $csv = $this->get(route('customers.export'))->streamedContent();

            $this->csv($csv)->assertSessionHasNoErrors();
            $file = CsvFile::read((string) self::latest()->content);
            $guess = $file->guess();
            $this->assertCount(18, $guess, 'All but our own id and the status.');
            $this->put(route('imports.columns', self::latest()), ['columns' => $guess])->assertSessionHasNoErrors();

            $row = self::row(1);
            $this->assertSame(['business_id', [], 'skip'], [$row->match_reason, $row->warningCodes(), $row->action]);
            $this->assertSame(['=Formula Oy', 'person', "- a\n- b", '+358 40', 'Contact Person'], [$row->name(), $row->details['kind'], $row->details['notes'], $row->details['phone'], $row->details['contact_name']]);
        }
    }

    public function test_files_that_cannot_be_used_are_refused_as_a_whole(): void
    {
        $this->actingAs($this->editor(['locale' => 'en']));

        $this->post(route('imports.csv'))->assertSessionHasErrors(['csv' => 'Choose a file.']);
        $refused = [
            '' => 'The file has no customers.',
            "Name;Email\n" => 'The file has no customers.',
            "PK\x03\x04\0\0binary" => 'This is not a CSV file. Save the spreadsheet as CSV first.',
            implode(';', range(1, CsvFile::MAX_COLUMNS + 1))."\nx" => 'The file has too many columns: at most 60.',
            "Name\n".str_repeat("x\n", CsvFile::MAX_ROWS + 1) => 'The file has too many customers: at most 5000.',
            "Name\n".str_repeat(str_repeat('x', 1023)."\n", 2049) => 'The file is too large: at most 2 MB.',
        ];
        foreach ($refused as $content => $message) {
            $this->csv($content)->assertSessionHasErrors(['csv' => $message]);
        }
        $export = ['format' => 'timesheet-suite-export', 'formatVersion' => 1, 'data' => ['customers' => []]];
        foreach ([
            'The file has no customers.' => $export,
            'The file is from a newer version than this app can read.' => ['formatVersion' => 2] + $export,
            'This is not an export file of Quotation Calculator, Contract Reminder or Timesheet.' => ['format' => 'office-booking-suite-export'] + $export,
            'The file has too many customers: at most 5000.' => ['data' => ['customers' => array_fill(0, ExportFile::MAX_CUSTOMERS + 1, ['id' => 1])]] + $export,
        ] as $message => $document) {
            $this->file($document)->assertSessionHasErrors(['export' => $message]);
        }
        foreach (['not json', '[]', '{"format": ["x"]}', '{"format": "timesheet-suite-export", "formatVersion": 1, "data": {"customers": {"a": 1}}}'] as $content) {
            $this->file($content)->assertSessionHasErrors('export');
        }
        $this->assertSame(0, CustomerImport::query()->count());
    }

    public function test_the_export_files_of_the_other_apps_keep_a_reference_to_each_record(): void
    {
        $this->actingAs($this->editor(['locale' => 'en']));
        $record = ['name' => 'Example Oy', 'businessId' => '1234567-1', 'contactPerson' => 'Aino Example', 'email' => 'aino@example.com', 'phone' => '040 1', 'address' => 'Street 1', 'notes' => 'Note'];

        $this->file(['format' => 'quotation-calculator-suite-export', 'formatVersion' => 1, 'data' => ['customers' => [['id' => 7] + $record, ['id' => 8, 'name' => 'Second'], 'not an object'], 'quotes' => ['x']]])->assertSessionHasNoErrors();
        $this->get(route('imports.show', self::latest()))->assertOk()->assertSee('Quotation Calculator');
        $this->finish()->assertSessionHas('status');
        $customer = Customer::query()->where('name', 'Example Oy')->sole();
        $this->assertSame(['Note', 'Aino Example'], [$customer->notes, $customer->mainContact?->name]);

        // The same company in the other two: found, completed, and each reference kept.
        $this->file(['format' => 'contract-reminder-suite-export', 'formatVersion' => 1, 'data' => ['partners' => [['id' => 3, 'website' => 'https://example.com', 'email' => 'other@example.com'] + $record]]])->assertSessionHasNoErrors();
        $this->finish([1 => 'complete']);
        $this->file(['format' => 'timesheet-suite-export', 'formatVersion' => 1, 'data' => ['customers' => [['id' => 5, 'uid' => 'u', 'name' => 'Example', 'businessId' => '1234567-1', 'active' => true]]]])->assertSessionHasNoErrors();
        $this->finish([1 => 'complete']);

        $this->assertSame(['aino@example.com', 'https://example.com'], [$customer->refresh()->email, $customer->website]);
        $this->assertSame(
            [['quotation-calculator', 'customer:7', null], ['contract-reminder', 'partner:3', null], ['timesheet', 'timesheet-customer:5', null]],
            $customer->references->map(fn (CustomerReference $r) => [$r->app, $r->record_id, $r->url])->all(),
        );

        // The same file again: every record is here already, and a second customer cannot be made of it.
        $this->file(['format' => 'quotation-calculator-suite-export', 'formatVersion' => 1, 'data' => ['customers' => [['id' => 7, 'name' => 'Another Name'], ['id' => 9, 'name' => 'Third'], ['id' => 9, 'name' => 'Third twice']]]]);
        $this->assertSame([$customer->id, 'reference', ['complete', 'skip']], [self::row(1)->match_id, self::row(1)->match_reason, self::row(1)->choices()]);
        $this->assertSame(2, self::row(3)->same_as_row);
        $this->finish([1 => 'create', 3 => 'create']);
        $this->assertSame(['Example Oy', 'Second', 'Third'], Customer::query()->orderBy('name')->pluck('name')->all(), 'One customer for one record, also when it is twice in the source.');
    }

    public function test_a_customer_number_that_is_taken_is_not_given_twice(): void
    {
        Customer::factory()->create(['name' => 'First', 'customer_number' => '100']);
        $this->actingAs($this->editor());
        $this->csv("name,customer number\nSecond,100\n");
        $this->put(route('imports.columns', self::latest()), ['columns' => ['name', 'customer_number']]);
        $this->assertSame(['number_taken'], self::row(1)->warningCodes());

        $this->finish([1 => 'create']);

        $this->assertNull(Customer::query()->where('name', 'Second')->sole()->customer_number);
    }

    public function test_a_customer_merged_after_the_preview_leads_to_the_remaining_one(): void
    {
        $here = Customer::factory()->create(['name' => 'Example', 'phone' => null]);
        $remaining = Customer::factory()->create(['name' => 'Remaining', 'phone' => null]);
        $this->actingAs($this->editor());
        $this->csv("name,phone\nExample,040 1\n");
        $this->put(route('imports.columns', self::latest()), ['columns' => ['name', 'phone']]);
        $this->post(route('duplicates.merge', [$remaining, $here]), ['confirmed' => '1'])->assertSessionHasNoErrors();

        $this->finish([1 => 'complete']);

        $this->assertSame(['040 1', null], [$remaining->refresh()->phone, $here->refresh()->phone]);
    }

    public function test_an_import_is_seen_by_its_owner_and_administrators_and_removed_after_a_month(): void
    {
        $owner = $this->editor();
        $this->actingAs($owner);
        $this->csv("name\nExample\n", 'mine.csv');
        $import = self::latest();
        $this->put(route('imports.columns', $import), ['columns' => ['name']]);
        $this->finish();

        $this->actingAs($this->editor())->get(route('imports.index'))->assertOk()->assertDontSee('mine.csv');
        foreach (['show', 'confirm'] as $page) {
            $this->get(route('imports.'.$page, $import))->assertNotFound();
        }
        $this->post(route('imports.run', $import))->assertNotFound();
        $this->delete(route('imports.destroy', $import))->assertNotFound();
        $this->actingAs($this->admin())->get(route('imports.index'))->assertSee('mine.csv');
        $this->get(route('imports.show', $import))->assertOk();

        $this->travel(CustomerImport::KEEP_DAYS + 1)->days();
        $this->actingAs(User::query()->findOrFail($owner->id))->get(route('imports.index'))->assertOk()->assertDontSee('mine.csv');
        $this->assertSame([0, 0, 1], [CustomerImport::query()->count(), CustomerImportRow::query()->count(), Customer::query()->count()]);

        // Or at once.
        $this->csv("name\nAnother\n");
        $this->delete(route('imports.destroy', self::latest()))->assertRedirect(route('imports.index'));
        $this->assertSame(0, CustomerImport::query()->count());
    }
}
