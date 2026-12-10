<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\TraineeDetail;
use App\Models\Membership;
use App\Models\GymClass;
use App\Models\ClassAssign;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\AppNotification;
use App\Services\WhatsAppService;
use App\Services\PhoneIdentityService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class MemberController extends BaseController
{
    public function index(Request $request): JsonResponse
    {
        if (!$this->canPerformGymAction('members.view')) {
            return $this->error('Permission denied', 403);
        }

        $parentIds = $this->getGymParentIds();
        $search = $request->get('search', '');
        $status = $request->get('status', '');
        $page = max(1, intval($request->get('page', 1)));
        $perPage = 20;

        // status=left lists members who left the gym (type 'left_member');
        // every other filter only ever sees current members (type 'trainee').
        $query = User::where('type', $status === 'left' ? User::TYPE_LEFT_MEMBER : 'trainee')
            ->whereIn('parent_id', $parentIds)
            ->with(['traineeDetails.membership']);

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone_number', 'like', "%{$search}%");
            });
        }

        if ($status === 'active') {
            $query->whereHas('traineeDetails', function ($q) {
                $q->where('membership_expiry_date', '>=', now()->toDateString());
            });
        } elseif ($status === 'expired') {
            $query->whereHas('traineeDetails', function ($q) {
                $q->where('membership_expiry_date', '<', now()->toDateString())
                  ->whereNotNull('membership_expiry_date');
            });
        } elseif ($status === 'frozen') {
            $query->whereHas('traineeDetails', function ($q) {
                $q->where('status', 3);
            });
        } elseif ($status === 'expiring_7') {
            $query->whereHas('traineeDetails', function ($q) {
                $q->whereBetween('membership_expiry_date', [now()->toDateString(), now()->addDays(7)->toDateString()]);
            });
        } elseif ($status === 'expiring_14') {
            $query->whereHas('traineeDetails', function ($q) {
                $q->whereBetween('membership_expiry_date', [now()->toDateString(), now()->addDays(14)->toDateString()]);
            });
        }

        $total = $query->count();

        $members = $query->orderBy($status === 'left' ? 'updated_at' : 'created_at', 'desc')
            ->skip(($page - 1) * $perPage)
            ->take($perPage)
            ->get();

        $memberIds = $members->pluck('id')->toArray();
        $docRows = [];
        $dueMap = [];
        if (!empty($memberIds)) {
            $docRows = DB::table('member_documents')
                ->whereIn('user_id', $memberIds)
                ->select('user_id', 'doc_type')
                ->get();
            $dueMap = $this->totalDueByUser($memberIds, $parentIds);
        }
        $docMap = [];
        foreach ($docRows as $row) {
            $uid = $row->user_id;
            if (!isset($docMap[$uid])) $docMap[$uid] = [];
            $docMap[$uid][$row->doc_type] = true;
        }

        $members->each(function ($member) use ($docMap, $dueMap) {
            $member->makeHidden(['password', 'remember_token', 'twofa_secret']);
            if ($member->traineeDetails) {
                $member->trainee_status = $member->traineeDetails->status;
                $member->membership_expiry_date = $member->traineeDetails->membership_expiry_date;
                $member->plan_name = $member->traineeDetails->membership ? $member->traineeDetails->membership->title : null;
                // Flatten member location for the Flutter members list.
                $member->address = $member->traineeDetails->address;
                $member->city = $member->traineeDetails->city;
                $member->left_at = $member->traineeDetails->left_at;
                $member->left_reason = $member->traineeDetails->left_reason;
            }
            $member->is_left = $member->type === User::TYPE_LEFT_MEMBER;
            // Outstanding balance across all invoices (0 when fully paid).
            $member->total_due = round((float) ($dueMap[$member->id] ?? 0), 2);
            $docs = $docMap[$member->id] ?? [];
            $hasFront = !empty($docs['aadhaar_front']);
            $hasBack = !empty($docs['aadhaar_back']);
            $member->has_aadhaar = $hasFront || $hasBack;
            $member->has_aadhaar_front = $hasFront;
            $member->has_aadhaar_back = $hasBack;
            $member->has_aadhaar_complete = $hasFront && $hasBack;
            $member->documents_count = count($docs);
        });

        return $this->success([
            'members' => $members,
            'total' => $total,
            'page' => $page,
            'pages' => ceil($total / $perPage),
        ]);
    }

    /**
     * Outstanding balance per member: SUM(invoice items) - SUM(invoice payments),
     * computed with two grouped queries (no per-member N+1). Negative values
     * (over-payment) are clamped to 0.
     *
     * @return array<int,float> user_id => due
     */
    private function totalDueByUser(array $userIds, array $parentIds): array
    {
        if (empty($userIds)) return [];

        $billed = DB::table('invoices')
            ->join('invoice_items', 'invoice_items.invoice_id', '=', 'invoices.id')
            ->whereIn('invoices.user_id', $userIds)
            ->whereIn('invoices.parent_id', $parentIds)
            ->groupBy('invoices.user_id')
            ->pluck(DB::raw('SUM(invoice_items.amount) as total'), 'invoices.user_id');

        $paid = DB::table('invoices')
            ->join('invoice_payments', 'invoice_payments.invoice_id', '=', 'invoices.id')
            ->whereIn('invoices.user_id', $userIds)
            ->whereIn('invoices.parent_id', $parentIds)
            ->groupBy('invoices.user_id')
            ->pluck(DB::raw('SUM(invoice_payments.amount) as total'), 'invoices.user_id');

        $out = [];
        foreach ($billed as $uid => $total) {
            $out[(int) $uid] = max(0, (float) $total - (float) ($paid[$uid] ?? 0));
        }
        return $out;
    }

    /**
     * FULL STORE: Add new member with strict gym scoping + WhatsApp welcome
     */
    public function store(Request $request): JsonResponse
    {
        if (!$this->canPerformGymAction('members.create')) {
            return $this->error('Permission denied', 403);
        }

        $pid = $this->getParentId(); // STRICT write scoping (current gym owner id)

        $memberLimit = $this->planLimit('members_limit', 0);
        if ($memberLimit > 0 && User::where('type', 'trainee')->where('parent_id', $pid)->count() >= $memberLimit) {
            return $this->error(\App\Services\SubscriptionFeatureService::limitReachedMessage('Member', $memberLimit), 402);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'phone_number' => 'required|string|max:20',
            'address' => 'nullable|string',
            'city' => 'nullable|string',
            'gender' => 'nullable|in:male,female,other',
            'dob' => 'nullable|date',
            'membership_plan' => 'required|integer|exists:memberships,id',
            'trainer_assign' => 'nullable|integer',
            'class_id' => 'nullable|integer',
            'category' => 'nullable|integer',
            'membership_start_date' => 'nullable|date',
            'membership_expiry_date' => 'nullable|date',
            'paid_amount' => 'nullable|numeric|min:0',
            'payments' => 'nullable|array',
            'payments.*.amount' => 'required_with:payments|numeric|min:0.01',
            'payments.*.payment_type' => 'nullable|string|max:30',
            'payments.*.payment_date' => 'nullable|date',
            'registration_fee' => 'nullable|numeric|min:0',
            'discount_amount' => 'nullable|numeric|min:0',
            'payment_method' => 'nullable|string',
            'fitness_goal' => 'nullable|string|max:255',
        ]);

        $email = trim((string) ($validated['email'] ?? ''));
        if ($email === '') {
            $email = 'member_' . time() . '_' . random_int(100, 999) . '@gymxbook.temp';
        }

        // Check for duplicate email within gym scope only when real email provided.
        if (!str_ends_with($email, '@gymxbook.temp')) {
            $existing = User::where('email', $email)
                ->where('parent_id', $pid)
                ->first();

            if ($existing) {
                return $this->error('A member with this email already exists', 400);
            }
        }

        // Option 1 policy: global unique login phone across all gyms/types.
        $phoneIdentity = app(PhoneIdentityService::class);
        try {
            $phoneDigits = $phoneIdentity->requireAvailable($validated['phone_number']);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 400);
        }

        DB::beginTransaction();

        try {
            // Create the trainee user
            $user = User::create([
                'name' => $validated['name'],
                'email' => $email,
                'phone_number' => $phoneDigits,
                'password' => Hash::make('member123'), // Default; can be updated later
                'type' => 'trainee',
                'parent_id' => $pid,           // STRICT: belongs to this gym
                'is_active' => true,
            ]);

            // Resolve membership plan
            $membership = Membership::find($validated['membership_plan']);
            if (!$membership) {
                throw new \Exception('Selected membership plan not found');
            }

            // Expiry is always derived from plan duration + active plan offer (bonus days).
            $startDate = $validated['membership_start_date'] ?? now()->toDateString();
            $computed  = \App\Support\PlanExpiry::compute($startDate, $membership);
            $expiryDate = $computed['expiry'];

            // Create TraineeDetail
            $trainee = TraineeDetail::create([
                'user_id' => $user->id,
                'trainee_id' => $user->id,
                'parent_id' => $pid,
                'membership_plan' => $membership->id,
                'membership_start_date' => $startDate,
                'membership_expiry_date' => $expiryDate,
                ...\App\Support\PlanExpiry::snapshot($computed),
                'trainer_assign' => $validated['trainer_assign'] ?? null,
                'category' => $validated['category'] ?? null,
                'address' => $validated['address'] ?? null,
                'city' => $validated['city'] ?? null,
                'gender' => $validated['gender'] ?? 'male',
                'dob' => $validated['dob'] ?? null,
                'fitness_goal' => $validated['fitness_goal'] ?? $request->input('fitness_goal') ?? '',   // FIX: always provide value (even empty)
                'status' => 1, // active
            ]);

            // === AUTO-CREATE INVOICE — same mapping as working PWA/api.php flow ===
            // Total = membership plan amount + class fee + registration fee.
            // Paid = min(user entered paid_amount, total). Invoice item amounts must
            // always be the actual item prices, not the paid amount.
            $classId = intval($validated['class_id'] ?? 0);
            $classInfo = null;
            $classAmount = 0;
            $className = '';

            if ($classId > 0) {
                $classInfo = GymClass::where('id', $classId)
                    ->whereIn('parent_id', $this->getGymParentIds())
                    ->first();
                if ($classInfo) {
                    $classAmount = floatval($classInfo->fees ?? 0);
                    $className = $classInfo->title ?? '';

                    // Same as PWA: assign class to member when selected
                    ClassAssign::create([
                        'classes_id' => $classId,
                        'assign_id' => $user->id,
                        'assign_type' => 'member',
                    ]);
                }
            }

            $planAmount = floatval($membership->amount ?? 0);
            $regFee = floatval($validated['registration_fee'] ?? 0);
            $discountAmount = floatval($validated['discount_amount'] ?? 0);
            $subtotalAmount = $planAmount + $classAmount + $regFee;
            if ($discountAmount > $subtotalAmount) {
                throw new \Exception('Discount cannot exceed invoice subtotal');
            }
            $totalAmount = max(0, $subtotalAmount - $discountAmount);

            $paymentRows = collect($validated['payments'] ?? [])
                ->map(function ($payment) use ($startDate) {
                    return [
                        'amount' => round((float) ($payment['amount'] ?? 0), 2),
                        'payment_type' => $payment['payment_type'] ?? 'cash',
                        'payment_date' => $payment['payment_date'] ?? $startDate,
                    ];
                })
                ->filter(fn($payment) => $payment['amount'] > 0)
                ->values()
                ->all();

            $paidAmount = array_sum(array_column($paymentRows, 'amount'));
            if ($paidAmount <= 0 && (float) ($validated['paid_amount'] ?? 0) > 0) {
                $paidAmount = min((float) $validated['paid_amount'], $totalAmount);
                $paymentRows[] = [
                    'amount' => $paidAmount,
                    'payment_type' => $validated['payment_method'] ?? 'cash',
                    'payment_date' => $startDate,
                ];
            }

            if ($paidAmount > $totalAmount) {
                throw new \Exception('Total paid amount cannot exceed invoice total');
            }

            $invoice = null;
            if ($totalAmount > 0) {
                $maxInvoiceId = Invoice::whereIn('parent_id', $this->getGymParentIds())->max('invoice_id') ?? 0;
                $nextInvoiceNumber = $maxInvoiceId + 1;

                $invoiceNotes = [];
                if ($membership) $invoiceNotes[] = ($membership->title ?? 'Membership') . ' Membership';
                if ($classInfo) $invoiceNotes[] = $className . ' Class';
                if ($regFee > 0) $invoiceNotes[] = 'Registration Fee';

                $invoiceStatus = $paidAmount >= $totalAmount ? 'paid' : ($paidAmount > 0 ? 'partial' : 'unpaid');

                $invoice = Invoice::create([
                    'invoice_id'       => $nextInvoiceNumber,
                    'user_id'          => $user->id,
                    'parent_id'        => $pid,
                    'invoice_date'     => $startDate,
                    'invoice_due_date' => $expiryDate,
                    'status'           => $invoiceStatus,
                    'notes'            => implode(' + ', $invoiceNotes),
                ]);

                // Same item mapping as PWA/api.php
                if ($regFee > 0) {
                    InvoiceItem::create([
                        'invoice_id'  => $invoice->id,
                        'type_id'     => 0,
                        'title'       => 'Registration Fee',
                        'amount'      => $regFee,
                        'description' => 'One-time registration fee',
                    ]);
                }

                if ($membership) {
                    InvoiceItem::create([
                        'invoice_id'  => $invoice->id,
                        'type_id'     => $membership->id,
                        'title'       => ($membership->title ?? 'Membership') . ' Membership',
                        'amount'      => $planAmount,
                        'description' => $membership->package ?? '',
                    ]);
                }

                if ($classInfo) {
                    InvoiceItem::create([
                        'invoice_id'  => $invoice->id,
                        'type_id'     => $classId,
                        'title'       => $className . ' Class',
                        'amount'      => $classAmount,
                        'description' => 'Class assignment',
                    ]);
                }

                if ($discountAmount > 0) {
                    InvoiceItem::create([
                        'invoice_id'  => $invoice->id,
                        'type_id'     => 0,
                        'title'       => 'Discount',
                        'amount'      => -1 * $discountAmount,
                        'description' => 'Discount applied while adding member',
                    ]);
                }

                foreach ($paymentRows as $paymentRow) {
                    InvoicePayment::create([
                        'invoice_id'   => $invoice->id,
                        'transaction_id' => '',
                        'amount'       => $paymentRow['amount'],
                        'payment_type' => $paymentRow['payment_type'],
                        'payment_date' => $paymentRow['payment_date'],
                        'parent_id'    => $pid,
                        'notes'        => 'Initial payment',
                    ]);
                }
            }

            // === ULTIMATE BULLETPROOF NOTIFICATION (pure raw SQL - 5 columns max) ===
            // We never let Laravel/Eloquent add any columns.
            // This is the final safe version that will work on any table.
            try {
                \DB::insert(
                    "INSERT INTO app_notifications (parent_id, user_id, title, message, type) VALUES (?, ?, ?, ?, ?)",
                    [
                        $pid,
                        $user->id,
                        'New Member Added',
                        $user->name . ' joined via ' . ($validated['payment_method'] ?? 'cash'),
                        'member'
                    ]
                );
            } catch (\Throwable $e) {
                \Log::warning('Notification skipped (safe): ' . $e->getMessage());
            }

            DB::commit();

            // =====================================================
            // WHATSAPP WELCOME MESSAGE (non-blocking)
            // =====================================================
            try {
                $whatsapp = new WhatsAppService();
                if ($whatsapp->isConfigured() && !empty($user->phone_number)) {
                    $gymName = \App\Models\Setting::getValue('company_name', $pid, 'Your Gym');
                    $whatsapp->sendMemberWelcome(
                        $user->phone_number,
                        $user->name,
                        $gymName,
                        $expiryDate,
                        $pid
                    );
                }
            } catch (\Exception $e) {
                \Log::info('WhatsApp welcome failed (non-blocking): ' . $e->getMessage());
            }

            // Close any open enquiry with this phone (lead → member)
            try {
                app(\App\Services\EnquiryService::class)->autoConvertByPhone($pid, $user->phone_number, $user->id, $this->currentUser());
            } catch (\Throwable $e) {
                \Log::info('Enquiry auto-convert skipped: ' . $e->getMessage());
            }

            // Return rich response
            $user->load('traineeDetails.membership');

            return $this->success([
                'member' => $user,
                'invoice' => $invoice,
                'invoice_total' => $totalAmount ?? 0,
                'invoice_paid' => $paidAmount ?? 0,
                'invoice_due' => isset($totalAmount, $paidAmount) ? max(0, $totalAmount - $paidAmount) : 0,
                'message' => 'Member added successfully. Welcome WhatsApp sent (if configured).',
                'whatsapp_sent' => !empty($user->phone_number),
            ], 'Member created', 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return $this->error('Failed to add member: ' . $e->getMessage(), 500);
        }
    }

    public function show(int $id): JsonResponse
    {
        $parentIds = $this->getGymParentIds();
        $currentUser = $this->currentUser();

        if ($currentUser->type === 'staff' && !$this->hasStaffPermission('members.view')) {
            return $this->error('Permission denied', 403);
        }

        if ($currentUser->type === 'trainee' && $currentUser->id != $id) {
            return $this->error('Forbidden', 403);
        }

        $user = User::where('id', $id)
            ->whereIn('parent_id', $parentIds)
            ->with(['traineeDetails.membership', 'trainerDetails'])
            ->first();

        if (!$user) {
            return $this->error('Member not found', 404);
        }

        if ($user->traineeDetails) {
            $user->trainee_status = $user->traineeDetails->status;
            $user->membership_expiry_date = $user->traineeDetails->membership_expiry_date;
            $user->membership_start_date = $user->traineeDetails->membership_start_date;
            $user->plan_name = $user->traineeDetails->membership ? $user->traineeDetails->membership->title : null;
            // Server-computed renewal start (single rule for app + web).
            $user->renewal_start_date = \App\Support\RenewalDate::startFor($user->traineeDetails->membership_expiry_date)->toDateString();
            // Offer snapshot applied on last purchase/renew (0 when none).
            $user->bonus_days_applied = (int) ($user->traineeDetails->bonus_days_applied ?? 0);
            $user->offer_label = $user->traineeDetails->offer_label ?? null;
            // Edit Member reads root keys from this response.
            $user->address = $user->traineeDetails->address;
            $user->city = $user->traineeDetails->city;
            $user->gender = $user->traineeDetails->gender;
            $user->left_at = $user->traineeDetails->left_at;
            $user->left_reason = $user->traineeDetails->left_reason;
            $user->left_note = $user->traineeDetails->left_note;
        }
        $user->is_left = $user->type === User::TYPE_LEFT_MEMBER;
        // Mark-as-left is only offered for expired (or never-started) current members.
        $expiry = $user->traineeDetails?->membership_expiry_date;
        $user->can_mark_left = !$user->is_left && $user->type === 'trainee'
            && (!$expiry || \Carbon\Carbon::parse($expiry)->endOfDay()->isPast());

        // === RICH DATA for Member Details screen (invoices, transactions, health, attendance) ===
        $invoices = \App\Models\Invoice::where('user_id', $id)
            ->whereIn('parent_id', $parentIds)
            ->with('items', 'payments')
            ->orderBy('created_at', 'desc')
            ->limit(20)
            ->get();

        $transactions = \App\Models\InvoicePayment::whereHas('invoice', function($q) use ($id, $parentIds) {
                $q->where('user_id', $id)->whereIn('parent_id', $parentIds);
            })
            ->orderBy('created_at', 'desc')
            ->limit(20)
            ->get();

        $healthRecords = \App\Models\Health::where('user_id', $id)
            ->orderBy('measurement_date', 'desc')
            ->limit(10)
            ->get();

        $attendanceHistory = \App\Models\Attendance::where('user_id', $id)
            ->whereIn('parent_id', $parentIds)
            ->orderBy('date', 'desc')
            ->limit(15)
            ->get()
            ->map(function($a) {
                return [
                    'date' => $a->date,
                    'checked_in_time' => $a->checked_in_time,
                    'checked_out_time' => $a->checked_out_time,
                    'notes' => $a->notes,
                ];
            });

        $documents = \App\Models\MemberDocument::where('user_id', $id)->get();
        $hasFront = $documents->contains(fn($d) => $d->doc_type === 'aadhaar_front');
        $hasBack = $documents->contains(fn($d) => $d->doc_type === 'aadhaar_back');

        $userData = $user->toArray();
        // Outstanding balance across ALL invoices (not just the 20 listed below).
        $userData['total_due'] = round((float) ($this->totalDueByUser([$id], $parentIds)[$id] ?? 0), 2);
        $userData['invoices'] = $invoices;
        $userData['transactions'] = $transactions;
        $userData['health_records'] = $healthRecords;
        $userData['attendance_history'] = $attendanceHistory;
        $userData['documents'] = $documents;
        $userData['has_aadhaar'] = $hasFront || $hasBack;
        $userData['has_aadhaar_front'] = $hasFront;
        $userData['has_aadhaar_back'] = $hasBack;
        $userData['has_aadhaar_complete'] = $hasFront && $hasBack;

        return $this->success(['member' => $userData]);
    }

    /**
     * PERMANENT SAFE UPDATE
     */
    public function update(Request $request, int $id): JsonResponse
    {
        if (!$this->canPerformGymAction('members.edit')) {
            return $this->error('Permission denied', 403);
        }

        $parentIds = $this->getGymParentIds();
        $pid = $this->getParentId();

        $user = User::where('id', $id)
            ->whereIn('parent_id', $parentIds)
            ->first();

        if (!$user) {
            return $this->error('Member not found', 404);
        }

        DB::beginTransaction();
        try {
            $userUpdates = $request->only(['name', 'email', 'phone_number', 'is_active']);
            if (array_key_exists('phone_number', $userUpdates)) {
                $phoneIdentity = app(PhoneIdentityService::class);
                try {
                    $userUpdates['phone_number'] = $phoneIdentity->requireAvailable($userUpdates['phone_number'], (int) $user->id);
                } catch (\InvalidArgumentException $e) {
                    DB::rollBack();
                    return $this->error($e->getMessage(), 400);
                }
            }
            if (!empty($userUpdates)) {
                $user->update($userUpdates);
            }

            $trainee = $user->traineeDetails;
            $traineeData = [];

            $fields = ['address', 'city', 'gender', 'membership_plan', 'trainer_assign', 'membership_start_date', 'membership_expiry_date', 'category', 'status'];
            foreach ($fields as $f) {
                if ($request->has($f)) {
                    $traineeData[$f] = $request->input($f);
                }
            }

            if (!empty($traineeData)) {
                if ($trainee) {
                    $trainee->update($traineeData);
                } else {
                    if ($request->has('membership_plan')) {
                        $traineeData['user_id'] = $id;
                        $traineeData['trainee_id'] = $id;
                        $traineeData['parent_id'] = $pid;
                        TraineeDetail::create($traineeData);
                    }
                }
            }

            DB::commit();
            return $this->success([], 'Member updated successfully');
        } catch (\Exception $e) {
            DB::rollBack();
            return $this->error('Failed to update: ' . $e->getMessage(), 500);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        if (!$this->canPerformGymAction('members.delete')) {
            return $this->error('Permission denied', 403);
        }

        $parentIds = $this->getGymParentIds();
        $user = User::where('id', $id)->whereIn('parent_id', $parentIds)->first();
        if (!$user) return $this->error('Member not found', 404);

        $user->update(['is_active' => !$user->is_active]);
        return $this->success([], 'Member status toggled');
    }

    public function hardDelete(int $id): JsonResponse
    {
        if (!$this->canPerformGymAction('members.delete')) {
            return $this->error('Permission denied', 403);
        }

        $parentIds = $this->getGymParentIds();
        $user = User::where('id', $id)
            ->where('type', 'trainee')
            ->whereIn('parent_id', $parentIds)
            ->first();
        if (!$user) return $this->error('Member not found', 404);

        try {
            DB::transaction(function () use ($user, $parentIds) {
                $userId = (int) $user->id;

                $safeDelete = function (string $table, string $col, $val, $extra = null) {
                    try {
                        if (!\Schema::hasTable($table)) return;
                        $q = DB::table($table)->where($col, $val);
                        if ($extra) $extra($q);
                        $q->delete();
                    } catch (\Throwable $e) {
                        \Log::warning("Safe delete failed for $table: ".$e->getMessage());
                    }
                };

                // Finance: payments/items must be deleted before their invoices.
                try {
                    $invoiceIds = Invoice::where('user_id', $userId)->whereIn('parent_id', $parentIds)->pluck('id');
                    if ($invoiceIds->isNotEmpty()) {
                        DB::table('invoice_payments')->whereIn('invoice_id', $invoiceIds)->delete();
                        DB::table('invoice_items')->whereIn('invoice_id', $invoiceIds)->delete();
                        Invoice::whereIn('id', $invoiceIds)->delete();
                    }
                    // Also catch orphan invoices without parent_id scoping
                    DB::table('invoices')->where('user_id', $userId)->delete();
                } catch (\Throwable $e) {
                    \Log::warning('Invoice cleanup failed: '.$e->getMessage());
                }

                // Unlock assigned lockers before deleting assignment history.
                try {
                    $lockerIds = DB::table('assign_lockers')->where('user_id', $userId)->pluck('locker_id');
                    if ($lockerIds->isNotEmpty() && \Schema::hasTable('lockers')) {
                        DB::table('lockers')->whereIn('id', $lockerIds)->update(['available' => true]);
                    }
                    $safeDelete('assign_lockers', 'user_id', $userId);
                } catch (\Throwable $e) {}

                // Workouts are assigned directly to the member.
                try {
                    if (\Schema::hasTable('workouts')) {
                        DB::table('workouts')->where('assign_id', $userId)->delete();
                        // Also check user_id column variant for older installs
                        if (\Schema::hasColumn('workouts', 'user_id')) {
                            DB::table('workouts')->where('user_id', $userId)->delete();
                        }
                    }
                } catch (\Throwable $e) {}

                $safeDelete('attendances', 'user_id', $userId);
                $safeDelete('healths', 'user_id', $userId);
                $safeDelete('class_assigns', 'assign_id', $userId);
                $safeDelete('freeze_membership_logs', 'trainee_id', $userId);
                $safeDelete('app_notifications', 'user_id', $userId);
                $safeDelete('device_tokens', 'user_id', $userId);
                $safeDelete('notification_preferences', 'user_id', $userId);
                $safeDelete('push_delivery_logs', 'user_id', $userId);
                $safeDelete('web_login_tokens', 'user_id', $userId);
                $safeDelete('activity_logs', 'user_id', $userId);
                $safeDelete('bug_reports', 'user_id', $userId);
                // personal_access_tokens for Sanctum
                try {
                    if (\Schema::hasTable('personal_access_tokens')) {
                        DB::table('personal_access_tokens')
                            ->where('tokenable_id', $userId)
                            ->where('tokenable_type', User::class)
                            ->delete();
                    }
                } catch (\Throwable $e) {}

                // Aadhaar documents cleanup - file delete outside DB delete
                try {
                    if (\Schema::hasTable('member_documents')) {
                        $docs = DB::table('member_documents')->where('user_id', $userId)->get();
                        foreach ($docs as $doc) {
                            try { \Illuminate\Support\Facades\File::delete(public_path('uploads/' . ltrim($doc->file_path ?? '', '/'))); } catch (\Throwable $e) {}
                        }
                        DB::table('member_documents')->where('user_id', $userId)->delete();
                    }
                } catch (\Throwable $e) {}

                $safeDelete('member_diets', 'user_id', $userId);
                // Some installs have bmi_records, member_bmi etc
                $safeDelete('bmi_records', 'user_id', $userId);
                $safeDelete('member_bmi', 'user_id', $userId);

                $safeDelete('trainee_details', 'user_id', $userId);
                $safeDelete('trainer_details', 'user_id', $userId);

                // Remove every active app token before permanently removing user.
                try { $user->tokens()->delete(); } catch (\Throwable $e) {}

                $user->delete();
            });

            return $this->success([], 'Member and all related records deleted permanently');
        } catch (\Throwable $e) {
            \Log::error('Hard member delete failed', ['user_id' => $id, 'error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            // Return actual error in debug/app_debug for easier troubleshooting in app
            $msg = config('app.debug') ? 'Delete failed: '.$e->getMessage() : 'Could not delete member records safely. Nothing was deleted.';
            return $this->error($msg, 500);
        }
    }

    public function renew(Request $request, int $id): JsonResponse
    {
        if (!$this->canPerformGymAction('members.renew')) {
            return $this->error('Permission denied', 403);
        }

        $parentIds = $this->getGymParentIds();
        $pid = $this->getParentId();

        $user = User::where('id', $id)
            ->whereIn('parent_id', $parentIds)
            ->with('traineeDetails')
            ->first();

        if (!$user || !$user->traineeDetails) {
            return $this->error('Member not found', 404);
        }

        $validated = $request->validate([
            'membership_plan' => 'required|integer|exists:memberships,id',
            'membership_start_date' => 'nullable|date',
            'membership_expiry_date' => 'nullable|date',
            'paid_amount' => 'nullable|numeric|min:0',
            'payment_method' => 'nullable|string',
            'discount_amount' => 'nullable|numeric|min:0',
            // Split payments (same shape as store): [{amount, payment_type}]
            'payments' => 'nullable|array',
            'payments.*.amount' => 'required_with:payments|numeric|min:0.01',
            'payments.*.payment_type' => 'nullable|string|max:30',
        ]);

        $membership = Membership::find($validated['membership_plan']);
        if (!$membership) {
            return $this->error('Plan not found', 404);
        }

        // Start date rule (shared with web panel + app, see App\Support\RenewalDate):
        //   expiring / expired ≤ 1 month → day after expiry; expired > 1 month → today.
        // The rule above only picks the DEFAULT. Owners may backdate a renewal
        // (e.g. member paid yesterday) — the only hard floor is the day after the
        // current expiry, so periods never overlap.
        $defaultStart = \App\Support\RenewalDate::startFor($user->traineeDetails->membership_expiry_date);
        $floor = \App\Support\RenewalDate::earliestFor($user->traineeDetails->membership_expiry_date);
        $requestedStart = !empty($validated['membership_start_date'])
            ? \Carbon\Carbon::parse($validated['membership_start_date'])->startOfDay()
            : $defaultStart;
        if ($floor && $requestedStart->lt($floor)) {
            return $this->error('Renewal start date cannot be before ' . $floor->format('d M Y') . ' (current plan ends ' . $floor->copy()->subDay()->format('d M Y') . ').', 422);
        }
        $start = $requestedStart->toDateString();
        $computed = \App\Support\PlanExpiry::compute($start, $membership);
        $expiry = $computed['expiry'];

        // Discount (optional) — same rule as add-member: cannot exceed plan price.
        $planAmount = (float) ($membership->amount ?? 0);
        $discountAmount = round((float) ($validated['discount_amount'] ?? 0), 2);
        if ($discountAmount > $planAmount) {
            return $this->error('Discount cannot exceed plan amount ₹' . number_format($planAmount, 0), 422);
        }
        $totalAmount = max(0, $planAmount - $discountAmount);
        // Payment parts: explicit split rows win; otherwise one row from paid_amount + payment_method.
        $paymentRows = collect($validated['payments'] ?? [])
            ->map(fn($p) => ['amount' => round((float) ($p['amount'] ?? 0), 2), 'payment_type' => $p['payment_type'] ?? 'cash'])
            ->filter(fn($p) => $p['amount'] > 0)
            ->values()
            ->all();
        $paid = round(array_sum(array_column($paymentRows, 'amount')), 2);
        if ($paid <= 0) {
            $paid = round((float) ($validated['paid_amount'] ?? 0), 2);
            $paymentRows = $paid > 0 ? [['amount' => $paid, 'payment_type' => $validated['payment_method'] ?? 'cash']] : [];
        }
        if ($paid > $totalAmount) {
            return $this->error('Paid amount cannot exceed payable amount ₹' . number_format($totalAmount, 0), 422);
        }

        $user->traineeDetails->update([
            'membership_plan' => $membership->id,
            'membership_start_date' => $start,
            'membership_expiry_date' => $expiry,
            'status' => 1,
            ...\App\Support\PlanExpiry::snapshot($computed),
        ]);

        // Renewal invoice must be dated today, with no due date. The invoice
        // item is the plan price (minus discount line); payment can be full or partial.
        if ($paid > 0 || $planAmount > 0) {
            $maxInvoiceId = Invoice::whereIn('parent_id', $this->getGymParentIds())->max('invoice_id') ?? 0;
            $nextInvoiceNumber = $maxInvoiceId + 1;
            $status = $paid >= $totalAmount && $totalAmount > 0 ? 'paid' : ($paid > 0 ? 'partial' : ($totalAmount == 0 ? 'paid' : 'unpaid'));

            $invoice = Invoice::create([
                'invoice_id'       => $nextInvoiceNumber,
                'user_id'          => $user->id,
                'parent_id'        => $pid,
                'invoice_date'     => now('Asia/Kolkata')->toDateString(),
                'invoice_due_date' => null,
                'status'           => $status,
                'notes'            => 'Membership renewal',
            ]);

            InvoiceItem::create([
                'invoice_id'  => $invoice->id,
                'type_id'     => $membership->id,
                'title'       => ($membership->title ?? 'Membership') . ' (Renewal)',
                'amount'      => $planAmount,
                'description' => $computed['bonus_days'] > 0
                    ? 'Renewal payment · ' . ($computed['offer_label'] ? $computed['offer_label'] . ': ' : '') . '+' . $computed['bonus_days'] . ' days free'
                    : 'Renewal payment',
            ]);

            if ($discountAmount > 0) {
                InvoiceItem::create([
                    'invoice_id'  => $invoice->id,
                    'type_id'     => 0,
                    'title'       => 'Discount',
                    'amount'      => -1 * $discountAmount,
                    'description' => 'Discount applied on renewal',
                ]);
            }

            foreach ($paymentRows as $row) {
                InvoicePayment::create([
                    'invoice_id'   => $invoice->id,
                    'amount'       => $row['amount'],
                    'payment_type' => $row['payment_type'],
                    'payment_date' => now('Asia/Kolkata')->toDateString(),
                    'parent_id'    => $pid,
                    'notes'        => 'Renewal payment',
                ]);
            }
        }

        // NUCLEAR SAFE notification (pure raw SQL)
        try {
            \DB::insert(
                "INSERT INTO app_notifications (parent_id, user_id, title, message, type) VALUES (?, ?, ?, ?, ?)",
                [
                    $pid,
                    $user->id,
                    'Membership Renewed',
                    $user->name . ' renewed membership',
                    'member'
                ]
            );
        } catch (\Throwable $e) {}

        // Send WhatsApp renewal message
        try {
            $whatsapp = new WhatsAppService();
            if ($whatsapp->isConfigured() && !empty($user->phone_number)) {
                $gymName = \App\Models\Setting::getValue('company_name', $pid, 'Your Gym');
                $whatsapp->sendMemberRenew(
                    $user->phone_number,
                    $user->name,
                    $gymName,
                    $expiry,
                    $paid,
                    $pid
                );
            }
        } catch (\Exception $e) {
            \Log::info('Renewal WhatsApp failed (non-blocking): ' . $e->getMessage());
        }

        $user->load('traineeDetails.membership');

        return $this->success([
            'member' => $user,
            'message' => 'Membership renewed successfully',
            'whatsapp_sent' => !empty($user->phone_number),
        ]);
    }

    public function freeze(Request $request, int $id): JsonResponse
    {
        if (!$this->canPerformGymAction('members.freeze')) {
            return $this->error('Permission denied', 403);
        }

        $parentIds = $this->getGymParentIds();
        $user = User::where('id', $id)->whereIn('parent_id', $parentIds)->first();
        if (!$user || !$user->traineeDetails) return $this->error('Member not found', 404);

        $user->traineeDetails->update(['status' => 3]);
        return $this->success([], 'Membership frozen');
    }

    public function unfreeze(int $id): JsonResponse
    {
        if (!$this->canPerformGymAction('members.freeze')) {
            return $this->error('Permission denied', 403);
        }

        $parentIds = $this->getGymParentIds();
        $user = User::where('id', $id)->whereIn('parent_id', $parentIds)->first();
        if (!$user || !$user->traineeDetails) return $this->error('Member not found', 404);

        $user->traineeDetails->update(['status' => 1]);
        return $this->success([], 'Membership unfrozen');
    }

    // ───────────────────────────── Member left / rejoin ─────────────────────────────

    /**
     * Mark an expired member as LEFT. Keeps all history; hides the member from
     * every list/count/reminder; frees the phone number; disables member login.
     */
    public function leave(Request $request, int $id): JsonResponse
    {
        if (!$this->canPerformGymAction('members.edit')) {
            return $this->error('Permission denied', 403);
        }

        $parentIds = $this->getGymParentIds();
        $user = User::where('id', $id)->where('type', 'trainee')->whereIn('parent_id', $parentIds)->first();
        if (!$user || !$user->traineeDetails) {
            return $this->error('Member not found', 404);
        }

        $details = $user->traineeDetails;
        $expiry = $details->membership_expiry_date;
        if ($expiry && \Carbon\Carbon::parse($expiry)->endOfDay()->isFuture()) {
            return $this->error('Only expired members can be marked as left. This membership is still active till ' . \Carbon\Carbon::parse($expiry)->format('d M Y') . '.', 422);
        }

        $reason = strtolower(trim((string) $request->input('reason', '')));
        if ($reason !== '' && !in_array($reason, TraineeDetail::LEFT_REASONS, true)) {
            $reason = 'other';
        }
        $note = trim((string) $request->input('note', ''));

        DB::transaction(function () use ($user, $details, $reason, $note) {
            $details->update([
                'status'      => TraineeDetail::STATUS_LEFT,
                'left_at'     => now('Asia/Kolkata'),
                'left_reason' => $reason ?: null,
                'left_note'   => $note !== '' ? mb_substr($note, 0, 255) : null,
                'left_by'     => $this->currentUser()?->id,
            ]);

            $update = ['type' => User::TYPE_LEFT_MEMBER, 'is_active' => false];
            if (Schema::hasColumn('users', 'fcm_token')) {
                $update['fcm_token'] = null;
            }
            DB::table('users')->where('id', $user->id)->update($update);
            $user->tokens()->delete();
        });

        return $this->success(['member_id' => $user->id], $user->name . ' marked as left');
    }

    /**
     * Bulk "Mark as Left": every member whose membership expired more than
     * {days} days ago (30 / 60 / 90 / 120). Frozen members are skipped.
     *
     * GET  /members/bulk-leave?days=60            → preview {count, members[]}
     * POST /members/bulk-leave {days, reason?}    → performs, returns {count}
     */
    public function bulkLeave(Request $request): JsonResponse
    {
        if (!$this->canPerformGymAction('members.edit')) {
            return $this->error('Permission denied', 403);
        }

        $days = (int) $request->input('days', 60);
        if (!in_array($days, [30, 60, 90, 120, 180], true)) {
            return $this->error('days must be one of 30, 60, 90, 120, 180', 422);
        }

        $parentIds = $this->getGymParentIds();
        $cutoff = now('Asia/Kolkata')->subDays($days)->toDateString();

        $query = TraineeDetail::whereIn('parent_id', $parentIds)
            ->whereNotIn('status', [TraineeDetail::STATUS_FROZEN, TraineeDetail::STATUS_LEFT])
            ->whereNotNull('membership_expiry_date')
            ->where('membership_expiry_date', '<', $cutoff)
            ->whereHas('user', fn ($q) => $q->where('type', 'trainee'))
            ->with('user:id,name,phone_number');

        if ($request->isMethod('get') || $request->boolean('preview')) {
            $rows = $query->orderBy('membership_expiry_date')->get();
            return $this->success([
                'days'    => $days,
                'cutoff'  => $cutoff,
                'count'   => $rows->count(),
                'members' => $rows->map(fn ($d) => [
                    'id'          => $d->user_id,
                    'name'        => $d->user?->name,
                    'phone_number'=> $d->user?->phone_number,
                    'expiry_date' => $d->membership_expiry_date,
                ])->values(),
            ]);
        }

        $reason = strtolower(trim((string) $request->input('reason', '')));
        if ($reason !== '' && !in_array($reason, TraineeDetail::LEFT_REASONS, true)) {
            $reason = 'other';
        }
        $note = 'Bulk: expired more than ' . $days . ' days';
        $by = $this->currentUser()?->id;
        $hasFcm = Schema::hasColumn('users', 'fcm_token');

        $count = 0;
        DB::transaction(function () use ($query, $reason, $note, $by, $hasFcm, &$count) {
            foreach ($query->get() as $details) {
                $details->update([
                    'status'      => TraineeDetail::STATUS_LEFT,
                    'left_at'     => now('Asia/Kolkata'),
                    'left_reason' => $reason ?: null,
                    'left_note'   => $note,
                    'left_by'     => $by,
                ]);
                $update = ['type' => User::TYPE_LEFT_MEMBER, 'is_active' => false];
                if ($hasFcm) {
                    $update['fcm_token'] = null;
                }
                DB::table('users')->where('id', $details->user_id)->update($update);
                DB::table('personal_access_tokens')
                    ->where('tokenable_type', User::class)
                    ->where('tokenable_id', $details->user_id)
                    ->delete();
                $count++;
            }
        });

        return $this->success(['count' => $count, 'days' => $days], $count . ' member' . ($count === 1 ? '' : 's') . ' marked as left');
    }

    /**
     * Rejoin: bring a LEFT member back as a current member with full history.
     * Membership stays expired until the owner renews/assigns a plan.
     * Fails if the phone number has since been given to another account.
     */
    public function rejoin(int $id): JsonResponse
    {
        if (!$this->canPerformGymAction('members.edit')) {
            return $this->error('Permission denied', 403);
        }

        $parentIds = $this->getGymParentIds();
        $user = User::where('id', $id)->where('type', User::TYPE_LEFT_MEMBER)->whereIn('parent_id', $parentIds)->first();
        if (!$user || !$user->traineeDetails) {
            return $this->error('Left member not found', 404);
        }

        $phones = app(PhoneIdentityService::class);
        $normalized = $phones->normalize($user->phone_number);
        if ($normalized && !$phones->isAvailable($normalized, $user->id)) {
            return $this->error('This phone number is now used by another account. Add the member with a different number instead.', 409);
        }

        DB::transaction(function () use ($user) {
            $user->traineeDetails->update([
                'status'      => TraineeDetail::STATUS_EXPIRED,
                'left_at'     => null,
                'left_reason' => null,
                'left_note'   => null,
                'left_by'     => null,
            ]);
            DB::table('users')->where('id', $user->id)->update(['type' => 'trainee', 'is_active' => true]);
        });

        return $this->success(['member_id' => $user->id], $user->name . ' rejoined. Assign a new plan to activate the membership.');
    }

    /**
     * Add Member phone check. Returns whether the number is free and, if a LEFT
     * member of this gym used it before, who — so the app can offer "Rejoin".
     */
    public function checkPhone(Request $request): JsonResponse
    {
        if (!$this->canPerformGymAction('members.view')) {
            return $this->error('Permission denied', 403);
        }

        $phones = app(PhoneIdentityService::class);
        $normalized = $phones->normalize($request->input('phone'));
        if ($normalized === null) {
            return $this->error('Phone must be a valid 10-digit Indian mobile number', 400);
        }

        $available = $phones->isAvailable($normalized);
        $left = $available ? $phones->leftMemberFor($normalized, $this->getGymParentIds()) : null;

        return $this->success([
            'phone'       => $normalized,
            'available'   => $available,
            'message'     => $available ? null : PhoneIdentityService::DUPLICATE_MESSAGE,
            'left_member' => $left ? [
                'id'          => $left->id,
                'name'        => $left->name,
                'left_at'     => optional($left->traineeDetails?->left_at)->toDateString(),
                'left_reason' => $left->traineeDetails?->left_reason,
                'plan_name'   => null,
                'photo_url'   => $left->profile_photo_url ?? null,
            ] : null,
        ]);
    }

    /** @deprecated use App\Support\PlanExpiry (kept for any legacy caller; duration only, no offer). */
    private function calculateExpiry(string $startDate, string $package): string
    {
        return \App\Support\PlanExpiry::base($startDate, $package)->toDateString();
    }
}
