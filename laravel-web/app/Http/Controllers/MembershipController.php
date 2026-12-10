<?php

namespace App\Http\Controllers;

use App\Models\Membership;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MembershipController extends BaseController
{
    public function index(Request $request): JsonResponse
    {
        if (!$this->canPerformGymAction('plans.view')) {
            return $this->error('Permission denied', 403);
        }

        $parentIds = $this->strictMembershipParentIds($request);

        $memberships = Membership::whereIn('parent_id', $parentIds)
            ->withCount(['traineeDetails as member_count' => function ($q) use ($parentIds) {
                $q->whereIn('parent_id', $parentIds);
            }])
            ->orderBy('created_at', 'desc')
            ->get();

        return $this->success(['memberships' => $memberships]);
    }

    /**
     * GET /memberships/{id}/expiry-preview?start=YYYY-MM-DD
     * Lets the app show "Expires 15 Dec · includes +15 days free" before saving.
     */
    public function expiryPreview(Request $request, int $id): JsonResponse
    {
        $parentIds = $this->strictMembershipParentIds($request);
        $plan = Membership::where('id', $id)->whereIn('parent_id', $parentIds)->first();
        if (!$plan) return $this->error('Plan not found', 404);

        $start = $request->query('start') ?: now('Asia/Kolkata')->toDateString();
        try { $start = \Carbon\Carbon::parse($start)->toDateString(); } catch (\Throwable $e) { return $this->error('Invalid start date', 422); }

        $c = \App\Support\PlanExpiry::compute($start, $plan);
        return $this->success([
            'start_date'  => $start,
            'expiry_date' => $c['expiry'],
            'base_expiry' => $c['base_expiry'],
            'bonus_days'  => $c['bonus_days'],
            'offer_label' => $c['offer_label'],
            'offer_text'  => $c['bonus_days'] > 0 ? $plan->offerText() : null,
        ]);
    }

    /** Shared validation for offer fields (store + update). */
    private function offerRules(): array
    {
        return [
            'offer_bonus_days' => 'nullable|integer|min:0|max:365',
            'offer_label'      => 'nullable|string|max:60',
            'offer_from'       => 'nullable|date',
            'offer_to'         => 'nullable|date|after_or_equal:offer_from',
        ];
    }

    private function offerData(array $data): array
    {
        $days = (int) ($data['offer_bonus_days'] ?? 0);
        return [
            'offer_bonus_days' => $days,
            'offer_label'      => $days > 0 ? (trim((string) ($data['offer_label'] ?? '')) ?: null) : null,
            'offer_from'       => $days > 0 ? ($data['offer_from'] ?? null) : null,
            'offer_to'         => $days > 0 ? ($data['offer_to'] ?? null) : null,
        ];
    }

    public function store(Request $request): JsonResponse
    {
        if (!$this->canPerformGymAction('plans.create')) return $this->error('Permission denied', 403);

        $pid = $this->getParentId();

        $data = $request->validate([
            'title' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0',
            'package' => 'nullable|string|max:80',
            'classes_id' => 'nullable',
            'notes' => 'nullable|string|max:2000',
        ] + $this->offerRules());

        $title = trim($data['title']);
        $package = trim($data['package'] ?? '');
        $amount = round((float) $data['amount'], 2);

        $exists = Membership::where('parent_id', $pid)
            ->whereRaw('LOWER(title) = ?', [strtolower($title)])
            ->where('amount', $amount)
            ->where('package', $package)
            ->exists();

        if ($exists) {
            return $this->error('A plan with same name, price and duration already exists', 422);
        }

        $membership = Membership::create([
            'title' => $title,
            'package' => $package,
            'amount' => $amount,
            'classes_id' => $request->classes_id ?? '',
            'parent_id' => $pid,
            'notes' => $data['notes'] ?? '',
        ] + $this->offerData($data));

        return $this->success([
            'id' => $membership->id,
            'membership' => $membership,
        ], 'Membership plan created', 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if (!$this->canPerformGymAction('plans.edit')) return $this->error('Permission denied', 403);

        $pid = $this->getParentId();
        $membership = Membership::where('id', $id)->where('parent_id', $pid)->first();
        if (!$membership) return $this->error('Membership plan not found for this gym', 404);

        $data = $request->validate([
            'title' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0',
            'package' => 'nullable|string|max:80',
            'classes_id' => 'nullable',
            'notes' => 'nullable|string|max:2000',
        ] + $this->offerRules());

        $title = trim($data['title']);
        $package = trim($data['package'] ?? '');
        $amount = round((float) $data['amount'], 2);

        $exists = Membership::where('parent_id', $pid)
            ->whereRaw('LOWER(title) = ?', [strtolower($title)])
            ->where('amount', $amount)
            ->where('package', $package)
            ->where('id', '!=', $id)
            ->exists();

        if ($exists) {
            return $this->error('Another plan with same name, price and duration exists', 422);
        }

        $membership->update([
            'title' => $title,
            'package' => $package,
            'amount' => $amount,
            'classes_id' => $request->classes_id ?? $membership->classes_id,
            'notes' => $data['notes'] ?? '',
        ] + $this->offerData($data));

        return $this->success(['membership' => $membership->fresh()], 'Membership plan updated');
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        if (!$this->canPerformGymAction('plans.delete')) return $this->error('Permission denied', 403);

        $pid = $this->getParentId();
        $membership = Membership::where('id', $id)->where('parent_id', $pid)->first();
        if (!$membership) return $this->error('Membership plan not found for this gym', 404);

        if ($membership->traineeDetails()->where('parent_id', $pid)->count() > 0) {
            return $this->error('Cannot delete plan with active members', 422);
        }

        $membership->delete();
        return $this->success([], 'Membership plan deleted');
    }

    /**
     * Strict plan scope for app/gym panel. Avoid BaseController::getGymParentIds()
     * here because that helper may include root parent 1 for legacy reads, which
     * is why plans from other gyms were visible.
     */
    private function strictMembershipParentIds(Request $request): array
    {
        return $this->getGymParentIds();
    }
}
