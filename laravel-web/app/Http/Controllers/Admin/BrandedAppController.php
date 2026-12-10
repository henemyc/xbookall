<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\BaseController;
use App\Models\BrandedApp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Super Admin: manage custom branded (white-label) app builds that share this
 * backend but need their own app-update version / download link.
 */
class BrandedAppController extends BaseController
{
    public function index()
    {
        $tableReady = Schema::hasTable('branded_apps');
        $canLinkGyms = $tableReady && Schema::hasColumn('users', 'branded_app_id');
        $apps = $tableReady
            ? ($canLinkGyms ? BrandedApp::withCount('gyms')->orderBy('name')->get() : BrandedApp::orderBy('name')->get())
            : collect();
        return view('admin.branded_apps.index', compact('apps', 'tableReady', 'canLinkGyms'));
    }

    public function create()
    {
        $app = new BrandedApp(['app_version' => '1.0.0', 'is_active' => true, 'force_update' => false]);
        return view('admin.branded_apps.form', compact('app') + $this->gymOptions($app));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $app = BrandedApp::create($data);
        $linked = $this->syncGyms($app, $request->input('gym_ids', []));
        return redirect()->route('admin.branded-apps.index')->with('success', 'Branded app added. ' . $linked);
    }

    public function edit(BrandedApp $brandedApp)
    {
        return view('admin.branded_apps.form', ['app' => $brandedApp] + $this->gymOptions($brandedApp));
    }

    public function update(Request $request, BrandedApp $brandedApp)
    {
        $brandedApp->update($this->validated($request, $brandedApp->id));
        $linked = $this->syncGyms($brandedApp, $request->input('gym_ids', []));
        return redirect()->route('admin.branded-apps.index')->with('success', 'Branded app updated. ' . $linked);
    }

    /** Gym owner accounts for the form select + currently linked ids. */
    private function gymOptions(BrandedApp $app): array
    {
        $waReady = Schema::hasTable('branded_apps') && Schema::hasColumn('branded_apps', 'whatsapp_enabled');
        $ready = Schema::hasColumn('users', 'branded_app_id');
        $gyms = $ready
            ? DB::table('users')->whereIn('type', ['admin', 'owner'])->orderBy('name')
                ->get(['id', 'name', 'email', 'phone_number', 'branded_app_id'])
            : collect();

        // Gym (business) name is stored in settings.company_name per owner.
        if ($gyms->isNotEmpty() && Schema::hasTable('settings')) {
            $names = DB::table('settings')->where('name', 'company_name')
                ->whereIn('parent_id', $gyms->pluck('id'))->pluck('value', 'parent_id');
            $gyms = $gyms->map(function ($g) use ($names) {
                $g->gym_name = trim((string) ($names[$g->id] ?? '')) ?: $g->name;
                return $g;
            })->sortBy(fn ($g) => strtolower($g->gym_name))->values();
        } else {
            $gyms = $gyms->map(function ($g) { $g->gym_name = $g->name; return $g; });
        }
        $linkedIds = $app->exists && $ready
            ? DB::table('users')->where('branded_app_id', $app->id)->pluck('id')->map(fn ($i) => (int) $i)->all()
            : [];
        return ['gyms' => $gyms, 'linkedIds' => $linkedIds, 'canLinkGyms' => $ready, 'waReady' => $waReady];
    }

    /** Make exactly the selected gyms point at this app; unlink the rest. */
    private function syncGyms(BrandedApp $app, $gymIds): string
    {
        if (!Schema::hasColumn('users', 'branded_app_id')) {
            return 'Gym linking skipped: users.branded_app_id column missing (run migration / SQL).';
        }
        $wanted = collect((array) $gymIds)->map(fn ($i) => (int) $i)->filter()->unique()->values()->all();
        // Unlink gyms previously pointing here that are no longer selected.
        DB::table('users')->where('branded_app_id', $app->id)->whereNotIn('id', $wanted ?: [0])->update(['branded_app_id' => null]);
        if (empty($wanted)) {
            return 'No gyms linked — only builds sending package name "' . $app->package_name . '" will get this config.';
        }
        $ids = $this->writeLink($wanted, $app->id);
        return 'Linked gym user ids: ' . implode(', ', $ids) . '. Force-close & reopen their app to apply.';
    }

    /**
     * Raw write of users.branded_app_id for the given owner ids AND any
     * duplicate owner accounts sharing their phone/email (legacy data), so the
     * app matches no matter which duplicate the token belongs to.
     * Returns all affected user ids.
     */
    private function writeLink(array $userIds, ?int $brandedAppId): array
    {
        $all = [];
        foreach ($userIds as $uid) {
            $u = DB::table('users')->where('id', $uid)->first(['id', 'email', 'phone_number']);
            if (!$u) {
                continue;
            }
            $all[] = (int) $u->id;
            $phone = preg_replace('/[^0-9]/', '', (string) $u->phone_number);
            if (strlen($phone) === 12 && str_starts_with($phone, '91')) {
                $phone = substr($phone, 2);
            }
            if ($phone !== '' || !empty($u->email)) {
                $dups = DB::table('users')->whereIn('type', ['admin', 'owner'])->where('id', '!=', $u->id)
                    ->where(function ($q) use ($u, $phone) {
                        if ($phone !== '') {
                            $q->where('phone_number', 'like', '%' . $phone);
                        }
                        if (!empty($u->email)) {
                            $q->orWhere('email', $u->email);
                        }
                    })->pluck('id')->map(fn ($i) => (int) $i)->all();
                $all = array_merge($all, $dups);
            }
        }
        $all = array_values(array_unique($all));
        if ($all) {
            DB::table('users')->whereIn('id', $all)->update(['branded_app_id' => $brandedAppId]);
        }
        return $all;
    }

    public function destroy(BrandedApp $brandedApp)
    {
        $brandedApp->delete();
        return redirect()->route('admin.branded-apps.index')->with('success', 'Branded app removed. That package will now fall back to the default app update settings.');
    }

    public function toggle(BrandedApp $brandedApp)
    {
        $brandedApp->update(['is_active' => !$brandedApp->is_active]);
        return redirect()->route('admin.branded-apps.index')->with('success', $brandedApp->is_active ? 'Branded app enabled.' : 'Branded app disabled — it will use default update settings.');
    }

    /**
     * Send a test WhatsApp template through this branded app's own sender.
     * Uses the values currently SAVED on the app (save first, then test).
     */
    public function whatsappTest(Request $request, BrandedApp $brandedApp, \App\Services\WhatsAppService $wa)
    {
        $request->validate([
            'test_phone' => 'required|string|max:20',
            'test_kind'  => 'nullable|in:member_welcome,member_renew,member_expired',
        ]);

        $result = $wa->sendBrandedTest($brandedApp, $request->input('test_phone'), $request->input('test_kind', 'member_welcome'));

        $back = redirect()->route('admin.branded-apps.edit', $brandedApp)->withFragment('whatsapp');
        if (!empty($result['success'])) {
            return $back->with('success', 'Test sent from ' . ($result['sender'] ?? 'branded number') . ' using template "' . ($result['template'] ?? '') . '". Message id: ' . ($result['message_id'] ?? ''));
        }
        return $back->with('error', 'Test failed: ' . ($result['error'] ?? 'unknown error') . (isset($result['template']) ? ' (template: ' . $result['template'] . ')' : ''));
    }

    private function validated(Request $request, ?int $ignoreId = null): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'package_name' => 'required|string|max:191|regex:/^[a-zA-Z][a-zA-Z0-9_]*(\.[a-zA-Z][a-zA-Z0-9_]*)+$/|unique:branded_apps,package_name' . ($ignoreId ? ',' . $ignoreId : ''),
            'app_version' => 'required|string|max:30|regex:/^\d+(\.\d+){0,3}$/',
            'download_url' => 'nullable|url|max:500',
            'update_message' => 'nullable|string|max:1000',
            'notes' => 'nullable|string|max:2000',
            // WhatsApp sender
            'whatsapp_phone_number_id' => 'nullable|string|max:64|regex:/^\d*$/',
            'whatsapp_display_number' => 'nullable|string|max:32',
            'whatsapp_waba_id' => 'nullable|string|max:64|regex:/^\d*$/',
            'whatsapp_access_token' => 'nullable|string|max:4000',
            'whatsapp_api_version' => 'nullable|string|max:16|regex:/^v\d+(\.\d+)?$/',
            'whatsapp_templates' => 'nullable|array',
            'whatsapp_templates.*' => 'nullable|string|max:120|regex:/^[a-z0-9_]*$/',
        ], [
            'package_name.regex' => 'Package name must look like com.company.app',
            'app_version.regex' => 'Version must look like 1.2.5',
            'whatsapp_phone_number_id.regex' => 'Phone Number ID must be digits only (from Meta → WhatsApp → API Setup).',
            'whatsapp_waba_id.regex' => 'WABA ID must be digits only.',
            'whatsapp_api_version.regex' => 'API version must look like v20.0',
            'whatsapp_templates.*.regex' => 'Template names may only contain lowercase letters, numbers and underscores.',
        ]);

        $data['package_name'] = BrandedApp::normalizePackage($data['package_name']);
        $data['download_url'] = $data['download_url'] ?? '';
        $data['update_message'] = $data['update_message'] ?? '';
        $data['notes'] = $data['notes'] ?? '';
        $data['force_update'] = $request->boolean('force_update');
        $data['is_active'] = $request->boolean('is_active');

        // WhatsApp (columns may not exist yet on a server that hasn't run the SQL)
        if (Schema::hasColumn('branded_apps', 'whatsapp_enabled')) {
            $data['whatsapp_enabled'] = $request->boolean('whatsapp_enabled');
            $data['whatsapp_otp_from_branded'] = $request->boolean('whatsapp_otp_from_branded');
            $data['whatsapp_phone_number_id'] = trim((string) ($data['whatsapp_phone_number_id'] ?? '')) ?: null;
            $data['whatsapp_display_number'] = trim((string) ($data['whatsapp_display_number'] ?? '')) ?: null;
            $data['whatsapp_waba_id'] = trim((string) ($data['whatsapp_waba_id'] ?? '')) ?: null;
            $data['whatsapp_api_version'] = trim((string) ($data['whatsapp_api_version'] ?? '')) ?: null;

            $templates = [];
            foreach (array_keys(BrandedApp::WHATSAPP_TEMPLATE_KEYS) as $key) {
                $v = trim((string) ($request->input("whatsapp_templates.$key") ?? ''));
                if ($v !== '') {
                    $templates[$key] = $v;
                }
            }
            $data['whatsapp_templates'] = $templates ?: null;

            // Token: blank field = keep the existing token; explicit "clear" checkbox removes it.
            $token = trim((string) ($data['whatsapp_access_token'] ?? ''));
            if ($request->boolean('whatsapp_clear_token')) {
                $data['whatsapp_access_token'] = '';
            } elseif ($token === '') {
                unset($data['whatsapp_access_token']);
            }
        } else {
            foreach (['whatsapp_phone_number_id', 'whatsapp_display_number', 'whatsapp_waba_id', 'whatsapp_access_token', 'whatsapp_api_version', 'whatsapp_templates'] as $k) {
                unset($data[$k]);
            }
        }

        return $data;
    }
}
