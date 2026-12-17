@props(['activities'])
<ol class="space-y-2">
    @forelse ($activities as $log)
        <li class="flex gap-3 items-start">
            <span class="mt-2.5 w-2 h-2 rounded-full border-2 border-green-600 shrink-0"></span>
            <div class="flex flex-1 items-start gap-3 rounded-xl bg-gray-50 px-3 py-2 text-sm">
                <i data-lucide="{{ $log->event->icon() }}" class="w-5 h-5 mt-0.5 shrink-0"></i>
                <div class="min-w-0"><p class="text-[13px]">{{ \App\Support\ActivityPresenter::describe($log) }}</p><p class="text-xs text-gray-500">{{ $log->created_at->translatedFormat('M j, Y · H:i') }}</p></div>
            </div>
        </li>
    @empty
        <li><x-empty-state /></li>
    @endforelse
</ol>
