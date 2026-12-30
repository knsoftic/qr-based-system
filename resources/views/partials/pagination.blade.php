@if ($paginator->hasPages())
    <nav class="pagination" aria-label="Pagination">
        <span class="pg-total">{{ __('Total :total', ['total' => number_format($paginator->total())]) }}</span>

        @if ($paginator->onFirstPage())
            <span class="page disabled">{{ __('‹ Prev') }}</span>
        @else
            <a class="page" href="{{ $paginator->previousPageUrl() }}" rel="prev">{{ __('‹ Prev') }}</a>
        @endif

        @foreach ($elements as $element)
            @if (is_string($element))
                <span class="page disabled">{{ $element }}</span>
            @endif

            @if (is_array($element))
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <span class="page active">{{ $page }}</span>
                    @else
                        <a class="page" href="{{ $url }}">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach

        @if ($paginator->hasMorePages())
            <a class="page" href="{{ $paginator->nextPageUrl() }}" rel="next">{{ __('Next ›') }}</a>
        @else
            <span class="page disabled">{{ __('Next ›') }}</span>
        @endif
    </nav>
@endif
