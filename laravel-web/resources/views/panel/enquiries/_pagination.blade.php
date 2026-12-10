@if($enquiries->hasPages())
<div class="d-flex justify-content-between align-items-center mt-3 flex-wrap gap-2">
    <div class="small text-muted">Showing {{ $enquiries->firstItem() }}–{{ $enquiries->lastItem() }} of {{ $enquiries->total() }}</div>
    <nav>
        <ul class="pagination pagination-sm mb-0">
            <li class="page-item {{ $enquiries->onFirstPage() ? 'disabled' : '' }}"><a class="page-link" href="{{ $enquiries->previousPageUrl() ?: '#' }}">‹</a></li>
            @foreach($enquiries->getUrlRange(max(1, $enquiries->currentPage() - 2), min($enquiries->lastPage(), $enquiries->currentPage() + 2)) as $p => $url)
                <li class="page-item {{ $p === $enquiries->currentPage() ? 'active' : '' }}"><a class="page-link" href="{{ $url }}">{{ $p }}</a></li>
            @endforeach
            <li class="page-item {{ $enquiries->hasMorePages() ? '' : 'disabled' }}"><a class="page-link" href="{{ $enquiries->nextPageUrl() ?: '#' }}">›</a></li>
        </ul>
    </nav>
</div>
@endif
