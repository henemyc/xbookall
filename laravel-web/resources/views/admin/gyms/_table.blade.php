{{-- Gym list table + pagination. Rendered inline and returned via AJAX for live search. --}}
<div class="table-responsive gx-table-wrap">
    <table class="table gx-table align-middle">
        <thead>
            <tr>
                <th class="text-center" style="width:64px;">Sr No</th>
                <th>Gym</th>
                <th>Contact</th>
                <th>Plan</th>
                <th>Subscription</th>
                <th>Status</th>
                <th>Last Activity</th>
                <th>Joined</th>
                <th class="text-end" style="width:90px;">Action</th>
            </tr>
        </thead>
        <tbody>
            @forelse($gyms as $gym)
            @php
                $gymTitle = $gym->business_name ?? $gym->name;
                $initial = strtoupper(mb_substr(trim($gymTitle) ?: 'G', 0, 1));
                $palette = ['#8b5cf6','#3b9eff','#16c784','#ec4899','#14b8a6','#f59e0b','#6366f1'];
                $avatarColor = $palette[$gym->id % count($palette)];
                $expiry = $gym->subscription_ends_at ?: $gym->subscription_expire_date;
                $expiryDate = $expiry ? \Carbon\Carbon::parse($expiry) : null;
                $daysLeft = $expiryDate ? now('Asia/Kolkata')->startOfDay()->diffInDays($expiryDate->copy()->startOfDay(), false) : null;
                $lastAccessAt = $gym->last_app_opened_at ?: $gym->last_login_at;
                $lastAccessSource = $gym->last_app_opened_at ? 'App' : ($gym->last_login_at ? 'Web' : null);
                $lastOs = strtolower((string) ($gym->last_app_platform ?? ''));
                $lastOsLabel = $lastAccessSource === 'App' ? ($lastOs === 'ios' ? 'iPhone' : ($lastOs === 'android' ? 'Android' : null)) : null;
                $lastOsIcon  = $lastOs === 'ios' ? 'bi-apple' : ($lastOs === 'android' ? 'bi-android2' : 'bi-phone');
                $showUrl = url('/admin/gyms/' . $gym->id);
            @endphp
            <tr class="gx-row" data-href="{{ $showUrl }}">
                <td class="text-center text-muted gx-srno">{{ $gyms->firstItem() + $loop->index }}</td>

                <td>
                    <div class="d-flex align-items-center gap-3">
                        <div class="gx-avatar" style="background:{{ $avatarColor }}1a;color:{{ $avatarColor }};">{{ $initial }}</div>
                        <div class="min-w-0">
                            <div class="gx-title text-truncate" title="{{ $gymTitle }}">{{ $gymTitle }}</div>
                            <div class="gx-sub">
                                <span class="gx-id">#{{ $gym->id }}</span>
                                @if($gymTitle !== $gym->name)
                                    <span class="gx-dot"></span><span class="text-truncate">{{ $gym->name }}</span>
                                @endif
                            </div>
                        </div>
                    </div>
                </td>

                <td>
                    @if($gym->phone_number)
                        <div class="gx-contact"><i class="bi bi-telephone"></i> {{ $gym->phone_number }}</div>
                    @else
                        <span class="text-muted">—</span>
                    @endif
                </td>

                <td>
                    @if($gym->subscriptionTier)
                        @php($tierColor = \App\Services\SubscriptionFeatureService::tierColor($gym->subscriptionTier->code))
                        <span class="gx-chip" style="background:{{ $tierColor }};color:#fff;">{{ $gym->subscriptionTier->name }}</span>
                    @elseif($gym->subscriptionPlan)
                        <span class="gx-chip gx-chip-soft" style="--c:#3b9eff;">{{ $gym->subscriptionPlan->title }}</span>
                        <div class="gx-sub">Legacy plan</div>
                    @else
                        <span class="gx-chip gx-chip-soft" style="--c:#6b7280;">No plan</span>
                    @endif
                </td>

                <td>
                    @if($expiryDate)
                        @if($gym->is_expired)
                            <div class="fw-semibold text-danger">{{ $expiryDate->format('d M Y') }}</div>
                            <div class="gx-sub text-danger">Expired {{ $expiryDate->diffForHumans() }}</div>
                        @elseif($daysLeft !== null && $daysLeft <= 7)
                            <div class="fw-semibold" style="color:#e08a00;">{{ $expiryDate->format('d M Y') }}</div>
                            <div class="gx-sub" style="color:#e08a00;">{{ $daysLeft === 0 ? 'Expires today' : ($daysLeft . ' day' . ($daysLeft === 1 ? '' : 's') . ' left') }}</div>
                        @else
                            <div class="fw-semibold">{{ $expiryDate->format('d M Y') }}</div>
                            <div class="gx-sub">{{ $daysLeft }} days left</div>
                        @endif
                    @else
                        <span class="text-muted">—</span>
                    @endif
                </td>

                <td>
                    @if($gym->effective_status === 'inactive')
                        <span class="gx-status gx-status-inactive"><span class="dot"></span>Inactive</span>
                    @elseif($gym->effective_status === 'expired')
                        <span class="gx-status gx-status-expired"><span class="dot"></span>Expired</span>
                    @else
                        <span class="gx-status gx-status-active"><span class="dot"></span>Active</span>
                    @endif
                </td>

                <td>
                    @if($lastAccessAt)
                        <div class="fw-semibold">{{ $lastAccessAt->diffForHumans() }}</div>
                        <div class="gx-sub">
                            {{ $lastAccessAt->format('d M, h:i A') }}
                            @if($lastOsLabel)
                                <span class="gx-dot"></span><i class="bi {{ $lastOsIcon }}"></i> {{ $lastOsLabel }}
                            @elseif($lastAccessSource)
                                <span class="gx-dot"></span>{{ $lastAccessSource }}
                            @endif
                            @if($gym->last_app_opened_at && $gym->last_app_version) <span class="gx-dot"></span>v{{ $gym->last_app_version }} @endif
                        </div>
                    @else
                        <span class="text-muted">Never</span>
                    @endif
                </td>

                <td>
                    <div>{{ $gym->created_at->format('d M Y') }}</div>
                    <div class="gx-sub">{{ $gym->created_at->diffForHumans(null, true) }} ago</div>
                </td>

                <td class="text-end">
                    <a href="{{ $showUrl }}" class="btn btn-sm gx-btn-view" title="View gym"><i class="bi bi-arrow-right"></i></a>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="9">
                    <div class="gx-empty">
                        <div class="gx-empty-icon"><i class="bi bi-buildings-fill"></i></div>
                        @if($search !== '')
                            <div class="gx-empty-title">No gyms match “{{ $search }}”</div>
                            <div class="gx-empty-sub">Try a different name, phone number or gym ID.</div>
                        @elseif($status !== '')
                            <div class="gx-empty-title">No {{ $status }} gyms</div>
                            <div class="gx-empty-sub">Switch the filter to “All” to see every gym.</div>
                        @else
                            <div class="gx-empty-title">No gyms yet</div>
                            <div class="gx-empty-sub">Create the first gym account using the button above.</div>
                        @endif
                    </div>
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>
</div>

@include('admin.gyms._pagination', ['paginator' => $gyms])
