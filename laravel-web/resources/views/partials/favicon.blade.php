@php
    // Site favicon set by Super Admin (Settings → Platform). Cached per request.
    try {
        $__fav = \Illuminate\Support\Facades\Schema::hasTable('settings')
            ? \App\Models\Setting::getValue('site_favicon', 1, '')
            : '';
    } catch (\Throwable $e) { $__fav = ''; }
    $__favUrl = $__fav ? (str_starts_with($__fav, 'http') ? $__fav : asset($__fav)) : '';
    $__favExt = strtolower(pathinfo(parse_url($__favUrl, PHP_URL_PATH) ?? '', PATHINFO_EXTENSION));
    $__favType = match ($__favExt) { 'svg' => 'image/svg+xml', 'ico' => 'image/x-icon', 'jpg', 'jpeg' => 'image/jpeg', default => 'image/png' };
@endphp
@if($__favUrl)
    <link rel="icon" type="{{ $__favType }}" href="{{ $__favUrl }}">
    <link rel="shortcut icon" href="{{ $__favUrl }}">
    <link rel="apple-touch-icon" href="{{ $__favUrl }}">
@endif
