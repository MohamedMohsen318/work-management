<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Priority;
use App\Enums\ResolutionResult;
use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Models\Company;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use App\Services\AttachmentService;
use App\Services\ReminderService;
use App\Services\TicketCommentService;
use App\Services\TicketService;
use Illuminate\Database\Seeder;
use Illuminate\Http\Testing\File;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

class TicketSeeder extends Seeder
{
    public function run(TicketService $tickets, TicketCommentService $comments, ReminderService $reminders): void
    {
        Event::fake(); // no notification fan-out while seeding
        Storage::fake(AttachmentService::DISK); // seeded attachments are placeholders, keep real storage clean

        $users = User::query()->pluck('id', 'username');
        $user = fn (string $username): User => User::query()->findOrFail($users[$username]);

        $this->jahezTicket($tickets, $comments, $user, $users);
        $this->activeTickets($tickets, $comments, $reminders, $user, $users);
        $this->bulkTickets($users, Company::query()->pluck('id')->all());

        Carbon::setTestNow();
        Ticket::query()->orderBy('id')->get()->each(fn (Ticket $t) => $t->forceFill(['reference' => 'TKT-'.(1000 + $t->id)])->saveQuietly());
    }

    /** A complete, resolved ticket whose history gives: tech 4h, operations 1 day, customer 12h 15m. */
    private function jahezTicket(TicketService $tickets, TicketCommentService $comments, \Closure $user, $users): void
    {
        $t0 = now()->subDays(5)->setTime(10, 20);
        Carbon::setTestNow($t0);

        $ticket = $tickets->create([
            'title' => 'Orders not received from Jahez',
            'description' => 'Orders placed on Jahez are not being received in MMG (no order created, not visible in the Orders module). The issue started around 10:20 AM, and is still ongoing. Multiple partners reported missing orders.',
            'context' => [
                'Channel' => 'Jahez',
                'Impact' => 'Orders not syncing to MMG (orders exist in Jahez, but not in MMG)',
                'Affected partners' => '3 (Burger House, Green Bites, Urban Grill)',
                'First reported' => $t0->format('M j, Y, g:i A').' (by Operations)',
                'Scope' => 'Appears to affect all partners integrated with Jahez, not a single store',
            ],
            'team_id' => Team::query()->where('name', 'Integrations')->value('id'),
            'category' => TicketCategory::Integration,
            'priority' => Priority::High->value,
            'needs_tech' => true,
            'company_id' => Company::query()->where('name', 'Jahez')->value('id'),
            'due_date' => $t0->copy()->addDays(2)->setTime(18, 0),
            'assignee_ids' => [$users['ahmed.alharbi'], $users['sara.khalid'], $users['yousef.nasser']],
            'follower_ids' => [$users['sara.khalid']],
            'links' => ['https://docs.workmangment.test/integrations/jahez', 'https://docs.workmangment.test/runbooks/integration-service'],
        ], $user('noura.ali'), [File::create('jahez_error_log.png', 421), File::create('integration_log_excerpt.txt', 18)]);

        $ahmed = $user('ahmed.alharbi');
        $sara = $user('sara.khalid');

        Carbon::setTestNow($t0->copy()->addHours(2));
        $tickets->changeStatus($ticket, TicketStatus::InProgress, $ahmed);
        $comments->add($ticket, 'Investigating the integration logs. Initial findings show an authentication error with the Jahez API (expired token). @sara.khalid can you check the runbook?', $ahmed);

        Carbon::setTestNow($t0->copy()->addHours(6));
        $tickets->changeStatus($ticket, TicketStatus::WaitingForCustomerResponse, $sara);
        $comments->add($ticket, 'Asked Jahez support to confirm that the new token was issued on their side.', $sara);

        Carbon::setTestNow($t0->copy()->addHours(18)->addMinutes(15));
        $tickets->changeStatus($ticket, TicketStatus::WaitingForOperations, $ahmed);
        $comments->add($ticket, 'Updated the integration token and restarted the service. Orders are now syncing again. Monitoring for 30 minutes.', $sara);

        Carbon::setTestNow($t0->copy()->addHours(40)->addMinutes(15));
        $tickets->resolve($ticket, ResolutionResult::Fixed, 'Restored the Jahez integration by fixing the expired authentication token and restarting the integration service. Orders are now syncing normally, and verification with the affected partners is complete.', $ahmed);
    }

    private function activeTickets(TicketService $tickets, TicketCommentService $comments, ReminderService $reminders, \Closure $user, $users): void
    {
        $platform = Team::query()->where('name', 'Platform Engineering')->value('id');
        $incident = TicketCategory::Incident;

        Carbon::setTestNow(now()->subDays(2));
        $payment = $tickets->create([
            'title' => 'Payment gateway error in production',
            'description' => 'Customers see HTTP 502 during checkout for roughly 5% of payments since the last deploy. Follow up on the pending fix.',
            'team_id' => $platform, 'category' => $incident, 'priority' => Priority::High->value, 'needs_tech' => true,
            'due_date' => now()->addDays(2)->setTime(17, 0),
            'assignee_ids' => [$users['john.smith'], $users['alex.carter'], $users['emma.reyes']],
            'follower_ids' => [$users['david.lee'], $users['priya.sharma']],
        ], $user('david.lee'));

        Carbon::setTestNow(now()->addHours(5));
        $tickets->changeStatus($payment, TicketStatus::InProgress, $user('john.smith'));
        $comments->add($payment, 'Investigating the issue; expected fix by EOD. cc @priya.sharma', $user('alex.carter'));

        Carbon::setTestNow();
        $reminders->create($payment, [$users['emma.reyes']], now()->addDay(), 'Follow up on the pending fix for the payment gateway error.', $user('admin'));

        $rows = [
            ['Production login errors for EU users', 'Platform Engineering', TicketCategory::AccessPermissions, Priority::High, 'john.smith', -1],
            ['API rate limit spikes in reporting service', 'Integrations', TicketCategory::Incident, Priority::High, 'emma.reyes', -3],
            ['Intermittent delays in notification delivery', 'Platform Engineering', TicketCategory::Bug, Priority::Medium, 'maria.chen', 1],
            ['Report export timeout in dashboard', 'Analytics', TicketCategory::Reporting, Priority::High, 'sophia.reed', -4],
            ['Integration sync delay with CRM', 'Integrations', TicketCategory::Integration, Priority::Medium, 'ahmed.alharbi', 2],
        ];

        foreach ($rows as $i => [$title, $team, $category, $priority, $assignee, $dueOffset]) {
            Carbon::setTestNow(now()->subDays(10 - $i));
            $ticket = $tickets->create([
                'title' => $title, 'description' => $title.'. Reported by multiple users; needs triage and a fix.',
                'team_id' => Team::query()->where('name', $team)->value('id'), 'category' => $category,
                'priority' => $priority->value, 'needs_tech' => $i % 2 === 0, 'due_date' => now()->addDays(10 - $i + $dueOffset),
                'assignee_ids' => [$users[$assignee]], 'follower_ids' => [$users['priya.sharma']],
            ], $user('noura.ali'));

            if ($i % 2 === 0) {
                Carbon::setTestNow(now()->addHours(3));
                $tickets->changeStatus($ticket, TicketStatus::InProgress, $user($assignee));
            }
        }

        Carbon::setTestNow();
    }

    /** ~90 historic tickets (last 45 days) with synthetic status histories – feeds the performance report. */
    /** @param list<int> $companyIds */
    private function bulkTickets($users, array $companyIds): void
    {
        mt_srand(42); // deterministic demo data
        $teams = Team::query()->pluck('id');
        $categories = TicketCategory::cases();
        $ids = $users->values();
        $creator = User::query()->where('email', 'noura@workmangment.test')->value('id');

        foreach (range(1, 90) as $i) {
            $created = now()->subDays(mt_rand(0, 44))->subHours(mt_rand(0, 20));
            $resolved = mt_rand(1, 100) <= 72;
            $hoursToResolve = mt_rand(4, 120);
            $resolvedAt = $resolved ? $created->copy()->addHours($hoursToResolve) : null;

            if ($resolvedAt !== null && $resolvedAt->isFuture()) {
                $resolvedAt = null;
                $resolved = false;
            }

            $status = $resolved ? TicketStatus::Resolved : [TicketStatus::Open, TicketStatus::InProgress, TicketStatus::OnHold, TicketStatus::WaitingForCustomerResponse, TicketStatus::WaitingForOperations][mt_rand(0, 4)];

            $ticket = new Ticket([
                'reference' => 'TMP-'.uniqid(),
                'title' => ['Login failures', 'Sync delay', 'Export returns empty file', 'Permissions not applied', 'Dashboard shows stale data', 'Webhook not delivered', 'Wrong totals in report'][mt_rand(0, 6)].' #'.$i,
                'description' => 'Historic ticket generated for demo reports.',
                'team_id' => $teams[mt_rand(0, $teams->count() - 1)],
                'category' => $categories[mt_rand(0, count($categories) - 1)],
                'priority' => [Priority::Critical, Priority::High, Priority::Medium, Priority::Low][mt_rand(0, 3)],
                'status' => $status,
                'needs_tech' => mt_rand(0, 1) === 1,
                'due_date' => $created->copy()->addDays(mt_rand(2, 9)),
                'created_by' => $creator,
                // Seven in ten tickets belong to a company; the rest are general tickets, which is a real case.
                'company_id' => $companyIds !== [] && mt_rand(0, 9) < 7 ? $companyIds[mt_rand(0, count($companyIds) - 1)] : null,
                'resolution_result' => $resolved ? ResolutionResult::Fixed : null,
                'resolution_summary' => $resolved ? 'Resolved after investigation.' : null,
                'resolved_at' => $resolvedAt,
                'resolved_by' => $resolved ? $ids[mt_rand(0, $ids->count() - 1)] : null,
            ]);
            $ticket->created_at = $created;
            $ticket->updated_at = $resolvedAt ?? $created->copy()->addHours(mt_rand(1, 30));
            $ticket->saveQuietly();

            $ticket->assignees()->sync($ids->random(mt_rand(1, 3))->all());
            $ticket->followers()->sync($ids->random(mt_rand(1, 4))->all());

            // Synthetic timeline: open (ops) -> in progress (tech) -> [waiting customer] -> resolved
            $cursor = $created->copy();
            $rows = [['from' => null, 'to' => TicketStatus::Open]];
            $steps = [[TicketStatus::InProgress, mt_rand(1, 6)]];
            if (mt_rand(0, 2) === 0) {
                $steps[] = [TicketStatus::WaitingForCustomerResponse, mt_rand(2, 20)];
                $steps[] = [TicketStatus::InProgress, mt_rand(1, 8)];
            }
            $history = [];
            $previous = TicketStatus::Open;
            $history[] = $this->row($ticket, null, TicketStatus::Open, $cursor);
            foreach ($steps as [$next, $hours]) {
                $cursor = $cursor->copy()->addHours($hours);
                if ($resolvedAt !== null && $cursor->greaterThanOrEqualTo($resolvedAt)) {
                    break;
                }
                if ($cursor->isFuture()) {
                    break;
                }
                $history[] = $this->row($ticket, $previous, $next, $cursor);
                $previous = $next;
            }
            if ($resolvedAt !== null) {
                $history[] = $this->row($ticket, $previous, TicketStatus::Resolved, $resolvedAt);
            }
            TicketActivity::query()->insert($history);
        }
    }

    /**
     * One row of the synthetic timeline: the same row the workflow service writes for a real move (paper 4.5), so the
     * seeded data exercises the same reader the application uses.
     *
     * @return array<string, mixed>
     */
    private function row(Ticket $ticket, ?TicketStatus $from, TicketStatus $to, Carbon $at): array
    {
        return [
            'ticket_id' => $ticket->id,
            'actor_id' => null,
            'action' => 'status_changed',
            'from_status' => $from?->value,
            'to_status' => $to->value,
            'from_workflow_owner' => $from?->workflowOwner()?->value,
            'to_workflow_owner' => $to->workflowOwner()?->value,
            'from_team_id' => null,
            'to_team_id' => null,
            'meta' => json_encode(['from' => $from?->value, 'to' => $to->value], JSON_THROW_ON_ERROR),
            'created_at' => $at,
        ];
    }
}
