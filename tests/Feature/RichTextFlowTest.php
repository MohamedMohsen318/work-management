<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TicketCategory;
use App\Models\Task;
use App\Models\Team;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Descriptions are sanitised on every write path and printed only through <x-rich-text>. */
class RichTextFlowTest extends TestCase
{
    use RefreshDatabase;

    private const HOSTILE = '<p>Hello <strong>world</strong></p><script>alert(1)</script><img src=x onerror=alert(1)>'
        .'<iframe src="https://evil.example"></iframe><style>p{color:red}</style>'
        .'<p><a href="javascript:alert(1)">bad</a> and <a href="https://ok.example">good</a></p>';

    /** @return array<string, mixed> */
    private function ticketPayload(array $overrides = []): array
    {
        return $overrides + [
            'title' => 'Orders not syncing',
            'description' => '<p>Orders are missing.</p>',
            'team_id' => auth()->user()->team_id,
            'category' => TicketCategory::Bug->value,
            'priority' => 'high',
            'due_date' => now()->addDays(2)->toDateString(),
            // the assignee has to be of the ticket's team AND of its kind, so an operations team gets an operations member
            'assignee_ids' => [$this->makeUser('operationsMember', team: auth()->user()->team)->id],
        ];
    }

    /** The team that may create a ticket: intake is an operations function in the five-role model. */
    private function operationsTeam(): Team
    {
        return Team::factory()->operations()->create();
    }

    private function assertClean(?string $html): void
    {
        foreach (['<script', 'alert(1)', 'onerror', '<iframe', 'evil.example', '<style', 'color:red', 'javascript:', '<img'] as $bad) {
            $this->assertStringNotContainsString($bad, (string) $html);
        }
    }

    // ------------------------------------------------------------------ tickets

    public function test_creating_a_ticket_sanitises_the_description_and_the_page_shows_the_clean_version(): void
    {
        $this->signIn('operationsMember', team: $this->operationsTeam());

        $this->post(route('tickets.store'), $this->ticketPayload(['description' => self::HOSTILE]))->assertSessionHasNoErrors();

        $ticket = Ticket::query()->firstOrFail();
        $this->assertClean($ticket->description);
        $this->assertStringContainsString('<strong>world</strong>', $ticket->description);
        $this->assertStringContainsString('href="https://ok.example"', $ticket->description);

        $this->get(route('tickets.show', $ticket))->assertOk()
            ->assertSee('<strong>world</strong>', false)
            ->assertDontSee('<script>alert(1)', false)
            ->assertDontSee('onerror=alert', false)
            ->assertDontSee('javascript:alert', false);
    }

    public function test_an_empty_editor_fails_the_required_rule(): void
    {
        $this->signIn('operationsMember', team: $this->operationsTeam());

        foreach (['<p></p>', '<p><br></p>', '   ', '<p>&nbsp;</p>', '<script>alert(1)</script>'] as $empty) {
            $this->post(route('tickets.store'), $this->ticketPayload(['description' => $empty]))->assertSessionHasErrors('description');
        }

        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_the_length_limit_applies_to_the_clean_html(): void
    {
        $this->signIn('operationsMember', team: $this->operationsTeam());

        $this->post(route('tickets.store'), $this->ticketPayload(['description' => '<p>'.str_repeat('a', 20001).'</p>']))->assertSessionHasErrors('description');
        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_plain_text_sent_without_the_editor_is_stored_as_paragraphs(): void
    {
        $this->signIn('operationsMember', team: $this->operationsTeam());

        $this->post(route('tickets.store'), $this->ticketPayload(['description' => "Line one\nLine two"]))->assertSessionHasNoErrors();

        $this->assertSame('<p>Line one<br>Line two</p>', Ticket::query()->firstOrFail()->description);
    }

    public function test_symbols_stay_searchable_after_sanitising(): void
    {
        $this->signIn('operationsMember', team: $this->operationsTeam());

        $this->post(route('tickets.store'), $this->ticketPayload(['description' => '<p>Contact john@example.test about a=b</p>']))->assertSessionHasNoErrors();

        $this->assertStringContainsString('john@example.test', Ticket::query()->firstOrFail()->description);
        $this->get(route('search', ['q' => 'john@example.test']))->assertOk()->assertSee('Orders not syncing');
    }

    public function test_updating_a_ticket_sanitises_the_description(): void
    {
        $this->signIn('admin');
        $ticket = Ticket::factory()->create();

        $this->put(route('tickets.update', $ticket), ['description' => self::HOSTILE])->assertSessionHasNoErrors();

        $this->assertClean($ticket->refresh()->description);
        $this->assertStringContainsString('<strong>world</strong>', $ticket->description);
    }

    public function test_updating_a_ticket_with_an_empty_editor_is_rejected_and_keeps_the_old_text(): void
    {
        $this->signIn('admin');
        $ticket = Ticket::factory()->create(['description' => '<p>Keep me</p>']);

        $this->put(route('tickets.update', $ticket), ['description' => '<p></p>'])->assertSessionHasErrors('description');

        $this->assertSame('<p>Keep me</p>', $ticket->refresh()->description);
    }

    public function test_updating_other_fields_leaves_a_legacy_plain_text_description_alone(): void
    {
        $this->signIn('admin');
        $ticket = Ticket::factory()->create(['description' => "Plain\nlegacy"]);

        $this->put(route('tickets.update', $ticket), ['priority' => 'critical'])->assertSessionHasNoErrors();

        $this->assertSame("Plain\nlegacy", $ticket->refresh()->description);
    }

    // -------------------------------------------------------------------- tasks

    public function test_creating_a_task_sanitises_the_description(): void
    {
        $team = Team::factory()->create();
        $this->signIn('projectManager', team: $team);

        $this->post(route('tasks.store'), ['title' => 'Audit', 'priority' => 'high', 'team_id' => $team->id, 'description' => self::HOSTILE])
            ->assertSessionHasNoErrors();

        $task = Task::query()->firstOrFail();
        $this->assertClean($task->description);
        $this->assertStringContainsString('<strong>world</strong>', $task->description);
    }

    public function test_an_empty_task_description_is_stored_as_null(): void
    {
        $team = Team::factory()->create();
        $this->signIn('projectManager', team: $team);

        $this->post(route('tasks.store'), ['title' => 'Audit', 'priority' => 'high', 'team_id' => $team->id, 'description' => '<p><br></p>'])
            ->assertSessionHasNoErrors();

        $this->assertNull(Task::query()->firstOrFail()->description);
    }

    public function test_updating_a_task_sanitises_the_description_even_though_no_form_sends_it(): void
    {
        $this->signIn('admin');
        $task = Task::factory()->create();

        $this->put(route('tasks.update', $task), ['description' => self::HOSTILE])->assertSessionHasNoErrors();
        $this->assertClean($task->refresh()->description);

        $this->put(route('tasks.update', $task), ['description' => '<p></p>'])->assertSessionHasNoErrors();
        $this->assertNull($task->refresh()->description);
    }

    // ------------------------------------------------------------------ display

    public function test_pages_sanitise_again_when_rendering_so_bad_rows_cannot_reach_the_browser(): void
    {
        $user = $this->signIn('operationsMember', team: $this->operationsTeam());
        $bad = '<p>safe</p><script>alert(1)</script><img src=x onerror=alert(1)>';
        $ticket = Ticket::factory()->create(['description' => $bad]);
        $task = Task::factory()->create(['description' => $bad, 'team_id' => $user->team_id]);

        foreach ([route('tickets.show', $ticket), route('tasks.show', $task)] as $url) {
            $this->get($url)->assertOk()->assertSee('<p>safe</p>', false)->assertDontSee('<script>alert(1)', false)->assertDontSee('onerror=alert', false);
        }
    }

    public function test_legacy_plain_text_rows_keep_their_line_breaks(): void
    {
        $user = $this->signIn('operationsMember', team: $this->operationsTeam());
        $ticket = Ticket::factory()->create(['description' => "one\ntwo"]);
        $task = Task::factory()->create(['description' => null, 'team_id' => $user->team_id]);

        $this->get(route('tickets.show', $ticket))->assertOk()->assertSee('<p>one<br>two</p>', false);
        $this->get(route('tasks.show', $task))->assertOk()->assertSee('—');
    }

    public function test_no_view_prints_a_description_unescaped_outside_the_component(): void
    {
        $offenders = [];
        $renderers = [];

        foreach (File::allFiles(resource_path('views')) as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            $source = $file->getContents();
            $name = str_replace('\\', '/', $file->getRelativePathname());

            if (preg_match_all('/\{!!.*?!!\}/s', $source, $matches)) {
                foreach ($matches[0] as $echo) {
                    if (stripos($echo, 'description') !== false) {
                        $offenders[] = "$name: $echo";
                    }
                }
            }

            if (str_contains($source, 'RichText::render(')) {
                $renderers[] = $name;
            }
        }

        $this->assertSame([], $offenders);
        $this->assertSame(['components/rich-text.blade.php'], $renderers);
        $this->assertStringContainsString('RichText::render(', (string) file_get_contents(app_path('View/Components/RichEditor.php')));
    }

    // ------------------------------------------------------------------- editor

    public function test_the_forms_mount_the_editor_on_the_description_field(): void
    {
        $this->signIn('admin');
        $ticket = Ticket::factory()->create(['description' => '<p>Hi <strong>x</strong></p>']);

        foreach ([route('tickets.create'), route('tasks.create'), route('tickets.show', $ticket)] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('data-rich-editor', false)->assertSee('name="description"', false)->assertSee('data-cmd="bold"', false);
        }

        // The edit modal is prefilled with the stored HTML (escaped inside the textarea).
        $this->get(route('tickets.show', $ticket))->assertSee('&lt;p&gt;Hi &lt;strong&gt;x&lt;/strong&gt;&lt;/p&gt;', false);
    }

    public function test_a_failed_submit_keeps_what_was_typed_in_the_editor(): void
    {
        $this->signIn('operationsMember', team: $this->operationsTeam());

        $this->from(route('tickets.create'))->post(route('tickets.store'), $this->ticketPayload(['title' => '', 'description' => '<p>Typed <em>text</em></p>']))
            ->assertSessionHasErrors('title');

        $this->get(route('tickets.create'))->assertSee('&lt;p&gt;Typed &lt;em&gt;text&lt;/em&gt;&lt;/p&gt;', false);
    }

    public function test_the_toolbar_is_translated_and_the_page_stays_rtl_in_arabic(): void
    {
        $this->signIn('operationsMember', team: $this->operationsTeam())->update(['locale' => 'ar']);

        $this->get(route('tickets.create'))->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee(__('editor.bold', [], 'ar'))
            ->assertSee(__('editor.link', [], 'ar'));
    }

    public function test_editor_translations_exist_in_both_languages(): void
    {
        $en = require lang_path('en/editor.php');
        $ar = require lang_path('ar/editor.php');

        $this->assertSame(array_keys($en), array_keys($ar));
        $this->assertNotContains('', $en);
        $this->assertNotContains('', $ar);
    }
}
