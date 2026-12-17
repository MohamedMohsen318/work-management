<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\NotificationType;
use App\Enums\UserRole;
use App\Models\Comment;
use App\Models\ReportExport;
use App\Models\Task;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Models\UserNotification;
use App\Support\DemoGuest;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class DemoGuestAccessTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Visitor-Demo-Pass-1';

    private User $guest;

    private Ticket $followed;

    private Ticket $hidden;

    protected function setUp(): void
    {
        parent::setUp();

        $team = Team::factory()->create();

        $this->hidden = Ticket::factory()->create(['title' => 'Hidden ticket of another team']);
        $this->followed = Ticket::factory()->create(['team_id' => $team->id, 'title' => 'Followed ticket for the visitor']);

        $this->guest = User::factory()->stakeholder()->create([
            'email' => DemoGuest::email(),
            'team_id' => $team->id,
            'password' => self::PASSWORD,
            'locale' => 'en',
        ]);
        $this->followed->followers()->attach($this->guest->id);
    }

    private function member(): User
    {
        return User::factory()->create(['team_id' => $this->guest->team_id]);
    }

    // ------------------------------------------------------------ who is the guest

    public function test_the_guest_is_recognised_by_its_address_only(): void
    {
        $this->assertTrue(DemoGuest::is($this->guest));
        $this->assertTrue(DemoGuest::isEmail('  '.strtoupper(DemoGuest::email()).' '));
        $this->assertFalse(DemoGuest::is(User::factory()->stakeholder()->create()));
        $this->assertFalse(DemoGuest::is(null));
        $this->assertFalse(DemoGuest::isEmail(null));
    }

    public function test_the_guest_can_sign_in_with_its_own_password(): void
    {
        $this->post(route('login.store'), ['email' => DemoGuest::email(), 'password' => self::PASSWORD])
            ->assertRedirect(route('overview'));

        $this->assertAuthenticatedAs($this->guest);
    }

    // ------------------------------------------------------------ nothing can be written

    public function test_every_change_is_refused_and_nothing_is_written(): void
    {
        $other = $this->member();
        $counts = fn (): array => [Ticket::count(), Task::count(), Comment::count(), User::count()];
        $before = $counts();

        $this->actingAs($this->guest);

        $attempts = [
            ['post', route('tickets.store'), ['title' => 'New ticket']],
            ['patch', route('tickets.update', $this->followed), ['title' => 'Changed title']],
            ['delete', route('tickets.destroy', $this->followed), []],
            ['post', route('tickets.comments.store', $this->followed), ['body' => 'A comment']],
            ['post', route('tickets.follow', $this->followed), []],
            ['delete', route('tickets.unfollow', $this->followed), []],
            ['post', route('tickets.share', $this->followed), []],
            ['post', route('tasks.store'), ['title' => 'New task']],
            ['post', route('sprints.store'), ['name' => 'New sprint']],
            ['post', route('backlog.move'), []],
            ['post', route('notifications.read-all'), []],
            ['patch', route('users.update', $other), ['role' => 'admin']],
            ['post', route('admin.clients.store'), ['name' => 'X', 'username' => 'x.x', 'email' => 'x@example.test', 'password' => 'Str0ng-Passw0rd!', 'password_confirmation' => 'Str0ng-Passw0rd!']],
            ['patch', route('profile.update'), ['name' => 'Hacked', 'locale' => 'en', 'password' => 'Another-Pass-9x', 'password_confirmation' => 'Another-Pass-9x']],
        ];

        foreach ($attempts as [$method, $uri, $data]) {
            $this->{$method}($uri, $data)->assertForbidden();
        }

        $this->assertSame($before, $counts());
        $this->assertModelExists($this->followed);
        $this->assertSame('Followed ticket for the visitor', $this->followed->fresh()->title);
        $this->assertSame(UserRole::TeamMember, $other->fresh()->role);
    }

    public function test_the_account_itself_cannot_be_changed(): void
    {
        $before = $this->guest->only(['name', 'email', 'username', 'role', 'locale']);

        $this->actingAs($this->guest)->patch(route('profile.update'), [
            'name' => 'Hacked',
            'email' => 'hacked@example.test',
            'locale' => 'ar',
            'password' => 'Another-Pass-9x',
            'password_confirmation' => 'Another-Pass-9x',
        ])->assertForbidden();

        $fresh = $this->guest->fresh();
        $this->assertSame($before, $fresh->only(['name', 'email', 'username', 'role', 'locale']));
        $this->assertTrue(Hash::check(self::PASSWORD, $fresh->password));
    }

    public function test_the_rule_follows_the_identity_not_the_role(): void
    {
        // even if the visitor were an admin, it still cannot write; reading stays open
        $this->guest->forceFill(['role' => UserRole::Admin])->save();
        $other = $this->member();

        $this->actingAs($this->guest);

        $this->get(route('users.index'))->assertOk();
        $this->patch(route('users.update', $other), ['role' => 'admin'])->assertForbidden();
        $this->post(route('tickets.store'), ['title' => 'New ticket'])->assertForbidden();
        $this->post(route('sprints.store'), ['name' => 'New sprint'])->assertForbidden();

        $this->assertSame(UserRole::TeamMember, $other->fresh()->role);
    }

    public function test_reads_that_would_write_a_row_are_refused_too(): void
    {
        $notification = UserNotification::query()->create([
            'user_id' => $this->guest->id,
            'type' => NotificationType::Assigned,
            'title' => 'Assigned',
            'body' => 'Body',
            'data' => ['reference' => 'TKT-1', 'ref_title' => 'T', 'url' => route('overview')],
        ]);

        $this->actingAs($this->guest);

        $this->get(route('notifications.show', $notification))->assertForbidden();
        $this->assertNull($notification->fresh()->read_at);

        $this->get(route('reports.tickets.export.file', 'pdf'))->assertForbidden();
        $this->get(route('reports.achievement.export', [$this->guest, 'xlsx']))->assertForbidden();
        $this->assertSame(0, ReportExport::query()->count());
    }

    // ------------------------------------------------------------ what stays allowed

    public function test_reading_inside_its_scope_works(): void
    {
        $this->actingAs($this->guest);

        $this->get(route('overview'))->assertOk();
        $this->get(route('profile.edit'))->assertOk();
        $this->get(route('notifications.index'))->assertOk();
        $this->get(route('tickets.index'))->assertOk()
            ->assertSee('Followed ticket for the visitor')
            ->assertDontSee('Hidden ticket of another team');
        $this->get(route('tickets.show', $this->followed))->assertOk()->assertSee('Followed ticket for the visitor');
    }

    public function test_signing_out_is_allowed(): void
    {
        $this->actingAs($this->guest)->post(route('logout'))->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_the_language_can_be_switched_without_writing_the_account(): void
    {
        $this->actingAs($this->guest)->from(route('overview'))->post(route('locale.update', 'ar'))
            ->assertRedirect(route('overview'))
            ->assertSessionHas('locale', 'ar');

        $this->assertSame('en', $this->guest->fresh()->locale);

        $this->withSession(['locale' => 'ar'])->get(route('overview'))->assertHeader('Content-Language', 'ar');
    }

    public function test_an_unknown_language_is_not_found(): void
    {
        $this->actingAs($this->guest)->post(route('locale.update', 'xx'))->assertNotFound();
    }

    // ------------------------------------------------------------ outside its scope

    public function test_the_guest_cannot_reach_data_or_pages_outside_its_scope(): void
    {
        $this->actingAs($this->guest);

        $this->get(route('tickets.show', $this->hidden))->assertStatus(404);

        foreach ([route('tasks.index'), route('sprints.index'), route('users.index'), route('admin.clients.create'), route('components.index')] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    // ------------------------------------------------------------ password reset is no way around it

    public function test_the_password_reset_cannot_be_used_on_the_guest(): void
    {
        Notification::fake();

        $this->post(route('password.email'), ['email' => DemoGuest::email()])
            ->assertSessionHas('status', __('passwords.sent'));
        Notification::assertNothingSent();

        $token = Password::createToken($this->guest);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => DemoGuest::email(),
            'password' => 'Another-Pass-9x',
            'password_confirmation' => 'Another-Pass-9x',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check(self::PASSWORD, $this->guest->fresh()->password));
    }

    // ------------------------------------------------------------ everybody else is untouched

    public function test_other_accounts_keep_every_ability(): void
    {
        $member = $this->member();

        $this->actingAs($member)->patch(route('profile.update'), ['name' => 'Renamed Member', 'locale' => 'en'])
            ->assertRedirect(route('profile.edit'));
        $this->assertSame('Renamed Member', $member->fresh()->name);

        $this->from(route('overview'))->post(route('locale.update', 'ar'))->assertRedirect(route('overview'));
        $this->assertSame('ar', $member->fresh()->locale);

        $client = User::factory()->stakeholder()->create();
        $this->actingAs($client)->patch(route('profile.update'), ['name' => 'Renamed Client', 'locale' => 'en'])
            ->assertRedirect(route('profile.edit'));
        $this->assertSame('Renamed Client', $client->fresh()->name);
    }

    public function test_other_accounts_can_still_reset_their_password(): void
    {
        Notification::fake();
        $member = $this->member();

        $this->post(route('password.email'), ['email' => $member->email])->assertSessionHas('status');

        Notification::assertSentTo($member, ResetPassword::class);
    }

    public function test_other_accounts_still_mark_a_notification_as_read(): void
    {
        $member = $this->member();
        $notification = UserNotification::query()->create([
            'user_id' => $member->id,
            'type' => NotificationType::Assigned,
            'title' => 'Assigned',
            'body' => 'Body',
            'data' => ['reference' => 'TKT-1', 'ref_title' => 'T', 'url' => route('overview')],
        ]);

        $this->actingAs($member)->get(route('notifications.show', $notification))->assertOk();

        $this->assertNotNull($notification->fresh()->read_at);
    }
}
