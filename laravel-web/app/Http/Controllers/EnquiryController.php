<?php

namespace App\Http\Controllers;

use App\Models\Enquiry;
use App\Models\Setting;
use App\Services\EnquiryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Mobile API: enquiry / lead management.  Available on every plan.
 *
 * GET    /enquiries                 list (filters: search,status,source,priority,assigned_to,due,from,to,plan_id,sort,page,per_page)
 * GET    /enquiries/stats           dashboard numbers
 * GET    /enquiries/meta            catalogues + plans + assignable staff (for dropdowns)
 * POST   /enquiries                 create
 * GET    /enquiries/{id}            detail + followups
 * PUT    /enquiries/{id}            update
 * DELETE /enquiries/{id}            soft delete
 * POST   /enquiries/{id}/followups  add follow-up (optionally with status change & next date)
 * POST   /enquiries/{id}/status     change status
 * POST   /enquiries/{id}/assign     assign staff
 * GET    /enquiries/{id}/convert    prefill data for Add-member screen
 * POST   /enquiries/{id}/convert    create member from enquiry (same payload as POST /members) and close lead
 * POST   /enquiries/{id}/converted  link an already-created member id
 */
class EnquiryController extends BaseController
{
    public function __construct(private EnquiryService $svc)
    {
    }

    public function index(Request $request): JsonResponse
    {
        if (!$this->canPerformGymAction('enquiries.view')) return $this->error('Permission denied', 403);
        $pid = $this->getParentId();

        $per = min(100, max(5, (int) $request->get('per_page', 25)));
        $rows = $this->svc->query($pid, $request->all())->paginate($per);

        return $this->success([
            'enquiries' => $rows->items(),
            'pagination' => [
                'current_page' => $rows->currentPage(),
                'last_page'    => $rows->lastPage(),
                'per_page'     => $rows->perPage(),
                'total'        => $rows->total(),
            ],
        ]);
    }

    public function stats(): JsonResponse
    {
        if (!$this->canPerformGymAction('enquiries.view')) return $this->error('Permission denied', 403);
        return $this->success(['stats' => $this->svc->stats($this->getParentId())]);
    }

    public function meta(): JsonResponse
    {
        if (!$this->canPerformGymAction('enquiries.view')) return $this->error('Permission denied', 403);
        $pid = $this->getParentId();
        $plans = \App\Models\Membership::where('parent_id', $pid)->orderBy('title')->get(['id', 'title', 'amount', 'package']);
        return $this->success([
            'catalog' => Enquiry::catalog(),
            'plans'   => $plans,
            'staff'   => $this->svc->assignableUsers($pid),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if (!$this->canPerformGymAction('enquiries.create')) return $this->error('Permission denied', 403);
        $data = $request->validate($this->svc->validationRules());
        try {
            $e = $this->svc->create($this->getParentId(), $data, $this->currentUser());
        } catch (ValidationException $ex) {
            return $this->error(collect($ex->errors())->flatten()->first(), 422, $ex->errors());
        }
        $this->logActivity('enquiries', 'create', 'enquiry', $e->id, "Enquiry added: {$e->name}");
        return $this->success(['enquiry' => $e], 'Enquiry added', 201);
    }

    public function show(int $id): JsonResponse
    {
        if (!$this->canPerformGymAction('enquiries.view')) return $this->error('Permission denied', 403);
        $e = $this->find($id);
        if (!$e) return $this->error('Enquiry not found', 404);
        $e->load(['followups.creator:id,name', 'interestedPlan:id,title,amount,package', 'assignee:id,name,type', 'member:id,name,phone_number']);
        $gym = Setting::getValue('company_name', $e->parent_id, 'our gym');
        return $this->success([
            'enquiry'       => $e,
            'whatsapp_link' => $this->svc->whatsappLink($e, $gym),
            'call_link'     => 'tel:+91' . $e->phone,
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if (!$this->canPerformGymAction('enquiries.edit')) return $this->error('Permission denied', 403);
        $e = $this->find($id);
        if (!$e) return $this->error('Enquiry not found', 404);
        $data = $request->validate($this->svc->validationRules(true));
        try {
            $e = $this->svc->update($e, $data, $this->currentUser());
        } catch (ValidationException $ex) {
            return $this->error(collect($ex->errors())->flatten()->first(), 422, $ex->errors());
        }
        $this->logActivity('enquiries', 'update', 'enquiry', $e->id, "Enquiry updated: {$e->name}");
        return $this->success(['enquiry' => $e], 'Enquiry updated');
    }

    public function destroy(int $id): JsonResponse
    {
        if (!$this->canPerformGymAction('enquiries.delete')) return $this->error('Permission denied', 403);
        $e = $this->find($id);
        if (!$e) return $this->error('Enquiry not found', 404);
        $e->delete();
        $this->logActivity('enquiries', 'delete', 'enquiry', $id, "Enquiry deleted: {$e->name}");
        return $this->success([], 'Enquiry deleted');
    }

    public function addFollowup(Request $request, int $id): JsonResponse
    {
        if (!$this->canPerformGymAction('enquiries.edit')) return $this->error('Permission denied', 403);
        $e = $this->find($id);
        if (!$e) return $this->error('Enquiry not found', 404);
        if (!$e->isOpen()) return $this->error('This enquiry is closed. Reopen it first.', 422);

        $data = $request->validate([
            'type'              => 'required|in:' . implode(',', array_keys(Enquiry::FOLLOWUP_TYPES)),
            'outcome'           => 'nullable|in:' . implode(',', array_keys(Enquiry::FOLLOWUP_OUTCOMES)),
            'remark'            => 'nullable|string|max:2000',
            'next_follow_up_at' => 'nullable|date',
            'status'            => 'nullable|in:' . implode(',', array_diff(array_keys(Enquiry::STATUSES), ['converted'])),
            'lost_reason'       => 'nullable|in:' . implode(',', array_keys(Enquiry::LOST_REASONS)),
            'trial_start'       => 'nullable|date',
            'trial_end'         => 'nullable|date',
        ]);
        try {
            $fu = $this->svc->addFollowup($e, $data, $this->currentUser());
        } catch (ValidationException $ex) {
            return $this->error(collect($ex->errors())->flatten()->first(), 422, $ex->errors());
        }
        return $this->success(['followup' => $fu, 'enquiry' => $e->fresh(['interestedPlan', 'assignee'])], 'Follow-up saved');
    }

    public function changeStatus(Request $request, int $id): JsonResponse
    {
        if (!$this->canPerformGymAction('enquiries.edit')) return $this->error('Permission denied', 403);
        $e = $this->find($id);
        if (!$e) return $this->error('Enquiry not found', 404);
        $data = $request->validate([
            'status'      => 'required|in:' . implode(',', array_diff(array_keys(Enquiry::STATUSES), ['converted'])),
            'lost_reason' => 'nullable|in:' . implode(',', array_keys(Enquiry::LOST_REASONS)),
            'trial_start' => 'nullable|date',
            'trial_end'   => 'nullable|date',
        ]);
        try {
            $e = $this->svc->changeStatus($e, $data['status'], $data, $this->currentUser());
        } catch (ValidationException $ex) {
            return $this->error(collect($ex->errors())->flatten()->first(), 422, $ex->errors());
        }
        return $this->success(['enquiry' => $e], 'Status updated');
    }

    public function assign(Request $request, int $id): JsonResponse
    {
        if (!$this->canPerformGymAction('enquiries.edit')) return $this->error('Permission denied', 403);
        $e = $this->find($id);
        if (!$e) return $this->error('Enquiry not found', 404);
        $data = $request->validate(['assigned_to' => 'nullable|integer']);
        try {
            $e = $this->svc->assign($e, $data['assigned_to'] ? (int) $data['assigned_to'] : null, $this->currentUser());
        } catch (ValidationException $ex) {
            return $this->error(collect($ex->errors())->flatten()->first(), 422, $ex->errors());
        }
        return $this->success(['enquiry' => $e], 'Assignment updated');
    }

    /** GET: prefill payload for the Add Member screen. */
    public function convertPrefill(int $id): JsonResponse
    {
        if (!$this->canPerformGymAction('enquiries.edit') || !$this->canPerformGymAction('members.create')) {
            return $this->error('Permission denied', 403);
        }
        $e = $this->find($id);
        if (!$e) return $this->error('Enquiry not found', 404);
        if ($e->status === 'converted') return $this->error('Already converted to member #' . $e->converted_member_id, 422);
        return $this->success(['prefill' => $this->svc->prefillForMember($e)]);
    }

    /**
     * POST: one-shot convert. Accepts the exact same body as POST /members
     * (name, phone_number, membership_plan, paid_amount…); anything missing is
     * filled from the enquiry. Creates the member through MemberController so
     * invoices / WhatsApp welcome / limits behave exactly like a normal add.
     */
    public function convert(Request $request, int $id): JsonResponse
    {
        if (!$this->canPerformGymAction('enquiries.edit') || !$this->canPerformGymAction('members.create')) {
            return $this->error('Permission denied', 403);
        }
        $e = $this->find($id);
        if (!$e) return $this->error('Enquiry not found', 404);
        if ($e->status === 'converted') return $this->error('Already converted to member #' . $e->converted_member_id, 422);

        $payload = array_merge(
            array_filter($this->svc->prefillForMember($e), fn ($v) => $v !== null && $v !== ''),
            array_filter($request->all(), fn ($v) => $v !== null && $v !== '')
        );
        unset($payload['enquiry_id']);
        if (empty($payload['membership_plan'])) {
            return $this->error('Select a membership plan to convert this enquiry.', 422);
        }

        $memberReq = Request::create('/api/v1/members', 'POST', $payload);
        $memberReq->headers->replace($request->headers->all());
        $memberReq->setUserResolver($request->getUserResolver());

        $resp = app(MemberController::class)->store($memberReq);
        $body = $resp->getData(true);
        if (($resp->getStatusCode() >= 300) || empty($body['success'])) {
            return $resp; // bubble up the exact member-creation error (limit, duplicate phone…)
        }

        $memberId = (int) ($body['member']['id'] ?? $body['member_id'] ?? 0);
        if ($memberId > 0) {
            $this->svc->markConverted($e, $memberId, $this->currentUser());
            $this->logActivity('enquiries', 'convert', 'enquiry', $e->id, "Enquiry converted to member #{$memberId}");
        }
        $body['enquiry'] = $e->fresh();
        $body['message'] = 'Member created and enquiry marked converted';
        return response()->json($body, 201);
    }

    /** POST: the app created the member itself; just close the lead. */
    public function markConverted(Request $request, int $id): JsonResponse
    {
        if (!$this->canPerformGymAction('enquiries.edit')) return $this->error('Permission denied', 403);
        $e = $this->find($id);
        if (!$e) return $this->error('Enquiry not found', 404);
        $data = $request->validate(['member_id' => 'required|integer']);
        $ok = \App\Models\User::where('id', $data['member_id'])->where('parent_id', $e->parent_id)->where('type', 'trainee')->exists();
        if (!$ok) return $this->error('Member not found in this gym', 404);
        $e = $this->svc->markConverted($e, (int) $data['member_id'], $this->currentUser());
        return $this->success(['enquiry' => $e], 'Enquiry marked converted');
    }

    private function find(int $id): ?Enquiry
    {
        return Enquiry::forGym($this->getParentId())->find($id);
    }
}
