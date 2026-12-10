<?php

namespace App\Services;

use App\Models\Enquiry;
use App\Models\EnquiryFollowup;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * All enquiry / lead business rules live here so the gym web panel and the
 * mobile API behave identically.
 */
class EnquiryService
{
    // ---------------------------------------------------------------- listing

    /**
     * Build a filtered query. $f keys: search, status, source, priority, assigned_to,
     * due (today|overdue|upcoming|none), from, to, plan_id, sort (recent|followup|name).
     */
    public function query(int $parentId, array $f = [])
    {
        $q = Enquiry::forGym($parentId)->with(['interestedPlan:id,title,amount', 'assignee:id,name']);

        $q->search($f['search'] ?? null);

        $status = $f['status'] ?? 'open';
        if ($status === 'open')            $q->open();
        elseif ($status && $status !== 'all') $q->where('status', $status);

        if (!empty($f['source']))      $q->where('source', $f['source']);
        if (!empty($f['priority']))    $q->where('priority', $f['priority']);
        if (!empty($f['assigned_to'])) $q->where('assigned_to', (int) $f['assigned_to']);
        if (!empty($f['plan_id']))     $q->where('interested_plan_id', (int) $f['plan_id']);
        if (!empty($f['from']))        $q->whereDate('created_at', '>=', $f['from']);
        if (!empty($f['to']))          $q->whereDate('created_at', '<=', $f['to']);

        $today = now('Asia/Kolkata');
        switch ($f['due'] ?? '') {
            case 'today':    $q->open()->whereDate('next_follow_up_at', $today->toDateString()); break;
            case 'overdue':  $q->open()->whereNotNull('next_follow_up_at')->where('next_follow_up_at', '<', $today->copy()->startOfDay()); break;
            case 'upcoming': $q->open()->where('next_follow_up_at', '>', $today->copy()->endOfDay()); break;
            case 'none':     $q->open()->whereNull('next_follow_up_at'); break;
        }

        switch ($f['sort'] ?? 'followup') {
            case 'name':   $q->orderBy('name'); break;
            case 'recent': $q->orderByDesc('created_at'); break;
            default:       // overdue first, then due soon, then no date, newest last
                $q->orderByRaw('CASE WHEN next_follow_up_at IS NULL THEN 1 ELSE 0 END')
                  ->orderBy('next_follow_up_at')
                  ->orderByDesc('created_at');
        }

        return $q;
    }

    /** Numbers for dashboard tiles / kanban headers. */
    public function stats(int $parentId): array
    {
        $today = now('Asia/Kolkata');
        $base  = Enquiry::forGym($parentId);

        $byStatus = (clone $base)->select('status', DB::raw('COUNT(*) as c'))->groupBy('status')->pluck('c', 'status')->all();
        $open     = array_sum(array_intersect_key($byStatus, array_flip(Enquiry::OPEN_STATUSES)));

        $monthStart = $today->copy()->startOfMonth();
        $monthTotal = (clone $base)->where('created_at', '>=', $monthStart)->count();
        $monthConv  = (clone $base)->where('converted_at', '>=', $monthStart)->count();

        $bySource = (clone $base)->where('created_at', '>=', $today->copy()->subDays(90))
            ->select('source', DB::raw('COUNT(*) as c'))->groupBy('source')->orderByDesc('c')->pluck('c', 'source')->all();

        return [
            'open'            => $open,
            'by_status'       => $byStatus,
            'due_today'       => (clone $base)->dueToday()->count(),
            'overdue'         => (clone $base)->overdue()->count(),
            'no_followup'     => (clone $base)->open()->whereNull('next_follow_up_at')->count(),
            'hot'             => (clone $base)->open()->where('priority', 'hot')->count(),
            'trial_active'    => (clone $base)->where('status', 'trial')->count(),
            'this_month'      => $monthTotal,
            'converted_month' => $monthConv,
            'conversion_rate' => $monthTotal > 0 ? round($monthConv / $monthTotal * 100, 1) : 0,
            'by_source_90d'   => $bySource,
        ];
    }

    // ---------------------------------------------------------------- create / update

    public function validationRules(bool $update = false): array
    {
        $req = $update ? 'sometimes|required' : 'required';
        return [
            'name'               => "$req|string|max:150",
            'phone'              => "$req|string|max:20",
            'email'              => 'nullable|email|max:150',
            'gender'             => 'nullable|in:male,female,other',
            'age'                => 'nullable|integer|min:5|max:100',
            'address'            => 'nullable|string|max:255',
            'source'             => 'nullable|in:' . implode(',', array_keys(Enquiry::SOURCES)),
            'referred_by'        => 'nullable|string|max:150',
            'interested_plan_id' => 'nullable|integer',
            'goal'               => 'nullable|string|max:255',
            'budget'             => 'nullable|numeric|min:0',
            'expected_join_date' => 'nullable|date',
            'preferred_time'     => 'nullable|string|max:40',
            'priority'           => 'nullable|in:hot,warm,cold',
            'status'             => 'nullable|in:' . implode(',', array_keys(Enquiry::STATUSES)),
            'next_follow_up_at'  => 'nullable|date',
            'assigned_to'        => 'nullable|integer',
            'notes'              => 'nullable|string|max:3000',
            'lost_reason'        => 'nullable|in:' . implode(',', array_keys(Enquiry::LOST_REASONS)),
            'trial_start'        => 'nullable|date',
            'trial_end'          => 'nullable|date|after_or_equal:trial_start',
        ];
    }

    public function create(int $parentId, array $data, ?User $by = null): Enquiry
    {
        $data = $this->clean($parentId, $data);

        // Same phone already an open lead? → block (avoid duplicates)
        $dupe = Enquiry::forGym($parentId)->open()->where('phone', $data['phone'])->first();
        if ($dupe) {
            throw ValidationException::withMessages(['phone' => "An open enquiry already exists for this number (#{$dupe->id} {$dupe->name})."]);
        }

        $data['parent_id']  = $parentId;
        $data['created_by'] = $by?->id;
        $data['status']     = $data['status'] ?? 'new';
        $data['priority']   = $data['priority'] ?? 'warm';
        $data['source']     = $data['source'] ?? 'walk_in';

        // Default: first follow-up tomorrow if none given
        if (empty($data['next_follow_up_at']) && in_array($data['status'], Enquiry::OPEN_STATUSES, true)) {
            $data['next_follow_up_at'] = now('Asia/Kolkata')->addDay()->setTime(10, 0);
        }

        $enquiry = Enquiry::create($data);

        // Existing member with same phone? attach a note so staff knows
        $member = User::where('parent_id', $parentId)->where('type', 'trainee')->where('phone_number', 'like', '%' . $data['phone'])->first();
        if ($member) {
            $this->addFollowup($enquiry, ['type' => 'note', 'remark' => "Note: this phone already belongs to member #{$member->id} ({$member->name})."], $by, false);
        }

        return $enquiry->fresh(['interestedPlan', 'assignee']);
    }

    public function update(Enquiry $enquiry, array $data, ?User $by = null): Enquiry
    {
        $data = $this->clean($enquiry->parent_id, $data, $enquiry);

        if (isset($data['phone']) && $data['phone'] !== $enquiry->phone) {
            $dupe = Enquiry::forGym($enquiry->parent_id)->open()->where('phone', $data['phone'])->where('id', '!=', $enquiry->id)->first();
            if ($dupe) {
                throw ValidationException::withMessages(['phone' => "Another open enquiry (#{$dupe->id}) already uses this number."]);
            }
        }

        // Status changes go through changeStatus() so the timeline stays honest
        $newStatus = $data['status'] ?? null;
        unset($data['status']);
        $enquiry->fill($data)->save();

        if ($newStatus && $newStatus !== $enquiry->status) {
            $this->changeStatus($enquiry, $newStatus, ['lost_reason' => $data['lost_reason'] ?? null], $by);
        }

        return $enquiry->fresh(['interestedPlan', 'assignee']);
    }

    private function clean(int $parentId, array $data, ?Enquiry $existing = null): array
    {
        if (array_key_exists('phone', $data)) {
            $p = Enquiry::normalizePhone($data['phone']);
            if (strlen($p) < 10) {
                throw ValidationException::withMessages(['phone' => 'Enter a valid 10-digit mobile number.']);
            }
            $data['phone'] = $p;
        }
        if (!empty($data['interested_plan_id'])) {
            $ok = DB::table('memberships')->where('id', (int) $data['interested_plan_id'])->where('parent_id', $parentId)->exists();
            if (!$ok) $data['interested_plan_id'] = null;
        }
        if (!empty($data['assigned_to'])) {
            $ok = User::where('id', (int) $data['assigned_to'])
                ->where(fn ($q) => $q->where('parent_id', $parentId)->orWhere('id', $parentId))
                ->whereIn('type', ['admin', 'owner', 'staff', 'trainer'])->exists();
            if (!$ok) $data['assigned_to'] = null;
        }
        foreach (['email', 'address', 'goal', 'notes', 'referred_by', 'preferred_time'] as $k) {
            if (array_key_exists($k, $data)) {
                $data[$k] = trim((string) $data[$k]) ?: null;
            }
        }
        return $data;
    }

    // ---------------------------------------------------------------- follow-ups & pipeline

    /**
     * Log a follow-up. Optionally moves status and sets the next follow-up.
     * $data: type, outcome, remark, next_follow_up_at, status (optional new status), lost_reason
     */
    public function addFollowup(Enquiry $enquiry, array $data, ?User $by = null, bool $touchContact = true): EnquiryFollowup
    {
        return DB::transaction(function () use ($enquiry, $data, $by, $touchContact) {
            $newStatus = $data['status'] ?? null;

            // Sensible auto-status: first real contact moves "new" → "contacted"
            if (!$newStatus && $touchContact && $enquiry->status === 'new' && ($data['type'] ?? 'note') !== 'note') {
                $newStatus = 'contacted';
            }
            if (!$newStatus && ($data['outcome'] ?? '') === 'trial_booked')   $newStatus = 'trial';
            if (!$newStatus && ($data['outcome'] ?? '') === 'negotiating')    $newStatus = 'negotiation';
            if (!$newStatus && ($data['outcome'] ?? '') === 'not_interested') $newStatus = 'lost';
            if (!$newStatus && ($data['outcome'] ?? '') === 'call_back' && $enquiry->status !== 'new') $newStatus = 'follow_up';

            $fu = EnquiryFollowup::create([
                'enquiry_id'        => $enquiry->id,
                'parent_id'         => $enquiry->parent_id,
                'type'              => $data['type'] ?? 'note',
                'outcome'           => $data['outcome'] ?? null,
                'remark'            => trim((string) ($data['remark'] ?? '')) ?: null,
                'next_follow_up_at' => $data['next_follow_up_at'] ?? null,
                'status_after'      => $newStatus ?: $enquiry->status,
                'created_by'        => $by?->id,
            ]);

            $upd = ['followup_count' => $enquiry->followup_count + 1];
            if ($touchContact && ($data['type'] ?? 'note') !== 'note') {
                $upd['last_contacted_at'] = now();
            }
            if (array_key_exists('next_follow_up_at', $data)) {
                $upd['next_follow_up_at'] = $data['next_follow_up_at'] ?: null;
            }
            $enquiry->fill($upd)->save();

            if ($newStatus && $newStatus !== $enquiry->status) {
                $this->changeStatus($enquiry, $newStatus, [
                    'lost_reason' => $data['lost_reason'] ?? ($data['outcome'] ?? '') === 'not_interested' ? 'not_interested' : null,
                    'trial_start' => $data['trial_start'] ?? null,
                    'trial_end'   => $data['trial_end'] ?? null,
                ], $by, false);
            }

            return $fu;
        });
    }

    /**
     * Move the lead along the pipeline. Writes an audit follow-up unless $log=false.
     */
    public function changeStatus(Enquiry $enquiry, string $status, array $extra = [], ?User $by = null, bool $log = true): Enquiry
    {
        if (!isset(Enquiry::STATUSES[$status])) {
            throw ValidationException::withMessages(['status' => 'Invalid status.']);
        }
        if ($status === 'converted') {
            throw ValidationException::withMessages(['status' => 'Use "Convert to member" to mark an enquiry converted.']);
        }

        $from = $enquiry->status;
        $upd  = ['status' => $status];

        if ($status === 'lost') {
            $upd['lost_reason']       = $extra['lost_reason'] ?? $enquiry->lost_reason ?? 'other';
            $upd['next_follow_up_at'] = null;
        } elseif ($status === 'trial') {
            $upd['trial_start'] = $extra['trial_start'] ?? $enquiry->trial_start ?? now('Asia/Kolkata')->toDateString();
            $upd['trial_end']   = $extra['trial_end'] ?? $enquiry->trial_end ?? now('Asia/Kolkata')->addDays(3)->toDateString();
            if (!$enquiry->next_follow_up_at || $enquiry->next_follow_up_at->isPast()) {
                $upd['next_follow_up_at'] = \Carbon\Carbon::parse($upd['trial_end'], 'Asia/Kolkata')->setTime(10, 0);
            }
        } elseif (in_array($from, ['lost'], true)) {
            // reopened
            $upd['lost_reason'] = null;
            if (!$enquiry->next_follow_up_at) $upd['next_follow_up_at'] = now('Asia/Kolkata')->addDay()->setTime(10, 0);
        }

        $enquiry->fill($upd)->save();

        if ($log && $from !== $status) {
            EnquiryFollowup::create([
                'enquiry_id'   => $enquiry->id,
                'parent_id'    => $enquiry->parent_id,
                'type'         => 'note',
                'outcome'      => null,
                'remark'       => 'Status changed: ' . (Enquiry::STATUSES[$from] ?? $from) . ' → ' . Enquiry::STATUSES[$status]
                                  . ($status === 'lost' ? ' (' . (Enquiry::LOST_REASONS[$upd['lost_reason']] ?? $upd['lost_reason']) . ')' : ''),
                'status_after' => $status,
                'created_by'   => $by?->id,
            ]);
            $enquiry->increment('followup_count');
        }

        return $enquiry->fresh();
    }

    /** Assign / reassign to staff. */
    public function assign(Enquiry $enquiry, ?int $userId, ?User $by = null): Enquiry
    {
        $name = null;
        if ($userId) {
            $u = User::where('id', $userId)
                ->where(fn ($q) => $q->where('parent_id', $enquiry->parent_id)->orWhere('id', $enquiry->parent_id))->first();
            if (!$u) throw ValidationException::withMessages(['assigned_to' => 'Staff member not found in this gym.']);
            $name = $u->name;
        }
        $enquiry->update(['assigned_to' => $userId]);
        EnquiryFollowup::create([
            'enquiry_id' => $enquiry->id, 'parent_id' => $enquiry->parent_id, 'type' => 'note',
            'remark' => $name ? "Assigned to {$name}" : 'Unassigned', 'status_after' => $enquiry->status, 'created_by' => $by?->id,
        ]);
        return $enquiry->fresh(['assignee']);
    }

    // ---------------------------------------------------------------- conversion

    /**
     * Data to prefill the "Add member" form/screen from an enquiry.
     */
    public function prefillForMember(Enquiry $enquiry): array
    {
        return [
            'enquiry_id'      => $enquiry->id,
            'name'            => $enquiry->name,
            'phone_number'    => $enquiry->phone,
            'email'           => $enquiry->email,
            'gender'          => $enquiry->gender,
            'address'         => $enquiry->address,
            'membership_plan' => $enquiry->interested_plan_id,
            'fitness_goal'    => $enquiry->goal,
            'trainer_assign'  => $enquiry->assignee && $enquiry->assignee->type === 'trainer' ? $enquiry->assigned_to : null,
            'membership_start_date' => ($enquiry->expected_join_date && $enquiry->expected_join_date->isFuture())
                                        ? $enquiry->expected_join_date->toDateString()
                                        : now('Asia/Kolkata')->toDateString(),
        ];
    }

    /**
     * Called AFTER a member has been created (by the existing member-store code)
     * to close the loop on the enquiry.
     */
    public function markConverted(Enquiry $enquiry, int $memberId, ?User $by = null): Enquiry
    {
        if ($enquiry->status === 'converted') return $enquiry;
        $enquiry->update([
            'status'              => 'converted',
            'converted_member_id' => $memberId,
            'converted_at'        => now(),
            'next_follow_up_at'   => null,
            'lost_reason'         => null,
        ]);
        EnquiryFollowup::create([
            'enquiry_id' => $enquiry->id, 'parent_id' => $enquiry->parent_id, 'type' => 'note',
            'outcome' => 'converted', 'remark' => "Converted to member #{$memberId}", 'status_after' => 'converted', 'created_by' => $by?->id,
        ]);
        $enquiry->increment('followup_count');
        return $enquiry->fresh();
    }

    /**
     * Find an open enquiry matching a newly-created member's phone, so members
     * added directly (without pressing Convert) still close their lead.
     */
    public function autoConvertByPhone(int $parentId, string $phone, int $memberId, ?User $by = null): ?Enquiry
    {
        $p = Enquiry::normalizePhone($phone);
        if (strlen($p) < 10) return null;
        $e = Enquiry::forGym($parentId)->open()->where('phone', $p)->latest()->first();
        return $e ? $this->markConverted($e, $memberId, $by) : null;
    }

    // ---------------------------------------------------------------- helpers

    /** Staff/trainers/owner list for the "assign to" dropdown. */
    public function assignableUsers(int $parentId): array
    {
        return User::where(fn ($q) => $q->where('parent_id', $parentId)->orWhere('id', $parentId))
            ->whereIn('type', ['admin', 'owner', 'staff', 'trainer'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'type'])
            ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'type' => $u->type])
            ->all();
    }

    /** WhatsApp click-to-chat link with a friendly prefilled message. */
    public function whatsappLink(Enquiry $enquiry, string $gymName): string
    {
        $msg = "Hi {$enquiry->name}, this is {$gymName}. Thanks for your interest in joining us! Let us know a good time to visit, or reply here with any questions.";
        return 'https://wa.me/91' . $enquiry->phone . '?text=' . rawurlencode($msg);
    }
}
