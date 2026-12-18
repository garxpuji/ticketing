@if($paginator->hasPages())
<nav aria-label="Navigasi halaman" class="flex flex-wrap items-center justify-between gap-3 text-xs tabular-nums">
    <p class="gn-muted">
        @if($paginator->count())
            Menampilkan {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} dari {{ $paginator->total() }} hasil
        @else
            Tidak ada hasil di halaman ini
        @endif
    </p>
    <div class="flex flex-wrap items-center gap-1.5 w-full sm:w-auto">
        @if($paginator->onFirstPage())
            <button disabled class="gn-btn-secondary min-h-11 flex-1 px-2">Sebelumnya</button>
        @else
            <a rel="prev" href="{{ $paginator->previousPageUrl() }}" class="gn-btn-secondary flex items-center justify-center min-h-11 flex-1 px-2">Sebelumnya</a>
        @endif
        @foreach($elements as $element)
            @if(is_string($element))
                <span class="hidden sm:inline gn-muted">{{ $element }}</span>
            @else
                @foreach($element as $page => $url)
                    @if($page === $paginator->currentPage())
                        <span aria-current="page" class="hidden sm:grid place-items-center gn-btn-primary min-w-10 min-h-11 px-2">{{ $page }}</span>
                    @else
                        <a href="{{ $url }}" aria-label="Halaman {{ $page }}" class="hidden sm:grid place-items-center gn-btn-secondary min-w-10 min-h-11 px-2">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach
        @if($paginator->hasMorePages())
            <a rel="next" href="{{ $paginator->nextPageUrl() }}" class="gn-btn-secondary flex items-center justify-center min-h-11 flex-1 px-2">Berikutnya</a>
        @else
            <button disabled class="gn-btn-secondary min-h-11 flex-1 px-2">Berikutnya</button>
        @endif
    </div>
</nav>
@endif
