<?php

namespace Tests\Feature;

use App\Models\StaffActivity;
use App\Models\User;
use App\Support\Audit;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\Concerns\GatewayHelpers;
use Tests\TestCase;

class StaffActivityTest extends TestCase
{
    use GatewayHelpers, RefreshDatabase;

    private function staff(string $role, array $permissions = []): User
    {
        return User::factory()->staff($role, $permissions)->create(['is_active' => true]);
    }

    public function test_sign_in_sign_out_and_failed_sign_ins_are_recorded_with_ip(): void
    {
        $admin = $this->staff('admin', ['merchants.view']);

        $this->post(route('admin.login.attempt'), ['email' => $admin->email, 'password' => 'not-the-password'], ['REMOTE_ADDR' => '39.45.1.2'])
            ->assertSessionHasErrors('email');
        $this->post(route('admin.login.attempt'), ['email' => 'nobody@example.com', 'password' => 'whatever'])
            ->assertSessionHasErrors('email');

        $this->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/130.0 Mobile Safari/537.36')
            ->post(route('admin.login.attempt'), ['email' => $admin->email, 'password' => 'password'], ['REMOTE_ADDR' => '39.45.1.2'])
            ->assertRedirect(route('admin.dashboard'));
        $this->post(route('admin.logout'))->assertRedirect(route('admin.login'));

        $rows = StaffActivity::query()->orderBy('id')->get();
        $this->assertSame(['login_failed', 'login_failed', 'login', 'logout'], $rows->pluck('type')->all());

        $this->assertSame($admin->id, $rows[0]->user_id);
        $this->assertSame('Wrong password', $rows[0]->note);
        $this->assertSame('39.45.1.2', $rows[0]->ip);
        $this->assertNull($rows[1]->user_id);
        $this->assertSame('nobody@example.com', $rows[1]->email);
        $this->assertSame('No staff account with this email', $rows[1]->note);
        $this->assertSame($admin->id, $rows[2]->user_id);
        $this->assertSame('Chrome on Android', $rows[2]->device());
        $this->assertSame($admin->id, $rows[3]->user_id);
    }

    public function test_pages_opened_actions_and_blocked_attempts_are_recorded(): void
    {
        $admin = $this->staff('admin', ['merchants.view', 'merchants.manage']);
        $this->actingAs($admin);

        $this->get(route('admin.merchants.index').'?q=shop')->assertOk();
        $this->post(route('admin.merchants.store'), [])->assertSessionHasErrors();   // failed: invalid form
        $this->get(route('admin.settings.edit'))->assertForbidden();                    // blocked: not ticked

        $rows = StaffActivity::query()->where('user_id', $admin->id)->orderBy('id')->get();
        $this->assertSame(['page', 'action', 'denied'], $rows->pluck('type')->all());

        $this->assertSame('admin.merchants.index', $rows[0]->route);
        $this->assertSame('/admin/merchants?q=shop', $rows[0]->path);
        $this->assertSame('GET', $rows[0]->method);

        $this->assertSame('POST', $rows[1]->method);
        $this->assertSame('failed', $rows[1]->outcome);
        $this->assertNotNull($rows[1]->note);

        $this->assertSame('denied', $rows[2]->outcome);
        $this->assertSame(403, $rows[2]->status);
    }

    public function test_a_successful_action_is_recorded_as_done_and_no_form_values_are_stored(): void
    {
        $admin = $this->staff('admin');
        $this->actingAs($admin);

        $this->put(route('admin.profile.password'), [
            'current_password' => 'password',
            'password' => 'NewSecret12345',
            'password_confirmation' => 'NewSecret12345',
        ])->assertSessionHas('success');

        $row = StaffActivity::query()->where('user_id', $admin->id)->sole();
        $this->assertSame('action', $row->type);
        $this->assertSame('ok', $row->outcome);
        $this->assertSame('Profile › Password', $row->routeLabel());
        $this->assertSame('SMS', (new StaffActivity(['route' => 'admin.sms.index']))->routeLabel());
        $this->assertSame('Accounts › Turn on / off', (new StaffActivity(['route' => 'admin.accounts.toggle']))->routeLabel());

        foreach (StaffActivity::query()->get()->toArray() as $values) {
            $this->assertStringNotContainsString('NewSecret12345', json_encode($values));
        }
    }

    public function test_only_the_super_admin_sees_staff_activity(): void
    {
        $admin = $this->staff('admin', Permissions::all());
        StaffActivity::query()->create(['user_id' => $admin->id, 'type' => 'login', 'ip' => '10.1.1.1']);

        $this->actingAs($admin);
        $this->get(route('admin.staff-activity.index'))->assertForbidden();
        $this->get(route('admin.dashboard'))->assertDontSee('Staff Activity');

        // The blocked attempt itself is on record.
        $this->assertDatabaseHas('staff_activities', ['user_id' => $admin->id, 'type' => 'denied', 'route' => 'admin.staff-activity.index']);

        $super = $this->makeAdmin();
        $this->actingAs($super);
        $this->get(route('admin.staff-activity.index'))
            ->assertOk()
            ->assertSee($admin->name)
            ->assertSee('10.1.1.1')
            ->assertSee('Team today');
        $this->get(route('admin.staff-activity.index', ['user_id' => $admin->id, 'type' => 'denied']))
            ->assertOk()
            ->assertSee('No permission');

        // Reading the log is not itself logged.
        $this->assertDatabaseMissing('staff_activities', ['user_id' => $super->id]);
    }

    public function test_staff_with_view_logs_do_not_see_their_own_audit_entries_or_sign_ins(): void
    {
        $viewer = $this->staff('admin', ['logs.view']);
        $other = $this->staff('manager', ['merchants.view']);

        $this->actingAs($viewer);
        Audit::log('merchant.updated_by_viewer', $viewer);
        Audit::log('admin.login', $viewer);
        $this->actingAs($other);
        Audit::log('merchant.updated_by_other');

        $this->actingAs($viewer);
        $this->get(route('admin.logs.audit'))
            ->assertOk()
            ->assertSee('merchant.updated_by_other')
            ->assertDontSee('merchant.updated_by_viewer')
            ->assertDontSee('admin.login');

        $this->actingAs($this->makeAdmin());
        $this->get(route('admin.logs.audit'))
            ->assertSee('merchant.updated_by_viewer')
            ->assertSee('admin.login');
    }

    public function test_old_activity_is_pruned(): void
    {
        $admin = $this->staff('admin');
        $old = StaffActivity::query()->create(['user_id' => $admin->id, 'type' => 'page']);
        $old->forceFill(['created_at' => now()->subDays(StaffActivity::KEEP_DAYS + 1)])->save();
        $recent = StaffActivity::query()->create(['user_id' => $admin->id, 'type' => 'page']);

        Artisan::call('model:prune', ['--model' => [StaffActivity::class]]);

        $this->assertModelMissing($old);
        $this->assertModelExists($recent);
    }
}
