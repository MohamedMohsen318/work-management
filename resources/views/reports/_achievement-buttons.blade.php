@if (Route::has('reports.achievement.export'))
    @can('viewAchievement', $target)
        <div class="flex flex-wrap items-center gap-2 text-xs">
            @foreach ([7, 30] as $days)
                <span>{{ __('report_export.achievement_'.$days) }}</span>
                <a class="link" href="{{ route('reports.achievement.export', ['user' => $target, 'format' => 'pdf', 'days' => $days]) }}">PDF</a>
                <a class="link" href="{{ route('reports.achievement.export', ['user' => $target, 'format' => 'xlsx', 'days' => $days]) }}">Excel</a>
            @endforeach
        </div>
    @endcan
@endif
