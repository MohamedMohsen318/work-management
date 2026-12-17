<?php

declare(strict_types=1);

namespace Tests\Feature\Phase7;

use App\Enums\ResolutionResult;
use App\Enums\TicketActivityAction;
use App\Enums\TicketStatus;
use App\Mail\TicketResolvedMail;
use App\Models\Company;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\TicketComment;
use App\Models\User;
use App\Services\TicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * The resolution mail (phase 7, paper 4.4.3): one mail per resolution to the company's contact address, in the
 * application's language, holding the company name, the ticket reference, the result and the customer-visible
 * summary, and nothing internal.
 */
class TicketResolvedMailTest extends TestCase
{
    use RefreshDatabase;

    private Team $operations;

    private User $owner;

    private User $staff;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->operations = Team::factory()->operations()->create();
        $this->owner = $this->makeUser('owner', $this->operations);
        $this->staff = $this->makeUser('operationsMember', $this->operations, ['name' => 'Zainab Staffmember']);
        $this->company = Company::factory()->create(['name' => 'Acme Co', 'contact_email' => 'contact@acme.test']);
    }

    /** @param array<string, mixed> $attributes */
    private function ticket(array $attributes = []): Ticket
    {
        return Ticket::factory()->create($attributes + [
            'team_id' => $this->operations->id,
            'company_id' => $this->company->id,
            'created_by' => $this->staff->id,
            'status' => TicketStatus::Open,
        ]);
    }

    private function resolve(Ticket $ticket, string $summary = 'The queue was restarted and the printer works again.'): Ticket
    {
        return app(TicketService::class)->resolve($ticket, ResolutionResult::Fixed, $summary, $this->owner);
    }

    public function test_one_mail_per_resolution_to_the_company_contact_address(): void
    {
        $ticket = $this->ticket();

        $this->resolve($ticket);

        Mail::assertQueued(TicketResolvedMail::class, 1);
        Mail::assertQueued(TicketResolvedMail::class, fn (TicketResolvedMail $mail): bool => $mail->hasTo('contact@acme.test')
            && $mail->reference === $ticket->reference
            && $mail->companyName === 'Acme Co');
    }

    public function test_the_body_carries_the_result_and_the_summary_and_no_staff_name_comment_or_internal_link(): void
    {
        $ticket = $this->ticket();

        TicketComment::factory()->create([
            'ticket_id' => $ticket->id,
            'author_id' => $this->staff->id,
            'visibility' => 'internal',
            'body' => 'Internal note zebra: the customer is on the phone about billing.',
        ]);

        $this->resolve($ticket, 'The queue was restarted and the printer works again.');

        $html = '';
        Mail::assertQueued(TicketResolvedMail::class, function (TicketResolvedMail $mail) use (&$html): bool {
            $html = $mail->render();

            return true;
        });

        $this->assertStringContainsString($ticket->reference, $html);
        $this->assertStringContainsString('Acme Co', $html);
        $this->assertStringContainsString(ResolutionResult::Fixed->label(), $html);
        $this->assertStringContainsString('The queue was restarted', $html);

        $this->assertStringNotContainsString('Zainab Staffmember', $html);
        $this->assertStringNotContainsString('Internal note zebra', $html);
        $this->assertStringNotContainsString(route('tickets.show', $ticket), $html);
        $this->assertStringNotContainsString('/tickets/', $html);
    }

    public function test_the_mail_is_written_in_the_application_language_and_both_templates_exist(): void
    {
        $this->assertFileExists(resource_path('views/mail/ticket-resolved-ar.blade.php'));
        $this->assertFileExists(resource_path('views/mail/ticket-resolved-en.blade.php'));

        app()->setLocale('ar');
        $ticket = $this->ticket();
        $this->resolve($ticket);

        Mail::assertQueued(TicketResolvedMail::class, function (TicketResolvedMail $mail): bool {
            return $mail->language === 'ar' && str_contains($mail->render(), 'مرحبًا');
        });

        app()->setLocale('en');
        $second = $this->ticket();
        $this->resolve($second);

        Mail::assertQueued(TicketResolvedMail::class, fn (TicketResolvedMail $mail): bool => $mail->language === 'en'
            && str_contains($mail->render(), 'Hello Acme Co'));
    }

    public function test_a_general_ticket_sends_no_mail_and_records_the_skip(): void
    {
        $ticket = $this->ticket(['company_id' => null]);

        $this->resolve($ticket);

        Mail::assertNothingQueued();

        $row = TicketActivity::query()->where('ticket_id', $ticket->id)
            ->where('action', TicketActivityAction::CustomerNotified->value)->first();

        $this->assertNotNull($row);
        $this->assertSame('skipped_no_company', $row->meta['outcome']);
    }

    public function test_a_company_without_an_address_sends_no_mail_and_records_the_skip(): void
    {
        $this->company->forceFill(['contact_email' => null])->save();
        $ticket = $this->ticket();

        $this->resolve($ticket);

        Mail::assertNothingQueued();

        $row = TicketActivity::query()->where('ticket_id', $ticket->id)
            ->where('action', TicketActivityAction::CustomerNotified->value)->first();

        $this->assertNotNull($row);
        $this->assertSame('skipped_no_address', $row->meta['outcome']);
    }

    public function test_an_obviously_invalid_address_is_a_recorded_skip(): void
    {
        $this->company->forceFill(['contact_email' => 'not-an-address'])->save();
        $ticket = $this->ticket();

        $this->resolve($ticket);

        Mail::assertNothingQueued();
        $this->assertSame(1, TicketActivity::query()->where('ticket_id', $ticket->id)
            ->where('action', TicketActivityAction::CustomerNotified->value)->count());
    }

    public function test_a_successful_send_records_the_outcome_on_the_ticket(): void
    {
        $ticket = $this->ticket();

        $this->resolve($ticket);

        $row = TicketActivity::query()->where('ticket_id', $ticket->id)
            ->where('action', TicketActivityAction::CustomerNotified->value)->first();

        $this->assertSame('queued', $row->meta['outcome']);
        $this->assertSame('contact@acme.test', $row->meta['to']);
    }
}
