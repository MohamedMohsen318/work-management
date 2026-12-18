<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\SprintActivityAction;
use App\Enums\TaskActivityAction;
use App\Enums\TicketActivityAction;
use App\Enums\UserEventAction;
use App\Http\Requests\ActivityLogFilterRequest;
use App\Models\User;
use App\Services\Reports\ActivityFeedQuery;
use App\Support\Timeline;
use Illuminate\View\View;

/**
 * The activity page over the four tables of architecture paper 2.6.1. It is one stream, and each row is rendered by the
 * same Timeline that renders a ticket's timeline, so the page and the item never disagree about a sentence.
 */
class ActivityLogController extends Controller
{
    public function index(ActivityLogFilterRequest $request, ActivityFeedQuery $query, Timeline $timeline): View
    {
        $this->authorize('viewActivityLog', User::class);

        $filters = $request->filters();
        $rows = $query->paginate($filters, $request->user());
        $actors = $query->actors($rows->getCollection());

        return view('activity.index', [
            'rows' => $rows,
            'subjects' => $query->subjects($rows->getCollection()),
            'actors' => $actors,
            'timeline' => $timeline,
            'filters' => $filters,
            'events' => $this->actions(),
            'causers' => User::withTrashed()->orderBy('name')->pluck('name', 'id'),
            'types' => ActivityLogFilterRequest::SUBJECT_TYPES,
        ]);
    }

    /** @return array<string, string> value => label, every action of the four tables */
    private function actions(): array
    {
        $actions = [];

        foreach ([TicketActivityAction::class, TaskActivityAction::class, SprintActivityAction::class, UserEventAction::class] as $enum) {
            foreach ($enum::cases() as $case) {
                $actions[$case->value] = $case->label();
            }
        }

        ksort($actions);

        return $actions;
    }
}
