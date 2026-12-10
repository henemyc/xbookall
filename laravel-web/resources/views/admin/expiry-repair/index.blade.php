@extends('admin.layouts.app')

@section('title', 'Expiry Repair')

@section('content')
<div class="table-card">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h5 class="mb-0">Membership expiry repair</h5>
            <small class="text-muted">
                Members whose stored expiry ≠ start date + plan duration (+ bonus days).
                Caused by the half-yearly bug (fixed {{ now()->format('M Y') }}). Fixing is safe and reversible by renewing.
            </small>
        </div>
        <form method="GET" class="d-flex gap-2 align-items-center">
            <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" name="only_half" value="1" id="onlyHalf" {{ $onlyHalf ? 'checked' : '' }} onchange="this.form.submit()">
                <label class="form-check-label small" for="onlyHalf">Only half-yearly plans</label>
            </div>
        </form>
    </div>

    @if(session('success'))
        <div class="alert alert-success py-2">{{ session('success') }}</div>
    @endif

    @if($rows->isEmpty())
        <div class="text-center text-muted py-5">
            <i class="bi bi-check2-circle" style="font-size:40px;color:#16C784"></i>
            <div class="mt-2 fw-semibold">Nothing to repair</div>
            <div class="small">Every {{ $onlyHalf ? 'half-yearly ' : '' }}member's expiry matches their plan.</div>
        </div>
    @else
        <form method="POST" action="{{ route('admin.expiry-repair.fix') }}" onsubmit="return confirm('Correct the expiry date for the selected members?');">
            @csrf
            <input type="hidden" name="only_half" value="{{ $onlyHalf ? 1 : 0 }}">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <div class="small text-muted">{{ $rows->count() }} member{{ $rows->count() === 1 ? '' : 's' }} found</div>
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-sm btn-outline-primary" name="mode" value="selected">Fix selected</button>
                    <button type="submit" class="btn btn-sm btn-primary" onclick="document.querySelectorAll('.row-chk').forEach(c=>c.checked=true)">Fix all {{ $rows->count() }}</button>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead>
                        <tr>
                            <th style="width:32px"><input type="checkbox" onchange="document.querySelectorAll('.row-chk').forEach(c=>c.checked=this.checked)" checked></th>
                            <th>Member</th>
                            <th>Gym</th>
                            <th>Plan</th>
                            <th>Start</th>
                            <th>Stored expiry</th>
                            <th>Correct expiry</th>
                            <th class="text-end">Off by</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($rows as $r)
                            <tr>
                                <td><input type="checkbox" class="row-chk" name="ids[]" value="{{ $r->trainee_detail_id }}" checked></td>
                                <td class="fw-semibold">{{ $r->member }}</td>
                                <td class="text-muted small">{{ $r->gym }}</td>
                                <td>{{ $r->plan }} <span class="badge bg-light text-dark">{{ $r->package }}</span></td>
                                <td>{{ \Carbon\Carbon::parse($r->start)->format('d M Y') }}</td>
                                <td class="text-danger">{{ \Carbon\Carbon::parse($r->stored_expiry)->format('d M Y') }}</td>
                                <td class="text-success fw-semibold">{{ \Carbon\Carbon::parse($r->correct_expiry)->format('d M Y') }}</td>
                                <td class="text-end">
                                    <span class="badge {{ $r->diff_days > 0 ? 'bg-danger' : 'bg-warning text-dark' }}">{{ $r->diff_days > 0 ? '+' : '' }}{{ $r->diff_days }} d</span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </form>
    @endif
</div>
@endsection
