<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\ClusterScope;
use App\Enums\ClusterStatus;
use App\Enums\CommentVisibility;
use App\Enums\Priority;
use App\Enums\ResolutionResult;
use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Events\ReminderCreated;
use App\Events\SprintCompleted;
use App\Events\UserAssigned;
use App\Events\UserMentioned;
use App\Events\WorkItemPriorityChanged;
use App\Events\WorkItemStatusChanged;
use App\Models\Company;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\User;
use App\Services\Operations\Work\TaskService;
use App\Services\ReminderService;
use App\Services\Tech\Tickets\IssueClusterService;
use App\Services\Tech\Tickets\TicketCommentService;
use App\Services\Tech\Tickets\TicketService;
use Illuminate\Database\Seeder;
use Illuminate\Http\Testing\File;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

/**
 * The demo tickets: every status the vocabulary has, both comment threads, an attachment on a ticket and on an
 * internal comment, a company cluster with a second occurrence, a system cluster holding two companies, one ticket the
 * owner closed while a task of it was still open (with the reason written down), and ~90 historic tickets that the
 * report pages read.
 *
 * Everything goes through the services, so the demo rows are the rows the application would write: the status
 * machine, the handoff note, the return reason, the reassignment after a handoff, the closure guard and the cluster
 * counters all apply here. A ticket starts in an operations team with an operations assignee, is handed to the
 * technical team that does the work, and comes back the same way.
 *
 * Two rules the seeder keeps:
 *  - no notification leaves it (the six notification events and the queue are faked) and no client link is minted:
 *    a seeded link could never be handed out again, because the database keeps only sha256(token);
 *  - running it twice writes nothing the second time: the first ticket it creates is its own marker.
 */
class TicketSeeder extends Seeder
{
    /** The first ticket this seeder writes. Its presence means the demo dataset is already there. */
    private const MARKER_TITLE = 'Orders not received from Jahez';

    /** The events whose listeners fan out in-app notifications and mail. Everything else (model events) still runs. */
    private const NOTIFICATION_EVENTS = [
        UserAssigned::class,
        UserMentioned::class,
        WorkItemStatusChanged::class,
        WorkItemPriorityChanged::class,
        ReminderCreated::class,
        SprintCompleted::class,
    ];

    public function run(
        TicketService $tickets,
        TicketCommentService $comments,
        ReminderService $reminders,
        TaskService $tasks,
        IssueClusterService $clusters,
    ): void {
        if (Ticket::query()->withTrashed()->where('title', self::MARKER_TITLE)->exists()) {
            $this->command->info('TicketSeeder: the demo tickets are already there; nothing was written.');

            return;
        }

        Event::fake(self::NOTIFICATION_EVENTS);
        Queue::fake();

        $users = User::query()->pluck('id', 'username');
        $user = fn (string $username): User => User::query()->findOrFail($users[$username]);

        try {
            $this->jahezTicket($tickets, $comments, $reminders, $user, $users);
            $this->recurrences($tickets, $clusters, $user, $users);
            $this->statusParade($tickets, $comments, $user, $users);
            $this->closedWithOpenTasks($tickets, $tasks, $user, $users);
            $this->bulkTickets($users, Company::query()->pluck('id')->all());
        } finally {
            Carbon::setTestNow();
        }

        // One reference per ticket, derived from the key the way the observer does it, in one pass at the end.
        Ticket::query()->orderBy('id')->get()
            ->each(fn (Ticket $ticket) => $ticket->forceFill(['reference' => 'TKT-'.(1000 + $ticket->id)])->saveQuietly());
    }

    /**
     * A complete ticket whose history is the whole lifecycle: opened by operations, handed to the technical team with a
     * note, reassigned to the people who do the work, picked up, given a customer update, returned to operations with a
     * reason, and resolved.
     *
     * It carries both comment threads (an internal one with a mention and a file, and a customer one) and two files of
     * its own, so the ticket page shows the timeline, both threads and the attachment list in one place.
     *
     * @param  \Closure(string): User  $user
     * @param  Collection<string, int|string>  $users
     */
    private function jahezTicket(TicketService $tickets, TicketCommentService $comments, ReminderService $reminders, \Closure $user, $users): void
    {
        $t0 = now()->subDays(5)->setTime(10, 20);
        Carbon::setTestNow($t0);

        $support = (int) Team::query()->where('name', 'Support Desk')->value('id');
        $integrations = (int) Team::query()->where('name', 'Integrations')->value('id');

        $ticket = $tickets->create([
            'title' => self::MARKER_TITLE,
            'description' => 'Orders placed on Jahez are not being received in MMG (no order created, not visible in the Orders module). The issue started around 10:20 AM and is still ongoing. Multiple partners reported missing orders.',
            'context' => [
                'Channel' => 'Jahez',
                'Impact' => 'Orders not syncing to MMG (orders exist in Jahez, but not in MMG)',
                'Affected partners' => '3 (Burger House, Green Bites, Urban Grill)',
                'First reported' => $t0->format('M j, Y, g:i A').' (by Operations)',
                'Scope' => 'Appears to affect all partners integrated with Jahez, not a single store',
            ],
            'team_id' => $support,
            'category' => TicketCategory::Integration,
            'priority' => Priority::High->value,
            'needs_tech' => true,
            'company_id' => Company::query()->where('name', 'Jahez')->value('id'),
            'reporter_name' => 'Jahez Support',
            'due_date' => $t0->copy()->addDays(2)->setTime(18, 0),
            'assignee_ids' => [$users['maria.perez']],
            'follower_ids' => [$users['priya.sharma']],
            'links' => ['https://docs.workmangment.test/integrations/jahez', 'https://docs.workmangment.test/runbooks/integration-service'],
        ], $user('noura.ali'), [File::create('jahez_error_log.png', 42), File::create('orders_missing_export.csv', 6)]);

        $ahmed = $user('ahmed.alharbi');
        $sara = $user('sara.khalid');
        $noura = $user('noura.ali');
        $priya = $user('priya.sharma');

        Carbon::setTestNow($t0->copy()->addMinutes(35));
        $comments->add($ticket, 'Reproduced with three partners: the orders arrive on the Jahez side and never reach the Orders module here. The queue depth is in the attached log.', $user('maria.perez'));

        Carbon::setTestNow($t0->copy()->addHours(2));
        $this->handoff($tickets, $ticket, $noura, $integrations, 'Handing off to Integrations: the orders endpoint answers, but our consumer never receives the webhook. Evidence and the partner list are on the ticket.');

        Carbon::setTestNow($t0->copy()->addHours(2)->addMinutes(20));
        $tickets->update($ticket, ['assignee_ids' => [$ahmed->getKey(), $sara->getKey()]], $priya);

        Carbon::setTestNow($t0->copy()->addHours(3));
        $tickets->changeStatus($ticket, TicketStatus::InProgress, $priya);

        Carbon::setTestNow($t0->copy()->addHours(4));
        $comments->add(
            $ticket,
            'The integration token expired on the Jahez side: every webhook call comes back 401. Reissued the token and restarted the consumer. Excerpt of the log attached. @sara.khalid please watch the queue for the next hour.',
            $ahmed,
            CommentVisibility::Internal,
            [File::create('integration_log_excerpt.txt', 18)],
        );

        Carbon::setTestNow($t0->copy()->addHours(6));
        $comments->add(
            $ticket,
            'Update for Jahez: we found the cause (an expired authentication token on the integration) and the technical team has replaced it. Missing orders should start arriving again within 30 minutes. We are monitoring and will confirm once three partners report normal delivery.',
            $noura,
            CommentVisibility::Customer,
        );

        Carbon::setTestNow($t0->copy()->addHours(18)->addMinutes(15));
        $this->returnToOperations($tickets, $ticket, $priya, $support, 'Returning to operations: the token is replaced and the consumer restarted, orders are syncing again. Please confirm with the three affected partners before closing.');

        Carbon::setTestNow($t0->copy()->addHours(19));
        $reminders->create($ticket, [$users['noura.ali']], $t0->copy()->addHours(30), 'Call Jahez support to confirm that the missing orders arrived.', $noura);

        Carbon::setTestNow($t0->copy()->addHours(40)->addMinutes(15));
        $tickets->resolve(
            $ticket,
            ResolutionResult::Fixed,
            'Restored the Jahez integration by replacing the expired authentication token and restarting the integration consumer. Orders are syncing normally again and all three affected partners confirmed delivery.',
            $noura,
        );
    }

    /**
     * The recurrence pair: one company cluster with a second occurrence, and one system cluster that holds the tickets
     * of two different companies. The counters are the service's, not the seeder's.
     *
     * @param  \Closure(string): User  $user
     * @param  Collection<string, int|string>  $users
     */
    private function recurrences(TicketService $tickets, IssueClusterService $clusters, \Closure $user, $users): void
    {
        $jahez = Company::query()->where('name', 'Jahez')->value('id');
        $support = (int) Team::query()->where('name', 'Support Desk')->value('id');
        $noura = $user('noura.ali');

        Carbon::setTestNow(now()->subDays(2)->setTime(9, 5));
        $second = $tickets->create([
            'title' => 'Jahez orders missing again after the token change',
            'description' => 'The same symptom as last week: Jahez orders are not created here. Two partners reported it this morning.',
            'team_id' => $support,
            'category' => TicketCategory::Integration,
            'priority' => Priority::Critical->value,
            'needs_tech' => true,
            'company_id' => $jahez,
            'reporter_name' => 'Jahez Support',
            'due_date' => now()->addDay()->setTime(12, 0),
            'assignee_ids' => [$users['maria.perez']],
            'follower_ids' => [$users['noura.ali']],
        ], $user('maria.perez'));

        $cluster = $clusters->create([
            'title' => 'Jahez orders never reach the orders module',
            'scope' => ClusterScope::Company,
            'company_id' => $jahez,
            'root_cause' => 'The Jahez authentication token expires without notice and nothing watches it.',
            'status' => ClusterStatus::Monitoring,
        ], $noura);

        // The second occurrence is the ticket above; the first one is the resolved ticket of jahezTicket().
        $clusters->attach($second, $cluster, $noura);

        $first = Ticket::query()->where('title', self::MARKER_TITLE)->first();

        if ($first instanceof Ticket) {
            $clusters->attach($first, $cluster, $noura);
        }

        // A system cluster: one defect, several companies, so no company may be named on it.
        $system = $clusters->create([
            'title' => 'Checkout fails after the 14:00 deployment',
            'scope' => ClusterScope::System,
            'root_cause' => 'A shared payment-provider client library changed its timeout handling in the 14:00 release.',
            'status' => ClusterStatus::Open,
        ], $user('priya.sharma'));

        $pairs = [
            ['Acme Co', 'Checkout error 502 for one in twenty payments', 'Dana Smith', -1],
            ['Globex', 'Payment page times out during checkout', 'Omar Saad', -3],
        ];

        foreach ($pairs as [$company, $title, $reporter, $days]) {
            Carbon::setTestNow(now()->addDays($days)->setTime(15, 30));

            $ticket = $tickets->create([
                'title' => $title,
                'description' => 'Customers report that the checkout page fails intermittently since the 14:00 deployment. Reported by '.$reporter.' of '.$company.'.',
                'team_id' => $support,
                'category' => TicketCategory::Incident,
                'priority' => Priority::High->value,
                'needs_tech' => true,
                'company_id' => Company::query()->where('name', $company)->value('id'),
                'due_date' => now()->addDays(2)->setTime(17, 0),
                'assignee_ids' => [$users['maria.perez']],
                'follower_ids' => [$users['priya.sharma']],
            ], $noura);

            $clusters->attach($ticket, $system, $user('priya.sharma'));
        }
    }

    /**
     * One ticket per status the two lifecycles above do not end in, so every status in the vocabulary appears in the
     * demo data: in progress, waiting for technical, waiting for operations, waiting for the customer, on hold,
     * reopened, archived, a general ticket and a draft.
     *
     * @param  \Closure(string): User  $user
     * @param  Collection<string, int|string>  $users
     */
    private function statusParade(TicketService $tickets, TicketCommentService $comments, \Closure $user, $users): void
    {
        $support = (int) Team::query()->where('name', 'Support Desk')->value('id');
        $integrations = (int) Team::query()->where('name', 'Integrations')->value('id');
        $store = (int) Team::query()->where('name', 'Store Operations')->value('id');
        $onboarding = (int) Team::query()->where('name', 'Client Onboarding')->value('id');
        $noura = $user('noura.ali');
        $priya = $user('priya.sharma');

        // in progress: handed over, reassigned and picked up
        Carbon::setTestNow(now()->subDays(3)->setTime(11, 0));
        $inProgress = $tickets->create([
            'title' => 'API rate limit spikes in the reporting service',
            'description' => 'The reporting service answers 429 to one client in five during the morning peak. Reported by Analytics.',
            'team_id' => $support,
            'category' => TicketCategory::Incident,
            'priority' => Priority::High->value,
            'needs_tech' => true,
            'company_id' => Company::query()->where('name', 'Initech Holdings')->value('id'),
            'due_date' => now()->addDays(2)->setTime(16, 0),
            'assignee_ids' => [$users['maria.perez']],
        ], $noura);

        Carbon::setTestNow(now()->subDays(3)->setTime(12, 10));
        $this->handoff($tickets, $inProgress, $noura, $integrations, 'Handing to Platform Engineering: this is the shared rate limiter, not the client.');

        Carbon::setTestNow(now()->subDays(3)->setTime(12, 30));
        $tickets->update($inProgress, ['assignee_ids' => [$users['emma.reyes'], $users['david.lee']]], $priya);

        Carbon::setTestNow(now()->subDays(3)->setTime(13, 40));
        $tickets->changeStatus($inProgress, TicketStatus::InProgress, $priya);

        // waiting for technical: handed over and not picked up yet
        Carbon::setTestNow(now()->subDays(1)->setTime(8, 45));
        $waiting = $tickets->create([
            'title' => 'Integration sync delay with the CRM',
            'description' => 'Contacts changed in the CRM arrive here up to four hours late. Two account managers asked about it.',
            'team_id' => $store,
            'category' => TicketCategory::Integration,
            'priority' => Priority::Medium->value,
            'needs_tech' => true,
            'company_id' => Company::query()->where('name', 'Globex')->value('id'),
            'due_date' => now()->addDays(4),
            'assignee_ids' => [$users['james.lee']],
        ], $user('james.lee'));

        Carbon::setTestNow(now()->subDays(1)->setTime(9, 20));
        $this->handoff($tickets, $waiting, $noura, $integrations, 'The CRM connector belongs to Integrations; the queue depth and the last three syncs are in the ticket.');

        Carbon::setTestNow(now()->subDays(1)->setTime(9, 40));
        $tickets->update($waiting, ['assignee_ids' => [$users['ahmed.alharbi']]], $priya);

        // waiting for operations: worked on and handed back
        Carbon::setTestNow(now()->subDays(6)->setTime(10, 0));
        $returned = $tickets->create([
            'title' => 'Report export times out on the dashboard',
            'description' => 'Exporting the ticket report for a 30-day range times out after 30 seconds. One company reports it daily.',
            'team_id' => $support,
            'category' => TicketCategory::Reporting,
            'priority' => Priority::Medium->value,
            'company_id' => Company::query()->where('name', 'شركة النور للتجارة')->value('id'),
            'due_date' => now()->addDays(3),
            'assignee_ids' => [$users['maria.perez']],
        ], $noura);

        Carbon::setTestNow(now()->subDays(6)->setTime(11, 0));
        $this->handoff($tickets, $returned, $noura, $integrations, 'Handing over: the export query is the slow part, and it lives in Analytics.');

        Carbon::setTestNow(now()->subDays(6)->setTime(11, 20));
        $tickets->update($returned, ['assignee_ids' => [$users['sophia.reed']]], $priya);

        Carbon::setTestNow(now()->subDays(6)->setTime(14, 0));
        $tickets->changeStatus($returned, TicketStatus::InProgress, $priya);

        Carbon::setTestNow(now()->subDays(5)->setTime(9, 30));
        $this->returnToOperations($tickets, $returned, $priya, $support, 'Returning to operations: the export is batched now and answers in 8 seconds. Please ask the company to retry.');

        // waiting for the customer: the answer is with them
        Carbon::setTestNow(now()->subDays(4)->setTime(12, 0));
        $waitingCustomer = $tickets->create([
            'title' => 'Login errors for EU users after the identity provider change',
            'description' => 'Users in the EU cannot sign in since the identity provider change. The account is locked after three attempts.',
            'team_id' => $support,
            'category' => TicketCategory::AccessPermissions,
            'priority' => Priority::High->value,
            'company_id' => Company::query()->where('name', 'Acme Co')->value('id'),
            'reporter_name' => 'Dana Smith',
            'due_date' => now()->addDays(1),
            'assignee_ids' => [$users['maria.perez']],
        ], $noura);

        Carbon::setTestNow(now()->subDays(4)->setTime(13, 0));
        $tickets->changeStatus($waitingCustomer, TicketStatus::WaitingForCustomerResponse, $noura);

        Carbon::setTestNow(now()->subDays(4)->setTime(13, 5));
        $comments->add($waitingCustomer, 'We need the exact time of the last successful sign-in for two affected users before we can tell whether the lockout comes from the identity provider or from our side.', $noura, CommentVisibility::Customer);

        // on hold: waiting for a decision
        Carbon::setTestNow(now()->subDays(7)->setTime(15, 0));
        $onHold = $tickets->create([
            'title' => 'Intermittent delays in notification delivery',
            'description' => 'Notification e-mails arrive 20 to 40 minutes late. Nobody can say yet whether the delay is ours or the mail provider\'s.',
            'team_id' => $onboarding,
            'category' => TicketCategory::Bug,
            'priority' => Priority::Low->value,
            'company_id' => Company::query()->where('name', 'شركة المثال')->value('id'),
            'due_date' => now()->addDays(9),
            'assignee_ids' => [$users['james.lee']],
        ], $noura);

        Carbon::setTestNow(now()->subDays(7)->setTime(16, 0));
        $tickets->changeStatus($onHold, TicketStatus::OnHold, $noura, null, 'On hold until the mail provider answers our ticket; there is nothing to fix here before that.');

        // reopened: closed, then the company came back with a second case
        Carbon::setTestNow(now()->subDays(9)->setTime(9, 0));
        $reopened = $tickets->create([
            'title' => 'Permissions not applied to the new store account',
            'description' => 'The new store account cannot see its own orders after the onboarding.',
            'team_id' => $support,
            'category' => TicketCategory::Configuration,
            'priority' => Priority::Medium->value,
            'company_id' => Company::query()->where('name', 'Globex')->value('id'),
            'due_date' => now()->addDays(2),
            'assignee_ids' => [$users['maria.perez']],
        ], $noura);

        Carbon::setTestNow(now()->subDays(9)->setTime(12, 0));
        $tickets->resolve($reopened, ResolutionResult::Fixed, 'Granted the missing role on the store account and confirmed that the orders are visible.', $noura);

        Carbon::setTestNow(now()->subDays(8)->setTime(10, 0));
        // It stays reopened: the ticket is back with the technical team and nobody picked it up again yet.
        $tickets->changeStatus($reopened, TicketStatus::Reopened, $noura, $integrations, 'The company reports the same problem on a second store account.');

        // archived: resolved and put away
        Carbon::setTestNow(now()->subDays(20)->setTime(11, 0));
        $archived = $tickets->create([
            'title' => 'Dashboard shows stale totals for the previous week',
            'description' => 'The overview totals for last week did not move after the nightly job.',
            'team_id' => $support,
            'category' => TicketCategory::DataQuality,
            'priority' => Priority::Low->value,
            'company_id' => Company::query()->where('name', 'Initech Holdings')->value('id'),
            'due_date' => now()->subDays(15),
            'assignee_ids' => [$users['maria.perez']],
        ], $noura);

        Carbon::setTestNow(now()->subDays(19)->setTime(9, 0));
        $tickets->resolve($archived, ResolutionResult::Fixed, 'The nightly aggregation had been reading a stale cache key; the key is rebuilt after the job now.', $noura);

        Carbon::setTestNow(now()->subDays(18)->setTime(9, 0));
        $tickets->changeStatus($archived, TicketStatus::Archived, $noura);

        // a general ticket: no company at all, which is a real case
        Carbon::setTestNow(now()->subHours(6));
        $tickets->create([
            'title' => 'Weekly digest e-mail arrives with the wrong sprint numbers',
            'description' => 'The weekly digest counts the drafts of a sprint as unfinished work. It is an internal report, so no company is involved.',
            'team_id' => $support,
            'category' => TicketCategory::Reporting,
            'priority' => Priority::Low->value,
            'due_date' => now()->addDays(6),
            'assignee_ids' => [$users['maria.perez']],
            'follower_ids' => [$users['priya.sharma'], $users['sophia.reed']],
        ], $noura);

        // a draft: private to its creator, in no list and no counter
        Carbon::setTestNow(now()->subHours(2));
        $tickets->create([
            'title' => 'Consider a two-factor challenge for the owner account',
            'description' => 'Draft idea: ask for a second factor when the owner signs in from a new device. Not published yet.',
            'team_id' => Team::query()->where('name', 'QA')->value('id'),
            'category' => TicketCategory::Enhancement,
            'priority' => Priority::Medium->value,
            'due_date' => now()->addDays(20),
            'assignee_ids' => [$users['maria.chen']],
            'draft' => true,
        ], $user('maria.chen'));
    }

    /**
     * The one closure the owner may make and nobody else: a ticket closed while one of its tasks is still open, with
     * the reason written down. The guard stores who overrode the rule, so the reports can show it.
     *
     * @param  \Closure(string): User  $user
     * @param  Collection<string, int|string>  $users
     */
    private function closedWithOpenTasks(TicketService $tickets, TaskService $tasks, \Closure $user, $users): void
    {
        $admin = $user('admin');
        $product = (int) Team::query()->where('name', 'Product')->value('id');
        $support = (int) Team::query()->where('name', 'Support Desk')->value('id');

        Carbon::setTestNow(now()->subDays(12)->setTime(10, 0));
        $ticket = $tickets->create([
            'title' => 'Import the legacy product catalogue before the migration',
            'description' => 'The catalogue import is needed once, before the migration. The customer decided to migrate without it.',
            'team_id' => $support,
            'category' => TicketCategory::ServiceRequest,
            'priority' => Priority::Medium->value,
            'needs_tech' => true,
            'company_id' => Company::query()->where('name', 'شركة المثال')->value('id'),
            'due_date' => now()->addDays(5),
            'assignee_ids' => [$users['maria.perez']],
        ], $admin);

        Carbon::setTestNow(now()->subDays(12)->setTime(11, 0));
        $this->handoff($tickets, $ticket, $admin, $product, 'Handing to Product: the import script is theirs, and it is a one-off job before the migration.');

        Carbon::setTestNow(now()->subDays(11)->setTime(9, 0));
        $tickets->update($ticket, ['assignee_ids' => [$users['john.smith']]], $admin);

        $tasks->create([
            'title' => 'Write the catalogue import script',
            'description' => 'Map the legacy columns, dry-run the import on a copy, then run it once.',
            'team_id' => $product,
            'ticket_id' => $ticket->id,
            'priority' => Priority::Medium->value,
            'points' => 5,
            'assignee_ids' => [$users['john.smith']],
            'checklist' => ['Map the columns', 'Dry run on a copy', 'Run it once', 'Check the counts'],
        ], $admin);

        Carbon::setTestNow(now()->subDays(10)->setTime(16, 30));
        $tickets->resolve(
            $ticket,
            ResolutionResult::WontFix,
            'The customer decided to migrate without the legacy catalogue, so the import is no longer needed.',
            $admin,
            'Closed by the owner while the import task is still open: the customer dropped the migration of the legacy catalogue on the call of 10 December, and the task is kept for the next catalogue that needs it.',
        );
    }

    /** ~90 historic tickets (last 45 days) with synthetic timelines: the fodder of the performance and recurrence reports. */
    /** @param  Collection<string, int|string>  $users */
    /** @param  list<int>  $companyIds */
    private function bulkTickets($users, array $companyIds): void
    {
        mt_srand(42); // deterministic demo data
        $teams = Team::query()->pluck('id');
        $categories = TicketCategory::cases();
        $ids = $users->values();
        $creator = User::query()->where('email', 'noura@workmangment.test')->value('id');

        foreach (range(1, 90) as $i) {
            Carbon::setTestNow();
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
                'description' => 'Historic ticket generated for the demo reports.',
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

            // Synthetic timeline: open (operations) -> in progress (technical) -> [waiting for the customer] -> resolved
            $cursor = $created->copy();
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

    /** Hand a ticket to the technical team: the note is required by the workflow, so the seeder writes one. */
    private function handoff(TicketService $tickets, Ticket $ticket, User $actor, int $teamId, string $note): void
    {
        $tickets->changeStatus($ticket, TicketStatus::WaitingForTechnical, $actor, $teamId, $note);
    }

    /** Give a ticket back to operations: the reason is required by the workflow, so the seeder writes one. */
    private function returnToOperations(TicketService $tickets, Ticket $ticket, User $actor, int $teamId, string $note): void
    {
        $tickets->changeStatus($ticket, TicketStatus::WaitingForOperations, $actor, $teamId, $note);
    }

    /**
     * One row of the synthetic timeline: the same row the workflow service writes for a real move, so the seeded data
     * exercises the same reader the application uses.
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
