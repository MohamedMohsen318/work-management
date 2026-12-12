@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Pagination" class="flex flex-wrap items-center justify-between gap-3 text-sm text-gray-500">
        <span>{{ __('ui.pagination.showing', ['from' => $paginator->firstItem(), 'to' => $paginator->lastItem(), 'total' => $paginator->total()]) }}</span>
        <div class="flex flex-wrap gap-1">
            @if ($paginator->onFirstPage())
                <span class="w-8 h-8 grid place-items-center rounded-lg border bg-white opacity-40">‹</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="w-8 h-8 grid place-items-center rounded-lg border bg-white hover:bg-gray-50">‹</a>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="w-8 h-8 grid place-items-center">{{ $element }}</span>
                @endif
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span aria-current="page" class="w-8 h-8 grid place-items-center rounded-lg border border-brand-900 bg-brand-900 text-white font-bold">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}" class="w-8 h-8 grid place-items-center rounded-lg border bg-white hover:bg-gray-50">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="w-8 h-8 grid place-items-center rounded-lg border bg-white hover:bg-gray-50">›</a>
            @else
                <span class="w-8 h-8 grid place-items-center rounded-lg border bg-white opacity-40">›</span>
            @endif
        </div>
    </nav>
@elseif ($paginator->total() > 0)
    <p class="text-sm text-gray-500">{{ __('ui.pagination.showing', ['from' => $paginator->firstItem(), 'to' => $paginator->lastItem(), 'total' => $paginator->total()]) }}</p>
@endif
