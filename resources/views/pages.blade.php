@if ($paginator->hasPages())
    <nav class="pages" aria-label="{{ __('testigo.index.pages') }}">
        @unless ($paginator->onFirstPage())
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev">← {{ __('testigo.index.newer') }}</a>
        @endunless
        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next">{{ __('testigo.index.older') }} →</a>
        @endif
    </nav>
@endif
