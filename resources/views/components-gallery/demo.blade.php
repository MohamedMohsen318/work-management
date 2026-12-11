<article class="rounded-xl border border-gray-200" data-demo="{{ $demo['id'] }}">
    <header class="border-b border-gray-100 bg-gray-50 px-4 py-2 rounded-t-xl">
        <h4 class="text-sm font-semibold text-gray-800">{{ $demo['title'] }}</h4>
        @if ($demo['note'])<p class="text-xs text-gray-500">{{ $demo['note'] }}</p>@endif
    </header>
    <div class="relative p-4" :dir="dir === 'auto' ? pageDir : dir" data-demo-output>{{ $demo['html'] }}</div>
    @if ($demo['input'] !== null)
        <div class="border-t border-gray-100 px-4 py-2">
            <div class="text-xs font-semibold text-gray-500">{{ __('components_gallery.page.input') }}</div>
            <pre dir="ltr" class="mt-1 overflow-x-auto whitespace-pre-wrap rounded bg-gray-50 p-2 text-start text-xs text-gray-700">{{ $demo['input'] }}</pre>
        </div>
    @endif
    <div class="border-t border-gray-100 p-3">@include('components-gallery.code', ['code' => $demo['code'], 'prelude' => $demo['prelude']])</div>
</article>
