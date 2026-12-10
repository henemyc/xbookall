<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\PlanExpiry;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * One-off repair for the "half-yearly = 12 months / 1 month" bug.
 *
 * Lists every active member whose stored membership_expiry_date does not equal
 * start + plan duration (+ bonus days applied) and lets Super Admin fix them
 * in one click. Safe to run repeatedly — once fixed, rows disappear.
 */
class ExpiryRepairController extends Controller
{
    public function index(Request $request)
    {
        $onlyHalf = $request->boolean('only_half', true);
        $rows = $this->findMismatches($onlyHalf);

        return view('admin.expiry-repair.index', [
            'rows'     => $rows,
            'onlyHalf' => $onlyHalf,
        ]);
    }

    public function fix(Request $request)
    {
        $ids = array_filter(array_map('intval', (array) $request->input('ids', [])));
        $onlyHalf = $request->boolean('only_half', true);

        $rows = $this->findMismatches($onlyHalf);
        if ($ids) {
            $rows = $rows->whereIn('trainee_detail_id', $ids);
        }

        $fixed = 0;
        foreach ($rows as $r) {
            DB::table('trainee_details')->where('id', $r->trainee_detail_id)->update([
                'membership_expiry_date' => $r->correct_expiry,
                'updated_at' => now(),
            ]);
            // Status: active if the corrected expiry is today or later, else expired.
            $status = Carbon::parse($r->correct_expiry)->gte(now('Asia/Kolkata')->startOfDay()) ? 1 : 2;
            if ((int) $r->status !== 4 && (int) $r->status !== 3) {
                DB::table('trainee_details')->where('id', $r->trainee_detail_id)->update(['status' => $status]);
            }
            $fixed++;
        }

        return redirect()->route('admin.expiry-repair.index', ['only_half' => $onlyHalf ? 1 : 0])
            ->with('success', "Corrected expiry date for {$fixed} member" . ($fixed === 1 ? '' : 's') . '.');
    }

    /**
     * @return \Illuminate\Support\Collection<int, object{trainee_detail_id:int,member:string,gym:string,plan:string,package:string,start:string,stored_expiry:string,correct_expiry:string,diff_days:int,status:int}>
     */
    private function findMismatches(bool $onlyHalf)
    {
        $q = DB::table('trainee_details as td')
            ->join('users as u', 'u.id', '=', 'td.user_id')
            ->join('memberships as m', 'm.id', '=', 'td.membership_plan')
            ->leftJoin('users as g', 'g.id', '=', 'td.parent_id')
            ->leftJoin('settings as gs', function ($j) {
                $j->on('gs.parent_id', '=', 'td.parent_id')->where('gs.name', '=', 'company_name');
            })
            ->where('u.type', 'trainee')
            ->whereNotNull('td.membership_start_date')
            ->whereNotNull('td.membership_expiry_date')
            ->select([
                'td.id as trainee_detail_id', 'td.status', 'td.membership_start_date', 'td.membership_expiry_date',
                'td.bonus_days_applied', 'u.name as member', 'm.title as plan', 'm.package',
                DB::raw('COALESCE(NULLIF(gs.value, ""), g.name) as gym'),
            ]);

        if ($onlyHalf) {
            $q->where(function ($w) {
                $w->where('m.package', 'like', '%half%')->orWhere('m.package', 'like', '%6%');
            });
        }

        $out = collect();
        foreach ($q->orderByDesc('td.id')->limit(2000)->get() as $r) {
            try {
                $base    = PlanExpiry::base($r->membership_start_date, $r->package);
                $correct = $base->copy()->addDays((int) ($r->bonus_days_applied ?? 0))->toDateString();
            } catch (\Throwable $e) {
                continue;
            }
            $stored = Carbon::parse($r->membership_expiry_date)->toDateString();
            if ($stored === $correct) continue;

            $out->push((object) [
                'trainee_detail_id' => (int) $r->trainee_detail_id,
                'status'            => (int) $r->status,
                'member'            => $r->member,
                'gym'               => $r->gym ?? '—',
                'plan'              => $r->plan,
                'package'           => $r->package,
                'start'             => Carbon::parse($r->membership_start_date)->toDateString(),
                'stored_expiry'     => $stored,
                'correct_expiry'    => $correct,
                'diff_days'         => Carbon::parse($correct)->diffInDays(Carbon::parse($stored), false),
            ]);
        }
        return $out;
    }
}
