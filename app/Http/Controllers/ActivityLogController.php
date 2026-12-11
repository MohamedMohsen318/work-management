<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\ActivityEvent;
use App\Http\Requests\ActivityLogFilterRequest;
use App\Models\User;
use App\Services\Reports\ActivityLogQuery;
use Illuminate\View\View;

class ActivityLogController extends Controller
{
    public function index(ActivityLogFilterRequest $request, ActivityLogQuery $query): View
    {
        $this->authorize('viewActivityLog', User::class);

        $filters = $request->filters();
        $logs = $query->paginate($filters);

        return view('activity.index', [
            'logs' => $logs,
            'subjects' => $query->subjects($logs->getCollection()),
            'filters' => $filters,
            'events' => ActivityEvent::options(),
            'causers' => User::withTrashed()->orderBy('name')->pluck('name', 'id'),
            'types' => ActivityLogFilterRequest::SUBJECT_TYPES,
        ]);
    }
}
