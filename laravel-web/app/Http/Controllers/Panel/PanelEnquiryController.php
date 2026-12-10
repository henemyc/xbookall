<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\BaseController;
use App\Models\Enquiry;
use App\Models\Membership;
use App\Models\Setting;
use App\Services\EnquiryService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Gym owner web panel: Enquiries / lead pipeline.
 */
class PanelEnquiryController extends BaseController
{
    public function __construct(private EnquiryService $svc)
    {
    }

    public function index(Request $request)
    {
        $pid = $this->getParentId();
        $filters = $request->only(['search', 'status', 'source', 'priority', 'assigned_to', 'due', 'from', 'to', 'sort']);
        $filters['status'] = $filters['status'] ?? 'open';

        $enquiries = $this->svc->query($pid, $filters)->paginate(20)->withQueryString();

        if ($request->ajax() || $request->boolean('partial')) {
            return response()->json([
                'success' => true,
                'html'    => view('panel.enquiries._table', compact('enquiries'))->render(),
                'pagination' => view('panel.enquiries._pagination', compact('enquiries'))->render(),
                'total'   => $enquiries->total(),
            ]);
        }

        return view('panel.enquiries.index', [
            'enquiries' => $enquiries,
            'stats'     => $this->svc->stats($pid),
            'filters'   => $filters,
            'catalog'   => Enquiry::catalog(),
            'plans'     => Membership::where('parent_id', $pid)->orderBy('title')->get(['id', 'title', 'amount']),
            'staff'     => $this->svc->assignableUsers($pid),
        ]);
    }

    /** Kanban board view. */
    public function board(Request $request)
    {
        $pid = $this->getParentId();
        $columns = [];
        foreach (Enquiry::OPEN_STATUSES as $st) {
            $columns[$st] = Enquiry::forGym($pid)->where('status', $st)
                ->with(['interestedPlan:id,title', 'assignee:id,name'])
                ->orderByRaw('CASE WHEN next_follow_up_at IS NULL THEN 1 ELSE 0 END')
                ->orderBy('next_follow_up_at')->limit(60)->get();
        }
        return view('panel.enquiries.board', [
            'columns' => $columns,
            'stats'   => $this->svc->stats($pid),
            'catalog' => Enquiry::catalog(),
            'plans'   => Membership::where('parent_id', $pid)->orderBy('title')->get(['id', 'title', 'amount']),
            'staff'   => $this->svc->assignableUsers($pid),
        ]);
    }

    public function store(Request $request)
    {
        $pid = $this->getParentId();
        try {
            $data = $request->validate($this->svc->validationRules());
            $e = $this->svc->create($pid, $data, $this->currentUser());
        } catch (ValidationException $ex) {
            return $this->fail($request, $ex);
        }
        $this->logActivity('enquiries', 'create', 'enquiry', $e->id, "Enquiry added: {$e->name}");
        return $this->ok($request, 'Enquiry added', ['enquiry' => $e, 'redirect' => route('panel.enquiries.show', $e->id)]);
    }

    public function show(int $id)
    {
        $pid = $this->getParentId();
        $enquiry = Enquiry::forGym($pid)->with(['followups.creator:id,name', 'interestedPlan', 'assignee:id,name,type', 'member:id,name,phone_number'])->findOrFail($id);
        $gymName = Setting::getValue('company_name', $pid, 'our gym');

        return view('panel.enquiries.show', [
            'enquiry'      => $enquiry,
            'catalog'      => Enquiry::catalog(),
            'plans'        => Membership::where('parent_id', $pid)->orderBy('title')->get(['id', 'title', 'amount', 'package']),
            'staff'        => $this->svc->assignableUsers($pid),
            'whatsappLink' => $this->svc->whatsappLink($enquiry, $gymName),
            'prefill'      => $this->svc->prefillForMember($enquiry),
        ]);
    }

    public function update(Request $request, int $id)
    {
        $e = Enquiry::forGym($this->getParentId())->findOrFail($id);
        try {
            $data = $request->validate($this->svc->validationRules(true));
            $e = $this->svc->update($e, $data, $this->currentUser());
        } catch (ValidationException $ex) {
            return $this->fail($request, $ex);
        }
        $this->logActivity('enquiries', 'update', 'enquiry', $e->id, "Enquiry updated: {$e->name}");
        return $this->ok($request, 'Enquiry updated', ['enquiry' => $e]);
    }

    public function destroy(Request $request, int $id)
    {
        $e = Enquiry::forGym($this->getParentId())->findOrFail($id);
        $e->delete();
        $this->logActivity('enquiries', 'delete', 'enquiry', $id, "Enquiry deleted: {$e->name}");
        return $this->ok($request, 'Enquiry deleted', ['redirect' => route('panel.enquiries.index')]);
    }

    public function followup(Request $request, int $id)
    {
        $e = Enquiry::forGym($this->getParentId())->findOrFail($id);
        if (!$e->isOpen()) {
            return $this->fail($request, ValidationException::withMessages(['status' => 'This enquiry is closed. Reopen it first.']));
        }
        try {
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
            $this->svc->addFollowup($e, $data, $this->currentUser());
        } catch (ValidationException $ex) {
            return $this->fail($request, $ex);
        }
        return $this->ok($request, 'Follow-up saved', ['enquiry' => $e->fresh()]);
    }

    public function status(Request $request, int $id)
    {
        $e = Enquiry::forGym($this->getParentId())->findOrFail($id);
        try {
            $data = $request->validate([
                'status'      => 'required|in:' . implode(',', array_diff(array_keys(Enquiry::STATUSES), ['converted'])),
                'lost_reason' => 'nullable|in:' . implode(',', array_keys(Enquiry::LOST_REASONS)),
                'trial_start' => 'nullable|date',
                'trial_end'   => 'nullable|date',
            ]);
            $e = $this->svc->changeStatus($e, $data['status'], $data, $this->currentUser());
        } catch (ValidationException $ex) {
            return $this->fail($request, $ex);
        }
        return $this->ok($request, 'Status updated', ['enquiry' => $e]);
    }

    public function assign(Request $request, int $id)
    {
        $e = Enquiry::forGym($this->getParentId())->findOrFail($id);
        try {
            $data = $request->validate(['assigned_to' => 'nullable|integer']);
            $e = $this->svc->assign($e, !empty($data['assigned_to']) ? (int) $data['assigned_to'] : null, $this->currentUser());
        } catch (ValidationException $ex) {
            return $this->fail($request, $ex);
        }
        return $this->ok($request, 'Assignment updated', ['enquiry' => $e]);
    }

    /** Bulk actions from the list: assign / status / delete. */
    public function bulk(Request $request)
    {
        $pid = $this->getParentId();
        $data = $request->validate([
            'ids'         => 'required|array|min:1',
            'ids.*'       => 'integer',
            'action'      => 'required|in:assign,status,delete',
            'assigned_to' => 'nullable|integer',
            'status'      => 'nullable|in:' . implode(',', array_diff(array_keys(Enquiry::STATUSES), ['converted'])),
            'lost_reason' => 'nullable|string',
        ]);
        $rows = Enquiry::forGym($pid)->whereIn('id', $data['ids'])->get();
        $n = 0;
        foreach ($rows as $e) {
            try {
                if ($data['action'] === 'delete')      { $e->delete(); $n++; }
                elseif ($data['action'] === 'assign')  { $this->svc->assign($e, !empty($data['assigned_to']) ? (int) $data['assigned_to'] : null, $this->currentUser()); $n++; }
                elseif ($data['action'] === 'status' && !empty($data['status'])) { $this->svc->changeStatus($e, $data['status'], $data, $this->currentUser()); $n++; }
            } catch (\Throwable $ex) {
            }
        }
        return $this->ok($request, "{$n} enquiries updated");
    }

    // ------------------------------------------------------------ helpers

    private function ok(Request $request, string $msg, array $extra = [])
    {
        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => $msg] + $extra);
        }
        return isset($extra['redirect']) ? redirect($extra['redirect'])->with('success', $msg) : back()->with('success', $msg);
    }

    private function fail(Request $request, ValidationException $ex)
    {
        $first = collect($ex->errors())->flatten()->first();
        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => false, 'error' => $first, 'errors' => $ex->errors()], 422);
        }
        return back()->withErrors($ex->errors())->withInput()->with('error', $first);
    }
}
