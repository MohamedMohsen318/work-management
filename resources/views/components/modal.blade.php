@props(['name', 'title', 'maxWidth' => 'max-w-lg', 'open' => false])
@php($titleId = 'modal-title-'.\Illuminate\Support\Str::slug($name).'-'.substr(md5($name), 0, 8))
<div x-data="{ show: @js((bool) $open) }" x-on:open-modal.window="if ($event.detail === {{ \Illuminate\Support\Js::from($name) }}) { show = true; $nextTick(() => $refs.panel.focus()) }" x-on:keydown.escape.window="show = false"
     x-init="if (show) $nextTick(() => $refs.panel.focus())" x-show="show" x-cloak data-modal="{{ $name }}" class="fixed inset-0 z-50 grid place-items-center bg-black/40 p-4" role="dialog" aria-modal="true" aria-labelledby="{{ $titleId }}">
    <div x-ref="panel" tabindex="-1" @click.outside="show = false" class="bg-white rounded-2xl shadow-xl w-full {{ $maxWidth }} p-6 max-h-[92vh] overflow-y-auto">
        <div class="flex justify-between mb-3"><h2 id="{{ $titleId }}" class="text-xl font-bold text-brand-900">{{ $title }}</h2><button type="button" @click="show = false" aria-label="{{ __('ui.common.close') }}"><i data-lucide="x" class="w-5 h-5"></i></button></div>
        {{ $slot }}
    </div>
</div>
