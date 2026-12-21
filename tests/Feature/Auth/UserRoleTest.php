<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserRoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_user_is_a_member(): void
    {
        $user = User::factory()->create();

        $this->assertSame(Role::Member, $user->role);
    }

    public function test_the_owner_state_sets_the_owner_role(): void
    {
        $user = User::factory()->owner()->create();

        $this->assertSame(Role::Owner, $user->role);
    }

    public function test_each_role_has_a_label(): void
    {
        $this->assertSame(__('roles.owner'), Role::Owner->label());
        $this->assertSame(__('roles.manager'), Role::Manager->label());
        $this->assertSame(__('roles.member'), Role::Member->label());
    }
}
