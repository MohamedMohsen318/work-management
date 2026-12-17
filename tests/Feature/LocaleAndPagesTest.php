<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Sprint;
use App\Models\Task;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\UserNotification;
use App\Support\DemoGuest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocaleAndPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_switching_language_persists_for_guests_and_users(): void
    {
        $this->post(route('locale.update', 'ar'))->assertRedirect();
        $this->get(route('login'))->assertOk()->assertSee('dir="rtl"', false)->assertSeeText('تسجيل الدخول');

        $user = $this->signIn();
        $this->post(route('locale.update', 'ar'));
        $this->assertSame('ar', $user->fresh()->locale);
    }

    public function test_the_demo_visitor_switches_language_through_the_same_path_and_stays_read_only(): void
    {
        $guest = $this->makeUser('outsider', attributes: ['email' => DemoGuest::email(), 'locale' => 'en']);

        $this->actingAs($guest)->from(route('overview'))->post(route('locale.update', 'ar'))
            ->assertRedirect(route('overview'))
            ->assertSessionHas('locale', 'ar');

        $this->assertSame('en', $guest->fresh()->locale);
        $this->patch(route('profile.update'), ['name' => 'Changed', 'locale' => 'ar'])->assertForbidden();
    }

    public function test_an_unknown_locale_is_a_404(): void
    {
        $this->post(route('locale.update', 'xx'))->assertNotFound();
    }

    public function test_the_ui_is_left_to_right_in_english(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('dir="ltr"', false)->assertSee('lang="en"', false);
    }

    public function test_every_page_renders_in_both_languages(): void
    {
        $team = Team::factory()->create();
        $user = $this->makeUser('admin', $team);
        $sprint = Sprint::factory()->active()->create(['team_id' => $team->id, 'created_by' => $user->id]);
        $task = Task::factory()->create(['team_id' => $team->id, 'sprint_id' => $sprint->id, 'created_by' => $user->id]);
        $ticket = Ticket::factory()->create(['team_id' => $team->id, 'created_by' => $user->id]);
        $notification = UserNotification::query()->create(['user_id' => $user->id, 'type' => 'assigned', 'title' => 't', 'body' => 'b', 'data' => ['subject_type' => 'ticket', 'subject_id' => $ticket->id, 'reference' => $ticket->reference]]);

        foreach (['en', 'ar'] as $locale) {
            $user->update(['locale' => $locale]);
            $this->actingAs($user->fresh());

            foreach ([
                route('overview'), route('tickets.index'), route('tickets.create'), route('tickets.show', $ticket),
                route('tasks.index'), route('tasks.create'), route('tasks.show', $task), route('backlog.index'),
                route('sprints.index'), route('sprints.create'), route('sprints.show', $sprint), route('sprints.edit', $sprint),
                route('reports.tickets'), route('reports.tasks'), route('reports.sprints'),
                route('notifications.index'), route('notifications.show', $notification), route('profile.edit'), route('users.index'),
            ] as $url) {
                $response = $this->get($url);
                $this->assertSame(200, $response->getStatusCode(), "[$locale] $url");
                $response->assertSee('dir="'.($locale === 'ar' ? 'rtl' : 'ltr').'"', false);
            }
        }
    }

    public function test_error_pages_are_translated_and_do_not_leak_details(): void
    {
        $this->signIn();

        $this->get('/does-not-exist')->assertNotFound()->assertSeeText('Page not found');

        // intake belongs to the owner and the two operations roles (paper 3.3); a technical member is the refused one
        $this->actingAs($this->makeUser(null, attributes: ['locale' => 'ar']))->get(route('tickets.create'))->assertForbidden();
        $this->get('/does-not-exist')->assertNotFound()->assertSeeText('الصفحة غير موجودة');
    }

    public function test_health_endpoint_is_public(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_responses_carry_a_request_id_for_log_correlation(): void
    {
        $response = $this->get(route('login'));

        $this->assertNotEmpty($response->headers->get('X-Request-Id'));
        $this->assertSame('custom-id', $this->withHeader('X-Request-Id', 'custom-id')->get(route('login'))->headers->get('X-Request-Id'));
    }
}
