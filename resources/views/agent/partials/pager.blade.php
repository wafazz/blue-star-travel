{{-- Agent portal pager. The agent layout has no Bootstrap, so the default
     Bootstrap 5 pagination renders as a bare <ul>. Usage: $p->links('agent.partials.pager') --}}
@if ($paginator->hasPages())
  <nav class="pager" role="navigation" aria-label="Pagination">
    @if ($paginator->onFirstPage())
      <span class="pg-btn off" aria-disabled="true">‹ Prev</span>
    @else
      <a class="pg-btn" href="{{ $paginator->previousPageUrl() }}" rel="prev">‹ Prev</a>
    @endif

    <div class="pg-mid">
      <div class="pg-now">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</div>
      <div class="pg-info">{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} of {{ $paginator->total() }}</div>
    </div>

    @if ($paginator->hasMorePages())
      <a class="pg-btn" href="{{ $paginator->nextPageUrl() }}" rel="next">Next ›</a>
    @else
      <span class="pg-btn off" aria-disabled="true">Next ›</span>
    @endif
  </nav>
@endif
