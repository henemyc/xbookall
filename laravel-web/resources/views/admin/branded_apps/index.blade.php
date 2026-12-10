@extends('admin.layouts.app')

@section('title', 'Branded Apps')

@section('content')
<div class="table-card">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
        <div>
            <h5 class="mb-1"><i class="bi bi-phone-flip me-2 text-primary"></i> Custom Branded Apps</h5>
            <div class="text-muted small">
                White-label builds (different package name / icon / theme) that share this backend.
                Each one gets its <strong>own</strong> app version, download link and force-update flag.
                The default <em>Settings → App & Updates</em> values never apply to these packages.
            </div>
        </div>
        <a href="{{ route('admin.branded-apps.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i> Add Branded App</a>
    </div>

    @php($tableReady = $tableReady ?? \Illuminate\Support\Facades\Schema::hasTable('branded_apps'))
    @php($canLinkGyms = $canLinkGyms ?? ($tableReady && \Illuminate\Support\Facades\Schema::hasColumn('users', 'branded_app_id')))
    @if(!$tableReady)
        <div class="alert alert-warning">
            <strong>Table missing.</strong> The <code>branded_apps</code> table does not exist yet.
            Run <code>php artisan migrate</code> (or <em>System Update</em>), or import <code>sql_create_branded_apps.sql</code>.
        </div>
    @endif

    <div class="alert alert-light border small mb-4">
        <strong>How it works</strong> — a branded app is detected in two ways, so <u>no rebuild of an already delivered app is needed</u>:
        <ol class="mb-0 mt-1">
            <li><strong>Linked gym (works with existing builds):</strong> tick the gym owner account(s) under <em>Gyms using this app</em> when adding/editing a branded app. The update check uses the logged-in gym owner's link.</li>
            <li><strong>Package name (new builds):</strong> the app sends <code>package_name</code> / <code>X-App-Package</code> on <code>/api/v1/app-update</code>.</li>
        </ol>
        If neither matches (or the entry is disabled) the default GymXBook settings are used.
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead>
                <tr>
                    <th>App</th>
                    <th>Package Name</th>
                    <th>Latest Version</th>
                    <th>Linked Gyms</th>
                    <th>Download Link</th>
                    <th>Force</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($apps as $app)
                <tr>
                    <td>
                        <div class="fw-bold">{{ $app->name }}</div>
                        @if($app->notes)<div class="text-muted small">{{ \Illuminate\Support\Str::limit($app->notes, 60) }}</div>@endif
                        @if(!empty($app->whatsapp_enabled) && !empty($app->whatsapp_phone_number_id))
                            <span class="badge mt-1" style="background:#25D366;"><i class="bi bi-whatsapp me-1"></i>Own number{{ $app->whatsapp_display_number ? ' · ' . $app->whatsapp_display_number : '' }}</span>
                        @endif
                    </td>
                    <td><code>{{ $app->package_name }}</code></td>
                    <td><span class="badge bg-primary">v{{ $app->app_version }}</span></td>
                    <td>
                        @if($canLinkGyms)
                            <span class="badge {{ ($app->gyms_count ?? 0) > 0 ? 'bg-info text-dark' : 'bg-light text-muted border' }}">{{ $app->gyms_count ?? 0 }} gym{{ ($app->gyms_count ?? 0) === 1 ? '' : 's' }}</span>
                        @else
                            <span class="text-muted small">—</span>
                        @endif
                    </td>
                    <td>
                        @if($app->download_url)
                            <a href="{{ $app->download_url }}" target="_blank" rel="noopener" class="small">{{ \Illuminate\Support\Str::limit($app->download_url, 40) }}</a>
                        @else
                            <span class="text-muted small">—</span>
                        @endif
                    </td>
                    <td>
                        @if($app->force_update)<span class="badge bg-danger">Forced</span>@else<span class="badge bg-secondary">Optional</span>@endif
                    </td>
                    <td>
                        @if($app->is_active)<span class="badge bg-success">Active</span>@else<span class="badge bg-warning text-dark">Disabled</span>@endif
                    </td>
                    <td class="text-end text-nowrap">
                        <a href="{{ route('admin.branded-apps.edit', $app) }}" class="btn btn-sm btn-outline-primary" title="Edit"><i class="bi bi-pencil"></i></a>
                        <form action="{{ route('admin.branded-apps.toggle', $app) }}" method="POST" class="d-inline">
                            @csrf
                            <button class="btn btn-sm btn-outline-secondary" title="{{ $app->is_active ? 'Disable (fall back to default)' : 'Enable' }}">
                                <i class="bi {{ $app->is_active ? 'bi-pause' : 'bi-play' }}"></i>
                            </button>
                        </form>
                        <form action="{{ route('admin.branded-apps.destroy', $app) }}" method="POST" class="d-inline" onsubmit="return confirm('Remove {{ addslashes($app->name) }}? This package will then use the default app update settings.');">
                            @csrf
                            @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
                        </form>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="8" class="text-center text-muted py-5">
                        <i class="bi bi-phone-flip fs-2 d-block mb-2"></i>
                        No branded apps yet. Add one (e.g. <code>com.thespartangymcc.app</code>) to give it a separate update version &amp; link.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
