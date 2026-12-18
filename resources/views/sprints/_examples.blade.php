@php($exampleGroups = \App\Services\Operations\Work\SprintFieldExamples::forForm())
<div class="card">
    <h3 class="card-title flex items-center gap-2"><i data-lucide="list-checks" class="w-5 h-5"></i>{{ __('sprint_examples.title') }}</h3>
    <p class="mb-3 text-xs text-gray-500">{{ __('sprint_examples.intro') }}</p>
    <div class="space-y-4">
        @foreach ($exampleGroups as $group)
            <section>
                <h4 class="font-semibold text-brand-900">{{ $group['label'] }}</h4>
                <p class="mb-1 text-xs text-gray-500">{{ $group['rule'] }}</p>
                <ul class="space-y-1.5">
                    @foreach ($group['items'] as $item)
                        <li class="flex items-start gap-2">
                            <span class="font-bold {{ $item['accepted'] ? 'text-green-700' : 'text-red-600' }}" aria-hidden="true">{{ $item['accepted'] ? '✓' : '✗' }}</span>
                            <span class="sr-only">{{ $item['status'] }}:</span>
                            <span>
                                <bdi class="rounded bg-gray-100 px-1 font-mono text-xs">{{ $item['display'] }}</bdi>
                                <span class="text-gray-600">{{ $item['reason'] }}</span>
                                @if ($item['context'])
                                    <span class="block text-xs text-gray-400">{{ $item['context'] }}</span>
                                @endif
                            </span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </div>
</div>
