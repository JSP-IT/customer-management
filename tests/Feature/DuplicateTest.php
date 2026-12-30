<?php

namespace Tests\Feature;

use App\Customers\Duplicates;
use App\Enums\AuditAction;
use App\Models\Activity;
use App\Models\AuditEvent;
use App\Models\Customer;
use App\Models\Tag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Finding customers that may be the same, and merging them when a person has confirmed it. */
class DuplicateTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<array{list<int>, list<string>}> */
    private static function found(): array
    {
        return array_map(fn ($g) => [$g->customers->pluck('id')->all(), $g->reasons], app(Duplicates::class)->groups());
    }

    public function test_customers_with_the_same_details_are_shown_and_nothing_is_merged(): void
    {
        $a = Customer::factory()->create(['name' => 'Example Oy', 'business_id' => '1234567-1', 'customer_number' => 'X1', 'email' => 'a@example.com']);
        $b = Customer::factory()->create(['name' => 'example', 'business_id' => 'FI12345671']);
        $c = Customer::factory()->create(['name' => 'Third', 'email' => 'A@example.com']);
        Customer::factory()->mergedInto($a)->create(['name' => 'Example']);
        Customer::factory()->create(['name' => 'Alone']);

        $this->assertSame([[[$a->id, $b->id], ['business_id', 'name']], [[$a->id, $c->id], ['email']]], self::found());
        $this->assertSame(2, app(Duplicates::class)->count());

        $this->actingAs($this->editor(['locale' => 'en']))->get(route('duplicates'))->assertOk()
            ->assertSee('Same: business ID, name')->assertSee(route('duplicates.compare', [$a, $b]))->assertDontSee('Alone');
        $this->assertSame(5, Customer::query()->count());
    }

    public function test_a_merge_needs_a_confirmation_and_keeps_everything(): void
    {
        $editor = $this->editor(['locale' => 'en']);
        $remaining = Customer::factory()->contact('Same Person', 'same@example.com')->create(['name' => 'Example Oy', 'phone' => null, 'email' => 'old@example.com', 'address' => 'Same street']);
        $other = Customer::factory()->contact('Same Person', 'same@example.com')->create(['name' => 'Example', 'phone' => '040 1', 'email' => 'new@example.com', 'address' => 'Same street', 'customer_number' => '77']);
        $other->contacts()->create(['name' => 'Another Person']);
        $earlier = Customer::factory()->mergedInto($other)->create();
        (new Activity)->forceFill(['customer_id' => $other->id, 'kind' => 'note', 'happened_on' => '2026-01-01', 'body' => 'Kept'])->save();
        $other->references()->create(['app' => 'timesheet', 'record_id' => 'timesheet-customer:4', 'title' => 'Example']);
        $winter = Tag::query()->create(['name' => 'winter']);
        $remaining->tags()->attach($winter);
        $other->tags()->attach([$winter->id, Tag::query()->create(['name' => 'summer'])->id]);
        $this->actingAs($editor);

        // The one that is missing here is suggested from the other; otherwise the own detail stays.
        $page = $this->get(route('duplicates.compare', [$remaining, $other]))->assertOk()->assertDontSee('Same street')->getContent();
        $this->assertMatchesRegularExpression('/name="take\[phone\]" value="other"[^>]*checked/', $page);
        $this->assertMatchesRegularExpression('/name="take\[email\]" value="own"[^>]*checked/', $page);

        $choice = ['take' => ['name' => 'own', 'email' => 'other', 'phone' => 'other', 'customer_number' => 'other']];
        $this->post(route('duplicates.merge', [$remaining, $other]), $choice)->assertSessionHasErrors('confirmed');
        $this->post(route('duplicates.merge', [$remaining, $other]), ['take' => ['name' => 'both'], 'confirmed' => '1'])->assertSessionHasErrors('take.name');
        $this->assertFalse($other->refresh()->isMerged());

        $this->post(route('duplicates.merge', [$remaining, $other]), $choice + ['confirmed' => '1'])->assertRedirect(route('customers.show', $remaining));

        $remaining->refresh();
        $this->assertSame(['Example Oy', 'new@example.com', '040 1', '77'], [$remaining->name, $remaining->email, $remaining->phone, $remaining->customer_number]);
        $this->assertSame(['Same Person', 'Another Person'], $remaining->contacts()->pluck('name')->all());
        $this->assertSame(['summer', 'winter'], $remaining->tags()->pluck('name')->all());
        $this->assertSame(1, $remaining->activities()->count());
        $this->assertSame(['timesheet-customer:4'], $remaining->references()->pluck('record_id')->all());

        // The other one is kept with its details, and its id and those merged into it lead to the remaining one.
        $this->assertSame([$remaining->id, 'Example', 'new@example.com'], [$other->refresh()->merged_into_id, $other->name, $other->email]);
        $this->assertSame($remaining->id, $earlier->refresh()->merged_into_id);
        foreach ([$other, $earlier] as $old) {
            $this->get(route('customers.show', $old))->assertRedirect(route('customers.show', $remaining));
            $this->get(route('customers.edit', $old))->assertNotFound();
        }
        $this->get(route('customers.show', $remaining))->assertOk()->assertSee('Merged into this customer')->assertSee('Its details at the time');

        $event = AuditEvent::query()->sole();
        $this->assertSame([AuditAction::Merged, $remaining->id, $other->id, $editor->id], [$event->event, $event->customer_id, $event->other_id, $event->user_id]);
        $this->assertEqualsCanonicalizing(['email', 'phone', 'customer_number'], explode(',', (string) $event->fields));
        $this->assertSame([], self::found());

        // Again, or the other way around, is not possible.
        $this->post(route('duplicates.merge', [$remaining, $other]), ['confirmed' => '1'])->assertNotFound();
        $this->post(route('duplicates.merge', [$other, $remaining]), ['confirmed' => '1'])->assertNotFound();
        $this->get(route('duplicates.compare', [$remaining, $remaining]))->assertNotFound();
    }

    public function test_example_data_is_not_merged_with_real_customers(): void
    {
        [$real, $demo] = Customer::factory()->count(2)->create(['name' => 'Same']);
        $demo->forceFill(['demo' => true])->save();

        $this->actingAs($this->editor())->get(route('duplicates.compare', [$real, $demo]))->assertNotFound();
        $this->post(route('duplicates.merge', [$real, $demo]), ['confirmed' => '1'])->assertNotFound();
    }

    public function test_a_pair_found_to_be_different_is_not_shown_again(): void
    {
        [$a, $b] = Customer::factory()->count(2)->create(['name' => 'Same Name']);
        $this->actingAs($this->editor());

        $this->post(route('duplicates.different', [$b, $a]))->assertRedirect(route('duplicates'));
        $this->post(route('duplicates.different', [$a, $b]))->assertRedirect(route('duplicates'));

        $this->assertSame([], self::found());
        $this->assertSame(1, AuditEvent::query()->count());

        // A third one like them brings the group back.
        $c = Customer::factory()->create(['name' => 'Same Name']);
        $this->assertSame([[[$a->id, $b->id, $c->id], ['name']]], self::found());
    }
}
