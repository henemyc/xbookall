@php
    $today = now('Asia/Kolkata')->toDateString();
@endphp
<table class="table table-hover align-middle mb-0">
    <thead>
        <tr>
            <th style="width:32px"><input type="checkbox" class="form-check-input" id="enqCheckAll"></th>
            <th>Lead</th>
            <th>Interested in</th>
            <th>Source</th>
            <th>Status</th>
            <th>Next follow-up</th>
            <th>Assigned</th>
            <th class="text-end">Actions</th>
        </tr>
    </thead>
    <tbody>
    @forelse($enquiries as $e)
        @php
            $due = $e->next_follow_up_at;
            $dueCls = '';
            if ($due && $e->isOpen()) {
                $d = $due->copy()->setTimezone('Asia/Kolkata')->toDateString();
                $dueCls = $d < $today ? 'due-overdue' : ($d === $today ? 'due-today' : '');
            }
        @endphp
        <tr class="enq-row">
            <td><input type="checkbox" class="form-check-input enq-check" value="{{ $e->id }}"></td>
            <td>
                <a href="{{ route('panel.enquiries.show', $e->id) }}" class="fw-bold text-decoration-none text-dark">
                    <span class="prio prio-{{ $e->priority }}" title="{{ ucfirst($e->priority) }}"></span>{{ $e->name }}
                </a>
                <div class="small text-muted">
                    <a href="tel:+91{{ $e->phone }}" class="text-muted text-decoration-none">{{ $e->phone }}</a>
                    @if($e->gender) · {{ ucfirst($e->gender) }}@endif
                    @if($e->age) · {{ $e->age }}y @endif
                    · {{ $e->created_at->diffForHumans(null, true) }} ago
                </div>
            </td>
            <td>
                <div class="small">{{ $e->interestedPlan->title ?? '—' }}</div>
                @if($e->goal)<div class="small text-muted">{{ \Illuminate\Support\Str::limit($e->goal, 30) }}</div>@endif
            </td>
            <td class="small">{{ \App\Models\Enquiry::SOURCES[$e->source] ?? ucfirst($e->source) }}</td>
            <td><span class="status-pill st-{{ $e->status }}">{{ $e->status_label }}</span>
                @if($e->status === 'trial' && $e->trial_end)<div class="small text-muted">till {{ $e->trial_end->format('d M') }}</div>@endif
                @if($e->status === 'lost' && $e->lost_reason)<div class="small text-muted">{{ \App\Models\Enquiry::LOST_REASONS[$e->lost_reason] ?? $e->lost_reason }}</div>@endif
            </td>
            <td class="small {{ $dueCls }}">
                @if($e->status === 'converted')
                    <span class="text-success"><i class="bi bi-check2-circle"></i> Member #{{ $e->converted_member_id }}</span>
                @elseif($due && $e->isOpen())
                    {{ $due->setTimezone('Asia/Kolkata')->format('d M, h:i A') }}
                    @if($dueCls === 'due-overdue')<div>Overdue</div>@elseif($dueCls === 'due-today')<div>Today</div>@endif
                @else
                    <span class="text-muted">—</span>
                @endif
                <div class="text-muted">{{ $e->followup_count }} follow-up{{ $e->followup_count === 1 ? '' : 's' }}</div>
            </td>
            <td class="small">{{ $e->assignee->name ?? '—' }}</td>
            <td class="text-end text-nowrap">
                <a class="btn btn-sm btn-outline-success" href="https://wa.me/91{{ $e->phone }}" target="_blank" rel="noopener" title="WhatsApp"><i class="bi bi-whatsapp"></i></a>
                <a class="btn btn-sm btn-outline-secondary" href="tel:+91{{ $e->phone }}" title="Call"><i class="bi bi-telephone"></i></a>
                <a class="btn btn-sm btn-outline-primary" href="{{ route('panel.enquiries.show', $e->id) }}" title="Open"><i class="bi bi-arrow-right"></i></a>
            </td>
        </tr>
    @empty
        <tr><td colspan="8" class="text-center py-5 text-muted">
            <i class="bi bi-inbox" style="font-size:32px"></i>
            <div class="mt-2">No enquiries match these filters.</div>
        </td></tr>
    @endforelse
    </tbody>
</table>
