<?php

declare(strict_types=1);

namespace App\Providers;

use App\Events\ReminderCreated;
use App\Events\SprintCompleted;
use App\Events\UserAssigned;
use App\Events\UserMentioned;
use App\Events\WorkItemPriorityChanged;
use App\Events\WorkItemStatusChanged;
use App\Listeners\SendWorkItemNotifications;
use App\Models\Attachment;
use App\Models\Comment;
use App\Models\Sprint;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Models\UserNotification;
use App\Policies\AttachmentPolicy;
use App\Policies\CommentPolicy;
use App\Policies\SprintPolicy;
use App\Policies\TaskPolicy;
use App\Policies\TicketPolicy;
use App\Policies\UserNotificationPolicy;
use App\Policies\UserPolicy;
use App\View\Composers\NavigationComposer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /** @var array<class-string<Model>, class-string> */
    private const POLICIES = [
        Ticket::class => TicketPolicy::class,
        Task::class => TaskPolicy::class,
        Sprint::class => SprintPolicy::class,
        Comment::class => CommentPolicy::class,
        Attachment::class => AttachmentPolicy::class,
        UserNotification::class => UserNotificationPolicy::class,
        User::class => UserPolicy::class,
    ];

    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->bootModels();
        $this->bootAuthorization();
        $this->bootEvents();

        Paginator::defaultView('vendor.pagination.blend');
        View::composer('layouts.app', NavigationComposer::class);

        Password::defaults(fn (): Password => $this->app->isProduction()
            ? Password::min(10)->mixedCase()->numbers()->uncompromised()
            : Password::min(8));
    }

    private function bootModels(): void
    {
        // Stable, readable values in the polymorphic *_type columns instead of FQCNs.
        Relation::enforceMorphMap([
            'ticket' => Ticket::class,
            'task' => Task::class,
            'sprint' => Sprint::class,
            'comment' => Comment::class,
            'user' => User::class,
        ]);

        // Developer safety nets (disabled in production): typos in attribute names fail loudly.
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());
        Model::preventAccessingMissingAttributes(! $this->app->isProduction());
    }

    private function bootAuthorization(): void
    {
        foreach (self::POLICIES as $model => $policy) {
            Gate::policy($model, $policy);
        }

        // No Gate::before() super-admin bypass on purpose: policies grant admins everything they should have
        // (through canManageProjects()) while private data (notifications) and "never edit yourself" rules still hold.
        Gate::define('manage-backlog', fn (User $user): bool => $user->canManageProjects());
        Gate::define('manage-users', fn (User $user): bool => $user->isAdmin());
        Gate::define('view-reports', fn (User $user): bool => true);
    }

    private function bootEvents(): void
    {
        $map = [
            UserAssigned::class => 'handleUserAssigned',
            UserMentioned::class => 'handleUserMentioned',
            WorkItemStatusChanged::class => 'handleStatusChanged',
            WorkItemPriorityChanged::class => 'handlePriorityChanged',
            ReminderCreated::class => 'handleReminderCreated',
            SprintCompleted::class => 'handleSprintCompleted',
        ];

        foreach ($map as $event => $method) {
            Event::listen($event, [SendWorkItemNotifications::class, $method]);
        }
    }
}
