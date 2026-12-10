<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\BaseController;
use App\Models\AppBanner;
use App\Models\BrandedApp;
use App\Models\SubscriptionTier;
use App\Models\User;
use App\Services\BannerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Super Admin: dashboard hero slider banners (image / text) with audience targeting.
 */
class BannerController extends BaseController
{
    public function __construct(private BannerService $svc)
    {
    }

    public function index(Request $request)
    {
        $ready = $this->svc->ready();
        $banners = $ready ? AppBanner::orderByDesc('pinned')->orderBy('sort_order')->orderByDesc('id')->get() : collect();

        $stats = [];
        if ($ready && Schema::hasTable('app_banner_stats')) {
            $rows = DB::table('app_banner_stats')->selectRaw('banner_id, SUM(impressions) i, SUM(taps) t')->groupBy('banner_id')->get();
            foreach ($rows as $r) $stats[$r->banner_id] = ['i' => (int) $r->i, 't' => (int) $r->t];
        }

        // "Preview as gym"
        $preview = null; $previewGym = null;
        if ($ready && $request->filled('preview_gym')) {
            $previewGym = User::whereIn('type', ['admin', 'owner'])->find((int) $request->preview_gym);
            if ($previewGym) $preview = $this->svc->explainFor($previewGym);
        }

        return view('admin.banners.index', [
            'ready'      => $ready,
            'banners'    => $banners,
            'stats'      => $stats,
            'gyms'       => $this->gyms(),
            'preview'    => $preview,
            'previewGym' => $previewGym,
            'audience'   => fn (AppBanner $b) => $this->audienceSummary($b),
        ]);
    }

    public function create()
    {
        return view('admin.banners.form', $this->formData(new AppBanner(['type' => 'image', 'gradient' => 'fire', 'is_active' => true, 'frequency' => 'always'])));
    }

    public function edit(AppBanner $banner)
    {
        return view('admin.banners.form', $this->formData($banner));
    }

    public function store(Request $request)
    {
        $banner = new AppBanner();
        return $this->save($request, $banner, 'Banner created.');
    }

    public function update(Request $request, AppBanner $banner)
    {
        return $this->save($request, $banner, 'Banner updated.');
    }

    public function toggle(AppBanner $banner)
    {
        $banner->update(['is_active' => !$banner->is_active]);
        BannerService::forgetCache();
        return back()->with('success', $banner->is_active ? 'Banner is live.' : 'Banner paused.');
    }

    public function destroy(AppBanner $banner)
    {
        $this->deleteImage($banner->image_path);
        $banner->delete();
        BannerService::forgetCache();
        return redirect()->route('admin.banners.index')->with('success', 'Banner deleted.');
    }

    // ------------------------------------------------------------------ helpers

    private function save(Request $request, AppBanner $banner, string $msg)
    {
        $data = $request->validate([
            'name'         => 'required|string|max:120',
            'type'         => 'required|in:image,text',
            'image'        => 'nullable|image|mimes:jpg,jpeg,png,webp|max:600',
            'title'        => 'nullable|string|max:120',
            'subtitle'     => 'nullable|string|max:255',
            'button_label' => 'nullable|string|max:40',
            'gradient'     => 'nullable|string|max:40',
            'icon'         => 'nullable|string|max:60',
            'action_type'  => 'required|in:none,route,url',
            'action_value' => 'nullable|string|max:255',
            'pinned'       => 'nullable|boolean',
            'is_active'    => 'nullable|boolean',
            'dismissible'  => 'nullable|boolean',
            'sort_order'   => 'nullable|integer|min:0|max:999',
            'frequency'    => 'required|in:always,daily,once',
            'starts_at'    => 'nullable|date',
            'ends_at'      => 'nullable|date|after_or_equal:starts_at',
            // targeting
            't_tiers'          => 'nullable|array',
            't_expiring'       => 'nullable|integer|min:1|max:365',
            't_trial_from'     => 'nullable|integer|min:1|max:60',
            't_trial_to'       => 'nullable|integer|min:1|max:60',
            't_age_min'        => 'nullable|integer|min:0|max:3650',
            't_age_max'        => 'nullable|integer|min:0|max:3650',
            't_branded'        => 'nullable|array',
            't_cities'         => 'nullable|string|max:500',
            't_include'        => 'nullable|array',
            't_exclude'        => 'nullable|array',
            't_roles'          => 'nullable|array',
            't_platforms'      => 'nullable|array',
            't_platforms.*'    => 'in:android,ios',
            't_min_version'    => 'nullable|string|max:20',
        ]);

        if ($data['type'] === 'image' && !$banner->image_path && !$request->hasFile('image')) {
            return back()->withInput()->with('error', 'Please upload a banner image.');
        }
        if ($data['action_type'] === 'url' && !filter_var($data['action_value'] ?? '', FILTER_VALIDATE_URL)) {
            return back()->withInput()->with('error', 'Please enter a valid URL for the tap action.');
        }

        if ($request->hasFile('image')) {
            $dir = public_path('uploads/banners');
            if (!is_dir($dir)) @mkdir($dir, 0755, true);
            if (!is_writable($dir)) {
                return back()->withInput()->with('error', 'Folder public/uploads/banners is not writable. Create it via file manager with permission 755.');
            }
            $file = $request->file('image');
            $name = 'banner-' . time() . '-' . mt_rand(100, 999) . '.' . strtolower($file->getClientOriginalExtension() ?: 'jpg');
            $file->move($dir, $name);
            $this->deleteImage($banner->image_path);
            $banner->image_path = 'uploads/banners/' . $name;
        }

        $targeting = array_filter([
            'tiers'                => array_values($data['t_tiers'] ?? []),
            'expiring_within_days' => $data['t_expiring'] ?? null,
            'trial_day_from'       => $data['t_trial_from'] ?? null,
            'trial_day_to'         => $data['t_trial_to'] ?? null,
            'gym_age_min_days'     => ($data['t_age_min'] ?? '') === '' ? null : $data['t_age_min'],
            'gym_age_max_days'     => ($data['t_age_max'] ?? '') === '' ? null : $data['t_age_max'],
            'branded_apps'         => array_values($data['t_branded'] ?? []),
            'cities'               => array_values(array_filter(array_map('trim', explode(',', (string) ($data['t_cities'] ?? ''))))),
            'include_gyms'         => array_values(array_map('intval', $data['t_include'] ?? [])),
            'exclude_gyms'         => array_values(array_map('intval', $data['t_exclude'] ?? [])),
            'roles'                => array_values($data['t_roles'] ?? []),
            'platforms'            => array_values($data['t_platforms'] ?? []),   // android / ios; empty = both
            'min_app_version'      => trim((string) ($data['t_min_version'] ?? '')) ?: null,
        ], fn ($v) => $v !== null && $v !== [] && $v !== '');

        $banner->fill([
            'name'         => $data['name'],
            'type'         => $data['type'],
            'title'        => $data['title'] ?? null,
            'subtitle'     => $data['subtitle'] ?? null,
            'button_label' => $data['button_label'] ?? null,
            'gradient'     => $data['gradient'] ?? 'fire',
            'icon'         => $data['icon'] ?? null,
            'action_type'  => $data['action_type'],
            'action_value' => $data['action_type'] === 'none' ? null : ($data['action_value'] ?? null),
            'pinned'       => $request->boolean('pinned'),
            'is_active'    => $request->boolean('is_active'),
            'dismissible'  => $request->boolean('dismissible'),
            'sort_order'   => (int) ($data['sort_order'] ?? 0),
            'frequency'    => $data['frequency'],
            'starts_at'    => $data['starts_at'] ?? null,
            'ends_at'      => $data['ends_at'] ?? null,
            'targeting'    => $targeting,
        ]);
        $banner->save();
        BannerService::forgetCache();

        return redirect()->route('admin.banners.index')->with('success', $msg);
    }

    private function deleteImage(?string $rel): void
    {
        if ($rel && str_starts_with($rel, 'uploads/banners/')) {
            $p = public_path($rel);
            if (is_file($p)) @unlink($p);
        }
    }

    private function formData(AppBanner $banner): array
    {
        $tiers = collect([['code' => 'trial', 'name' => 'Trial']]);
        if (Schema::hasTable('subscription_tiers')) {
            $tiers = $tiers->merge(SubscriptionTier::orderBy('sort_order')->get(['code', 'name'])->map(fn ($t) => ['code' => strtolower($t->code), 'name' => $t->name]));
        }
        $tiers->push(['code' => 'expired', 'name' => 'Expired']);

        $brandedApps = Schema::hasTable('branded_apps') ? BrandedApp::orderBy('name')->get(['id', 'name', 'package_name']) : collect();

        return [
            'banner'      => $banner,
            't'           => $banner->targeting ?? [],
            'tiers'       => $tiers,
            'brandedApps' => $brandedApps,
            'gyms'        => $this->gyms(),
            'gradients'   => AppBanner::GRADIENTS,
            'routes'      => AppBanner::ROUTES,
        ];
    }

    /** Gym owners with business name (settings.company_name). */
    private function gyms()
    {
        $gyms = DB::table('users')->whereIn('type', ['admin', 'owner'])->orderBy('name')->get(['id', 'name', 'phone_number']);
        if ($gyms->isNotEmpty() && Schema::hasTable('settings')) {
            $names = DB::table('settings')->where('name', 'company_name')->whereIn('parent_id', $gyms->pluck('id'))->pluck('value', 'parent_id');
            $gyms = $gyms->map(function ($g) use ($names) { $g->gym_name = trim((string) ($names[$g->id] ?? '')) ?: $g->name; return $g; })
                ->sortBy(fn ($g) => strtolower($g->gym_name))->values();
        } else {
            $gyms = $gyms->map(function ($g) { $g->gym_name = $g->name; return $g; });
        }
        return $gyms;
    }

    private function audienceSummary(AppBanner $b): string
    {
        $t = $b->targeting ?? [];
        $parts = [];
        if (!empty($t['tiers'])) $parts[] = implode('/', array_map('ucfirst', $t['tiers']));
        if (!empty($t['expiring_within_days'])) $parts[] = 'expiring ≤' . $t['expiring_within_days'] . 'd';
        if (!empty($t['trial_day_from']) || !empty($t['trial_day_to'])) $parts[] = 'trial day ' . ($t['trial_day_from'] ?? 1) . '–' . ($t['trial_day_to'] ?? '∞');
        if (isset($t['gym_age_min_days']) || isset($t['gym_age_max_days'])) $parts[] = 'gym age ' . ($t['gym_age_min_days'] ?? 0) . '–' . ($t['gym_age_max_days'] ?? '∞') . 'd';
        if (!empty($t['branded_apps'])) $parts[] = count($t['branded_apps']) . ' app(s)';
        if (!empty($t['cities'])) $parts[] = implode(', ', array_slice($t['cities'], 0, 3)) . (count($t['cities']) > 3 ? '…' : '');
        if (!empty($t['include_gyms'])) $parts[] = 'only ' . count($t['include_gyms']) . ' gym(s)';
        if (!empty($t['exclude_gyms'])) $parts[] = count($t['exclude_gyms']) . ' excluded';
        if (!empty($t['roles'])) $parts[] = implode('+', $t['roles']);
        if (!empty($t['platforms'])) $parts[] = implode('+', array_map(fn ($p) => $p === 'ios' ? 'iOS' : ucfirst($p), $t['platforms']));
        if (!empty($t['min_app_version'])) $parts[] = 'app ≥' . $t['min_app_version'];
        return $parts ? implode(' · ', $parts) : 'Everyone';
    }
}
