@extends('admin.layouts.app')

@section('title', 'Notifications')

@section('content')
<div class="table-card">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h5 class="mb-0">Notifications</h5>
        <div>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#broadcastModal">
                <i class="bi bi-megaphone me-2"></i> Broadcast
            </button>
            <form action="{{ route('admin.notifications.destroyAll') }}" method="POST" class="d-inline" onsubmit="return confirm('Delete ALL notifications?')">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-outline-danger">
                    <i class="bi bi-trash me-2"></i> Clear All
                </button>
            </form>
        </div>
    </div>

    @if(($scheduleReady ?? false) && $scheduled->isNotEmpty())
    <!-- Scheduled broadcasts -->
    <div class="card mb-4" style="border-radius:14px;border:1px solid #e9d5ff;">
        <div class="card-header bg-white d-flex justify-content-between align-items-center" style="border-radius:14px 14px 0 0;">
            <h6 class="mb-0"><i class="bi bi-clock-history me-2" style="color:#8b5cf6"></i>Scheduled Notifications</h6>
            <span class="badge" style="background:#8b5cf6">{{ $scheduled->where('status', 'pending')->count() }} pending</span>
        </div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light">
                    <tr><th>When (IST)</th><th>Title</th><th>Recipients</th><th>Type</th><th>Status</th><th class="text-end">Actions</th></tr>
                </thead>
                <tbody>
                @foreach($scheduled as $s)
                    <tr>
                        <td class="text-nowrap">
                            <div class="fw-semibold">{{ $s->scheduled_at->timezone('Asia/Kolkata')->format('d M Y') }}</div>
                            <div class="small text-muted">{{ $s->scheduled_at->timezone('Asia/Kolkata')->format('h:i A') }} @if($s->status === 'pending')· {{ $s->scheduled_at->diffForHumans() }}@endif</div>
                        </td>
                        <td>
                            <div class="fw-semibold">{{ $s->title }}</div>
                            <div class="small text-muted text-truncate" style="max-width:320px;">{{ $s->message }}</div>
                        </td>
                        <td class="small">{{ $s->recipient_label }}</td>
                        <td><span class="badge bg-{{ $s->type === 'error' ? 'danger' : ($s->type === 'warning' ? 'warning text-dark' : ($s->type === 'success' ? 'success' : 'info')) }}">{{ ucfirst($s->type) }}</span></td>
                        <td>
                            @if($s->status === 'pending')
                                <span class="badge" style="background:#8b5cf6">Pending</span>
                            @elseif($s->status === 'sent')
                                <span class="badge bg-success">Sent · {{ $s->sent_count }} gyms</span>
                                <div class="small text-muted">{{ $s->sent_at?->timezone('Asia/Kolkata')->format('d M, h:i A') }}</div>
                            @elseif($s->status === 'failed')
                                <span class="badge bg-danger" title="{{ $s->error }}">Failed</span>
                            @elseif($s->status === 'sending')
                                <span class="badge bg-secondary">Sending…</span>
                            @else
                                <span class="badge bg-secondary">Cancelled</span>
                            @endif
                        </td>
                        <td class="text-end text-nowrap">
                            @if($s->status === 'pending')
                                <form action="{{ route('admin.notifications.scheduled.sendNow', $s->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Send this notification right now?')">
                                    @csrf
                                    <button class="btn btn-sm btn-outline-success" title="Send now"><i class="bi bi-send"></i></button>
                                </form>
                                <form action="{{ route('admin.notifications.scheduled.cancel', $s->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Cancel this scheduled notification?')">
                                    @csrf
                                    <button class="btn btn-sm btn-outline-warning" title="Cancel"><i class="bi bi-x-circle"></i></button>
                                </form>
                            @endif
                            <form action="{{ route('admin.notifications.scheduled.destroy', $s->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Remove from list?')">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger" title="Remove"><i class="bi bi-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif

    <!-- Filters -->
    <div class="row mb-4">
        <div class="col-md-6">
            <form action="{{ route('admin.notifications.index') }}" method="GET">
                <div class="input-group">
                    <input type="text" name="search" class="form-control" placeholder="Search notifications..." value="{{ $search }}">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-search"></i>
                    </button>
                </div>
            </form>
        </div>
        <div class="col-md-6 text-end">
            <div class="btn-group">
                <a href="{{ route('admin.notifications.index') }}" class="btn btn-outline-secondary {{ $type === '' ? 'active' : '' }}">All</a>
                <a href="{{ route('admin.notifications.index', ['type' => 'info']) }}" class="btn btn-outline-info {{ $type === 'info' ? 'active' : '' }}">Info</a>
                <a href="{{ route('admin.notifications.index', ['type' => 'warning']) }}" class="btn btn-outline-warning {{ $type === 'warning' ? 'active' : '' }}">Warning</a>
                <a href="{{ route('admin.notifications.index', ['type' => 'error']) }}" class="btn btn-outline-danger {{ $type === 'error' ? 'active' : '' }}">Error</a>
                <a href="{{ route('admin.notifications.index', ['type' => 'success']) }}" class="btn btn-outline-success {{ $type === 'success' ? 'active' : '' }}">Success</a>
            </div>
        </div>
    </div>

    <!-- Notifications List -->
    @forelse($notifications as $notification)
    <div class="d-flex align-items-start p-3 mb-2 bg-light rounded">
        <div class="me-3">
            @if($notification->type === 'info')
                <i class="bi bi-info-circle text-info fs-4"></i>
            @elseif($notification->type === 'warning')
                <i class="bi bi-exclamation-triangle text-warning fs-4"></i>
            @elseif($notification->type === 'error')
                <i class="bi bi-x-circle text-danger fs-4"></i>
            @else
                <i class="bi bi-check-circle text-success fs-4"></i>
            @endif
        </div>
        <div class="flex-grow-1">
            <div class="d-flex justify-content-between">
                <strong>{{ $notification->title }}</strong>
                <small class="text-muted">{{ $notification->created_at ? $notification->created_at->diffForHumans() : 'Recently' }}</small>
            </div>
            <p class="mb-1 text-muted">{{ $notification->message }}</p>
            @if($notification->parent)
                <small class="text-muted">
                    <i class="bi bi-building"></i> {{ $notification->parent->name ?? 'Unknown Gym' }}
                </small>
            @endif
        </div>
        <form action="{{ route('admin.notifications.destroy', $notification->id) }}" method="POST" class="ms-3">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-sm btn-outline-danger">
                <i class="bi bi-trash"></i>
            </button>
        </form>
    </div>
    @empty
    <div class="text-center py-5">
        <i class="bi bi-bell text-muted" style="font-size: 48px;"></i>
        <p class="text-muted mt-3">No notifications</p>
    </div>
    @endforelse

    <!-- Pagination -->
    <div class="d-flex justify-content-center mt-4">
        {{ $notifications->appends(['search' => $search, 'type' => $type])->links() }}
    </div>
</div>

@include('admin.notifications._broadcast_modal')
@endsection
