@if(Auth::user()->hasAdminAccess() && $count > 0)
<span class="pending-content-badge" title="{{ $count }} pending approval" aria-label="{{ $count }} pending approval">{{ $count }}</span>
@endif
