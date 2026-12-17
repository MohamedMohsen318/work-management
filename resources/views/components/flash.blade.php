@foreach (['success' => 'bg-lime-soft border-lime text-brand-900', 'status' => 'bg-lime-soft border-lime text-brand-900', 'error' => 'bg-red-50 border-red-200 text-red-800'] as $type => $classes)
    @if (session($type))
        <div role="{{ $type === 'error' ? 'alert' : 'status' }}" x-data="{ show: true }" x-show="show" class="flex items-start justify-between gap-3 rounded-xl border px-4 py-3 text-sm {{ $classes }}">
            <span>{{ session($type) }}</span>
            <button type="button" @click="show = false" aria-label="{{ __('ui.common.close') }}">✕</button>
        </div>
    @endif
@endforeach
