<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\GatewayHelpers;
use Tests\TestCase;

class AdminRoleTest extends TestCase
{
    use GatewayHelpers, RefreshDatabase;

    private function staff(string $role, array $permissions = []): User
    {
        return User::factory()->staff($role, $permissions)->create(['is_active' => true]);
    }

    public function test_a_super_admin_creates_an_admin_with_chosen_permissions(): void
    {
        $this->actingAs($this->makeAdmin());

        $this->get(route('admin.admins.create'))
            ->assertOk()
            ->assertSee('<option value="admin"', false)
            ->assertSee('Tick all');

        $this->post(route('admin.admins.store'), [
            'name' => 'Ali Admin',
            'email' => 'ali@example.com',
            'password' => 'adminpass123',
            'password_confirmation' => 'adminpass123',
            'role' => 'admin',
            'permissions' => ['accounts.view', 'sms.view'],
        ])->assertRedirect(route('admin.admins.index'));

        $admin = User::query()->where('email', 'ali@example.com')->firstOrFail();
        $this->assertSame('admin', $admin->role);
        $this->assertSame('Admin', $admin->roleLabel());
        $this->assertEqualsCanonicalizing(['accounts.view', 'sms.view'], $admin->permissions);
    }

    public function test_an_admin_only_reaches_what_was_ticked(): void
    {
        $this->actingAs($this->staff('admin', ['accounts.view', 'sms.view']));

        $this->get(route('admin.accounts.index'))->assertOk();
        $this->get(route('admin.sms.index'))->assertOk();

        // Not ticked: adding accounts, SMS device management, settings, transactions.
        $this->get(route('admin.accounts.create'))->assertForbidden();
        $this->post(route('admin.sms.devices.store'), ['name' => 'Phone'])->assertForbidden();
        $this->get(route('admin.settings.edit'))->assertForbidden();
        $this->get(route('admin.transactions.index'))->assertForbidden();
    }

    public function test_only_a_super_admin_manages_staff_and_permissions(): void
    {
        // Even an Admin holding every grantable permission cannot reach staff management.
        $admin = $this->staff('admin', Permissions::all());
        $this->actingAs($admin);

        $this->get(route('admin.admins.index'))->assertForbidden();
        $this->get(route('admin.admins.create'))->assertForbidden();
        $this->post(route('admin.admins.store'), [
            'name' => 'Sneaky', 'email' => 'sneaky@example.com', 'role' => 'super_admin',
            'password' => 'sneakypass123', 'password_confirmation' => 'sneakypass123',
        ])->assertForbidden();
        $this->put(route('admin.admins.update', $admin), [
            'name' => $admin->name, 'email' => $admin->email, 'role' => 'super_admin',
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'sneaky@example.com']);
        $this->assertSame('admin', $admin->fresh()->role);
        $this->get(route('admin.dashboard'))->assertDontSee('Staff &amp; Roles', false);
    }

    public function test_an_old_staff_manage_permission_no_longer_opens_staff_pages(): void
    {
        $this->actingAs($this->staff('manager', ['staff.manage', 'merchants.view']));

        $this->get(route('admin.admins.index'))->assertForbidden();
    }

    public function test_staff_management_cannot_be_ticked_as_a_permission(): void
    {
        $this->assertNotContains('staff.manage', Permissions::all());

        $this->actingAs($this->makeAdmin());
        $this->post(route('admin.admins.store'), [
            'name' => 'Sara', 'email' => 'sara@example.com', 'role' => 'admin',
            'password' => 'sarapass1234', 'password_confirmation' => 'sarapass1234',
            'permissions' => ['merchants.view', 'staff.manage'],
        ])->assertSessionHasErrors('permissions.1');

        $this->assertDatabaseMissing('users', ['email' => 'sara@example.com']);
    }

    public function test_admin_role_defaults_leave_settings_and_pay_to_the_super_admin(): void
    {
        $defaults = Permissions::defaultsFor('admin');

        $this->assertContains('accounts.create', $defaults);
        $this->assertContains('sms.view', $defaults);
        $this->assertNotContains('settings.manage', $defaults);
        $this->assertNotContains('settlements.view', $defaults);
    }
}
