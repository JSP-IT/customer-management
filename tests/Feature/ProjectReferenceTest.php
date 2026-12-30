<?php

namespace Tests\Feature;

use App\Http\Controllers\ProjectReferenceController;
use App\Models\AuditEvent;
use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The project reference file (integration contract 1): the names and ids of the chosen customers and nothing else. */
class ProjectReferenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_file_has_the_names_and_ids_of_the_chosen_customers_only(): void
    {
        $this->travelTo(now()->setDate(2026, 3, 10)->setTime(12, 0));
        $chosen = Customer::factory()->contact('Contact Person')->create(['name' => 'Räätäli "Ylönen" Oy', 'email' => 'secret@example.com', 'customer_number' => '1001']);
        $other = Customer::factory()->create(['name' => 'Zebra']);
        $archived = Customer::factory()->archived()->create();
        $merged = Customer::factory()->mergedInto($other)->create();
        $viewer = $this->viewer();
        $this->actingAs($viewer);

        $this->get(route('project-references'))->assertOk()->assertSee('Zebra')->assertDontSee($archived->name);
        $file = $this->post(route('project-references.download'), ['customers' => [(string) $chosen->id, (string) $archived->id, (string) $merged->id, '999', 'x']])->assertOk()
            ->assertHeader('Content-Type', 'application/json; charset=UTF-8')->assertDownload('project-references-2026-03-10.json')->streamedContent();

        $this->assertSame([
            'format' => 'business-suite/project-references', 'version' => 1, 'app' => 'customer-management', 'exportedAt' => '2026-03-10T10:00:00Z',
            'customers' => [['app' => 'customer-management', 'id' => 'customer:'.$chosen->id, 'name' => 'Räätäli "Ylönen" Oy']], 'projects' => [],
        ], json_decode($file, true));

        $event = AuditEvent::query()->sole();
        $this->assertSame(['references_exported', 1, $viewer->id], [$event->event->value, $event->count, $event->user_id]);
    }

    public function test_all_of_a_search_go_to_the_file(): void
    {
        Customer::factory()->count(205)->sequence(fn ($s) => ['name' => 'Match '.$s->index])->create();
        Customer::factory()->create(['name' => 'Another']);
        $this->actingAs($this->viewer());

        $this->get(route('project-references', ['q' => 'match']))->assertOk()->assertSee('200')->assertSee('205');
        $file = $this->post(route('project-references.download', ['q' => 'match']), ['all' => '1'])->streamedContent();
        $this->assertCount(205, json_decode($file, true)['customers']);
    }

    public function test_an_empty_choice_and_too_many_customers_are_refused(): void
    {
        $this->actingAs($this->viewer());
        Customer::factory()->create();
        $this->from(route('project-references'))->post(route('project-references.download'))->assertRedirect(route('project-references'))->assertSessionHas('error');

        foreach (array_chunk(range(1, ProjectReferenceController::MAX_CUSTOMERS), 500) as $chunk) {
            DB::table('customers')->insert(array_map(fn (int $i) => ['kind' => 'organization', 'name' => 'Customer '.$i, 'created_at' => now(), 'updated_at' => now()], $chunk));
        }
        $this->from(route('project-references'))->post(route('project-references.download'), ['all' => '1'])->assertRedirect(route('project-references'))->assertSessionHas('error');
        $this->assertSame(0, AuditEvent::query()->count());

        Customer::query()->latest('id')->firstOrFail()->delete();
        $this->post(route('project-references.download'), ['all' => '1'])->assertDownload();
    }
}
