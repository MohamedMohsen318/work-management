<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admins_can_open_the_users_page(): void
    {
        foreach ([null, 'projectManager', 'stakeholder'] as $state) {
            $this->actingAs($this->makeUser($state))->get(route('users.index'))->assertForbidden();
        }

        $this->actingAs($this->makeUser('admin'))->get(route('users.index'))->assertOk();
    }

    public function test_admin_changes_a_role_and_the_change_is_audited(): void
    {
        $admin = $this->signIn('admin');
        $target = $this->makeUser();

        $this->patch(route('users.update', $target), ['role' => 'project_manager', 'team_id' => $target->team_id, 'is_active' => '1'])->assertSessionHasNoErrors();

        $this->assertSame(UserRole::ProjectManager, $target->fresh()->role);
        $this->assertDatabaseHas('activity_logs', ['subject_id' => $target->id, 'subject_type' => 'user', 'event' => 'role_changed', 'causer_id' => $admin->id]);
    }

    public function test_admin_cannot_edit_their_own_account(): void
    {
        $admin = $this->signIn('admin');

        $this->patch(route('users.update', $admin), ['role' => 'stakeholder'])->assertForbidden();
        $this->assertSame(UserRole::Admin, $admin->fresh()->role);
    }

    public function test_the_last_active_admin_can_never_be_demoted_or_deactivated(): void
    {
        $this->signIn('admin');
        $lastOther = $this->makeUser('admin');
        // make the signed-in admin the only *other* admin: deactivate nobody; now try to demote the only remaining one
        User::query()->whereKeyNot($lastOther->id)->where('role', 'admin')->update(['is_active' => false]);

        $this->actingAs($this->makeUser('admin', attributes: ['is_active' => true]));
        User::query()->where('role', 'admin')->whereKeyNot($lastOther->id)->update(['is_active' => false]);

        $this->patch(route('users.update', $lastOther), ['role' => 'team_member', 'is_active' => '1'])->assertSessionHas('error');
        $this->assertSame(UserRole::Admin, $lastOther->fresh()->role);

        $this->patch(route('users.update', $lastOther), ['role' => 'admin', 'is_active' => '0'])->assertSessionHas('error');
        $this->assertTrue($lastOther->fresh()->is_active);
    }

    public function test_a_deactivated_user_loses_access_immediately(): void
    {
        $this->signIn('admin');
        $target = $this->makeUser();

        $this->patch(route('users.update', $target), ['role' => 'team_member', 'is_active' => '0'])->assertSessionHasNoErrors();

        $this->actingAs($target->fresh())->get(route('overview'))->assertRedirect(route('login'));
    }

    public function test_profile_update_changes_language_and_password(): void
    {
        $user = $this->signIn();

        $this->patch(route('profile.update'), ['name' => 'New Name', 'locale' => 'ar', 'notify_by_email' => '0'])->assertSessionHasNoErrors();
        $user->refresh();
        $this->assertSame('New Name', $user->name);
        $this->assertSame('ar', $user->locale);
        $this->assertFalse($user->notify_by_email);

        $this->patch(route('profile.update'), ['name' => 'New Name', 'locale' => 'ar', 'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass'])
            ->assertSessionHasErrors('current_password');

        $this->patch(route('profile.update'), ['name' => 'New Name', 'locale' => 'en', 'current_password' => 'password', 'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass'])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('brand-new-pass', $user->fresh()->password));
    }
}
