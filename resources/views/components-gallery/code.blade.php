<div x-data="{ copied: false }" class="relative rounded-lg bg-gray-900 text-gray-100">
    <button type="button" class="absolute end-2 top-2 rounded bg-gray-700 px-2 py-0.5 text-[11px] hover:bg-gray-600"
            @click="navigator.clipboard && navigator.clipboard.writeText($refs.code.textContent); copied = true; setTimeout(() => copied = false, 1500)"
            x-text="copied ? @js(__('components_gallery.page.copied')) : @js(__('components_gallery.page.copy'))">{{ __('components_gallery.page.copy') }}</button>
    <pre dir="ltr" class="overflow-x-auto p-3 pe-16 text-start text-xs leading-relaxed"><code x-ref="code">@if ($prelude){{ $prelude }}
@endif{{ $code }}</code></pre>
</div>
