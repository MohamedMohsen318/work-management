<?php

declare(strict_types=1);

namespace App\Providers;

use App\Enums\UserRole;
use App\Models\Attachment;
use App\Models\Company;
use App\Models\IssueCluster;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Models\UserNotification;
use App\Policies\AttachmentPolicy;
use App\Policies\CompanyPolicy;
use App\Policies\IssueClusterPolicy;
use App\Policies\SprintPolicy;
use App\Policies\TaskCommentPolicy;
use App\Policies\TaskPolicy;
use App\Policies\TicketCommentPolicy;
use App\Policies\TicketPolicy;
use App\Policies\UserNotificationPolicy;
use App\Policies\UserPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/** Policies and gates. */
class AuthorizationServiceProvider extends ServiceProvider
{
    /** @var array<class-string<Model>, class-string> */
    private const POLICIES = [
        Ticket::class => TicketPolicy::class,
        Task::class => TaskPolicy::class,
        Sprint::class => SprintPolicy::class,
        Company::class => CompanyPolicy::class,
        IssueCluster::class => IssueClusterPolicy::class,
        TicketComment::class => TicketCommentPolicy::class,
        TaskComment::class => TaskCommentPolicy::class,
        Attachment::class => AttachmentPolicy::class,
        UserNotification::class => UserNotificationPolicy::class,
        User::class => UserPolicy::class,
    ];

    public function boot(): void
    {
        foreach (self::POLICIES as $model => $policy) {
            Gate::policy($model, $policy);
        }

        // No Gate::before() super-admin bypass on purpose: policies grant the owner everything it should have
        // (through its role) while private data (notifications) and "never edit yourself" rules still hold.
        // Paper 3.5: the three existing gates are re-pointed, not removed.
        Gate::define('manage-backlog', fn (User $user): bool => in_array($user->role, [
            UserRole::Owner, UserRole::TechnicalTeamManager,
        ], true));
        Gate::define('manage-users', fn (User $user): bool => $user->role === UserRole::Owner);
        Gate::define('view-reports', fn (User $user): bool => true);
    }
}
