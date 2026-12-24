<div class="pp-chips mb-3">
  <a class="pp-chip {{ request()->routeIs('procurement.pr.tracking') ? '' : 'active' }}" href="{{ route('procurement.pr.index') }}"><i class="bi bi-list-ul"></i> Daftar PR</a>
  <a class="pp-chip {{ request()->routeIs('procurement.pr.tracking') ? 'active' : '' }}" href="{{ route('procurement.pr.tracking') }}"><i class="bi bi-signpost-split"></i> Tracking PR</a>
</div>
