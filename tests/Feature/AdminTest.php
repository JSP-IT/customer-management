<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_administrators_reach_the_admin_pages(): void
    {
        foreach ([$this->viewer(), $this->editor()] as $user) {
            $this->actingAs($user)->get(route('categories.index'))->assertForbidden();
            $this->actingAs($user)->get(route('users.index'))->assertForbidden();
            $this->actingAs($user)->get(route('audit'))->assertForbidden();
            $this->actingAs($user)->get(route('settings'))->assertForbidden();
            $this->actingAs($user)->post(route('users.store'), [])->assertForbidden();
            $this->actingAs($user)->put(route('settings.update'), [])->assertForbidden();
        }
    }

    public function test_categories_are_managed_and_deleting_keeps_customers(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('categories.store'), ['name' => 'Schools', 'color' => 'teal'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('categories.store'), ['name' => 'Schools', 'color' => 'blue'])->assertSessionHasErrors('name');
        $this->actingAs($admin)->post(route('categories.store'), ['name' => 'Other', 'color' => 'url(x)'])->assertSessionHasErrors('color');

        $category = Category::query()->sole();
        $this->actingAs($admin)->put(route('categories.update', $category), ['name' => 'Associations', 'color' => 'green'])->assertSessionHasNoErrors();
        $this->assertSame('Associations', $category->fresh()->name);

        $customer = Customer::factory()->create(['category_id' => $category->id]);
        $this->actingAs($admin)->delete(route('categories.destroy', $category))->assertRedirect();
        $this->assertModelMissing($category);
        $this->assertNull($customer->fresh()->category_id);
    }

    public function test_an_administrator_adds_and_edits_users(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'New Person', 'email' => 'New@Example.com', 'role' => 'viewer', 'locale' => 'fi',
            'is_active' => '1', 'password' => 'another long password',
        ])->assertRedirect(route('users.index'));

        $user = User::query()->where('email', 'new@example.com')->sole();
        $this->assertSame(UserRole::Viewer, $user->role);
        $this->assertTrue(Hash::check('another long password', $user->password));

        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'Duplicate', 'email' => 'new@example.com', 'role' => 'viewer', 'locale' => 'fi', 'password' => 'another long password',
        ])->assertSessionHasErrors('email');
        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'Weak', 'email' => 'weak@example.com', 'role' => 'viewer', 'locale' => 'fi', 'password' => 'short',
        ])->assertSessionHasErrors('password');

        // Editing without a password keeps the old one; a new password also unlocks the account.
        $user->forceFill(['locked_until' => now()->addMinutes(10)])->save();
        $this->actingAs($admin)->put(route('users.update', $user), [
            'name' => 'Renamed', 'email' => 'new@example.com', 'role' => 'editor', 'locale' => 'en', 'is_active' => '1', 'password' => '',
        ])->assertRedirect(route('users.index'));
        $this->assertTrue(Hash::check('another long password', $user->fresh()->password));
        $this->actingAs($admin)->put(route('users.update', $user), [
            'name' => 'Renamed', 'email' => 'new@example.com', 'role' => 'editor', 'locale' => 'en', 'is_active' => '1', 'password' => 'a brand new password',
        ])->assertRedirect(route('users.index'));
        $user->refresh();
        $this->assertSame(UserRole::Editor, $user->role);
        $this->assertTrue(Hash::check('a brand new password', $user->password));
        $this->assertNull($user->locked_until);
    }

    public function test_the_last_active_administrator_is_kept(): void
    {
        $admin = $this->admin(['email' => 'admin@example.com']);
        $input = ['name' => $admin->name, 'email' => 'admin@example.com', 'locale' => 'en', 'is_active' => '1'];

        $this->actingAs($admin)->put(route('users.update', $admin), $input + ['role' => 'editor'])->assertSessionHasErrors('role');
        $this->actingAs($admin)->put(route('users.update', $admin), ['is_active' => '0', 'role' => 'admin'] + $input)->assertSessionHasErrors('is_active');
        $this->assertSame(UserRole::Admin, $admin->fresh()->role);

        $other = $this->admin();
        $this->actingAs($other)->put(route('users.update', $admin), $input + ['role' => 'editor'])->assertSessionHasNoErrors();
        $this->assertSame(UserRole::Editor, $admin->fresh()->role);
    }

    public function test_settings_are_validated_and_saved(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->put(route('settings.update'), ['organization_name' => str_repeat('a', 201)])->assertSessionHasErrors('organization_name');
        $this->actingAs($admin)->put(route('settings.update'), ['organization_name' => 'Example Ltd'])->assertSessionHasNoErrors();

        $this->assertSame('Example Ltd', Setting::current()->organization_name);
        $this->get(route('dashboard'))->assertSee('Example Ltd');
    }
}
