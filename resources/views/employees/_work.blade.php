@php($sections = [
    'tickets' => ['title' => __('ui.nav.tickets'), 'route' => 'tickets.show', 'done' => __('employee_work.resolved'), 'icon' => 'ticket'],
    'tasks' => ['title' => __('ui.nav.tasks'), 'route' => 'tasks.show', 'done' => __('employee_work.completed'), 'icon' => 'list-checks'],
])
@foreach ($sections as $key => $section)
    @php($counts = $work['counts'][$key])
    <section class="card space-y-3" data-work="{{ $key }}">
        <h2 class="card-title">{{ $section['title'] }}</h2>
        <dl class="grid grid-cols-2 sm:grid-cols-4 gap-2">
            @foreach (['total' => __('employee_work.total'), 'open' => __('employee_work.open'), 'overdue' => __('employee_work.overdue'), 'done' => $section['done']] as $name => $label)
                <div class="rounded-2xl border border-gray-200 p-3 {{ $name === 'overdue' && $counts[$name] > 0 ? 'bg-red-50' : 'bg-white' }}">
                    <dt class="text-sm text-gray-600">{{ $label }}</dt>
                    <dd class="text-2xl font-bold text-brand-900" data-work-count="{{ $key }}-{{ $name }}">{{ $counts[$name] }}</dd>
                </div>
            @endforeach
        </dl>
        <ul class="divide-y text-sm">
            @forelse ($work[$key] as $item)
                <li class="py-2 flex flex-wrap items-center justify-between gap-2">
                    <div class="min-w-0"><a class="link" href="{{ route($section['route'], $item) }}">{{ $item->reference }}</a> <span class="ms-1">{{ $item->title }}</span>
                        <div class="text-xs text-gray-500">{{ $item->team->name }}@if ($item->due_date) · {{ __('employee_work.due', ['date' => $item->due_date->format('Y-m-d')]) }}@endif</div></div>
                    <div class="flex items-center gap-2"><x-badge :value="$item->status" /><x-badge :value="$item->priority" icon /></div>
                </li>
            @empty
                <li><x-empty-state :text="__('employee_work.none')" /></li>
            @endforelse
        </ul>
        {{ $work[$key]->links() }}
    </section>
@endforeach
