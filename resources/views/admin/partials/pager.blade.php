@if ($paginator->lastPage() > 1)
<div class="gk-pager">
  @for ($p = max(1, $paginator->currentPage() - 4); $p <= min($paginator->lastPage(), $paginator->currentPage() + 4); $p++)
    <a class="gk-btn gk-btn-sm {{ $p === $paginator->currentPage() ? 'gk-btn-primary' : 'gk-btn-ghost' }}" href="{{ $paginator->url($p) }}">{{ $p }}</a>
  @endfor
</div>
@endif
