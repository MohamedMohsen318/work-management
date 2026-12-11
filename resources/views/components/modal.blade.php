@props(['name', 'title', 'maxWidth' => 'max-w-lg', 'open' => false])
{{-- Open with: @click="$dispatch('open-modal', 'name')". Re-opens automatically when its form failed validation ($open). --}}
<div x-data="{ show: @js((bool) $open) }" x-on:open-modal.window="if ($event.detail === '{{ $name }}') show = true" x-on:keydown.escape.window="show = false"
     x-show="show" x-cloak class="fixed inset-0 z-50 grid place-items-center bg-black/40 p-4" role="dialog" aria-modal="true">
    <div @click.outside="show = false" class="bg-white rounded-2xl shadow-xl w-full {{ $maxWidth }} p-6 max-h-[92vh] overflow-y-auto">
        <div class="flex justify-between mb-3"><h2 class="text-xl font-bold text-brand-900">{{ $title }}</h2><button type="button" @click="show = false" aria-label="Close"><i data-lucide="x" class="w-5 h-5"></i></button></div>
        {{ $slot }}
    </div>
</div>
