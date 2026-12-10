{{-- Professional pagination: summary + page-size aware links. Expects $paginator (LengthAwarePaginator). --}}
@php
    $total = $paginator->total();
    $current = $paginator->currentPage();
    $last = $paginator->lastPage();

    // Build a compact page window: 1 … 4 5 [6] 7 8 … 20
    $window = [];
    if ($last <= 7) {
        $window = range(1, $last);
    } else {
        $start = max(2, $current - 2);
        $end = min($last - 1, $current + 2);
        if ($current <= 4) { $start = 2; $end = 5; }
        if ($current >= $last - 3) { $start = $last - 4; $end = $last - 1; }
        $window[] = 1;
        if ($start > 2) $window[] = '…';
        foreach (range($start, $end) as $p) $window[] = $p;
        if ($end < $last - 1) $window[] = '…';
        $window[] = $last;
    }
@endphp

<div class="gx-pagination d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div class="gx-page-summary">
        @if($total > 0)
            Showing <strong>{{ number_format($paginator->firstItem()) }}</strong>–<strong>{{ number_format($paginator->lastItem()) }}</strong>
            of <strong>{{ number_format($total) }}</strong> gyms
        @else
            No results
        @endif
    </div>

    @if($last > 1)
    <nav aria-label="Gym pages">
        <ul class="gx-pages">
            <li class="{{ $paginator->onFirstPage() ? 'disabled' : '' }}">
                <a href="{{ $paginator->onFirstPage() ? '#' : $paginator->url(1) }}" data-page="1" title="First page" aria-label="First"><i class="bi bi-chevron-double-left"></i></a>
            </li>
            <li class="{{ $paginator->onFirstPage() ? 'disabled' : '' }}">
                <a href="{{ $paginator->previousPageUrl() ?? '#' }}" data-page="{{ max(1, $current - 1) }}" title="Previous" aria-label="Previous"><i class="bi bi-chevron-left"></i></a>
            </li>

            @foreach($window as $p)
                @if($p === '…')
                    <li class="gap"><span>…</span></li>
                @elseif($p === $current)
                    <li class="active" aria-current="page"><span>{{ $p }}</span></li>
                @else
                    <li><a href="{{ $paginator->url($p) }}" data-page="{{ $p }}">{{ $p }}</a></li>
                @endif
            @endforeach

            <li class="{{ $paginator->hasMorePages() ? '' : 'disabled' }}">
                <a href="{{ $paginator->nextPageUrl() ?? '#' }}" data-page="{{ min($last, $current + 1) }}" title="Next" aria-label="Next"><i class="bi bi-chevron-right"></i></a>
            </li>
            <li class="{{ $paginator->hasMorePages() ? '' : 'disabled' }}">
                <a href="{{ $paginator->hasMorePages() ? $paginator->url($last) : '#' }}" data-page="{{ $last }}" title="Last page" aria-label="Last"><i class="bi bi-chevron-double-right"></i></a>
            </li>
        </ul>
    </nav>

    <div class="gx-page-jump d-flex align-items-center gap-2">
        <span class="text-muted small">Go to</span>
        <input type="number" class="form-control form-control-sm" min="1" max="{{ $last }}" value="{{ $current }}" data-page-jump style="width:70px;" aria-label="Go to page">
        <span class="text-muted small">of {{ number_format($last) }}</span>
    </div>
    @endif
</div>
