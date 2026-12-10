<?php
/**
 * TEMPORARY diagnostic page — open https://your-domain/route-check.php
 * Shows what Laravel actually loaded. DELETE THIS FILE when done.
 */
require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

header('Content-Type: text/html; charset=utf-8');
echo '<style>body{font:14px/1.5 monospace;padding:20px;max-width:1100px}h3{margin-top:28px}.ok{color:green}.bad{color:#c00;font-weight:bold}table{border-collapse:collapse}td,th{border:1px solid #ccc;padding:3px 8px;text-align:left}</style>';
echo '<h2>GymXBook route check</h2>';

$base = realpath(__DIR__.'/..');
echo '<h3>1. Project folder being served</h3>';
echo '<div>base_path: <b>'.htmlspecialchars($base).'</b></div>';

echo '<h3>2. Route files</h3><table><tr><th>file</th><th>exists</th><th>size</th><th>lines</th><th>modified</th><th>contains</th></tr>';
$checks = [
    'routes/web.php'   => ["routes/admin.php"],
    'routes/admin.php' => ["admin.gyms.index", "admin.gyms.store", "admin.settings.google-auth.setup", "admin.branded-apps.index"],
];
foreach ($checks as $rel => $needles) {
    $p = $base.'/'.$rel;
    $exists = file_exists($p);
    $c = $exists ? file_get_contents($p) : '';
    $found = [];
    foreach ($needles as $n) {
        $found[] = (strpos($c, $n) !== false ? '<span class="ok">✔</span> ' : '<span class="bad">✘</span> ').htmlspecialchars($n);
    }
    printf('<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
        $rel, $exists ? '<span class="ok">yes</span>' : '<span class="bad">NO</span>',
        $exists ? filesize($p) : '-', $exists ? substr_count($c, "\n") + 1 : '-',
        $exists ? date('Y-m-d H:i:s', filemtime($p)) : '-', implode('<br>', $found));
}
echo '</table>';

echo '<h3>3. Cache files (should NOT exist while debugging)</h3><ul>';
foreach (['bootstrap/cache/routes-v7.php', 'bootstrap/cache/config.php', 'bootstrap/cache/services.php', 'bootstrap/cache/packages.php'] as $rel) {
    $p = $base.'/'.$rel;
    echo '<li>'.$rel.': '.(file_exists($p) ? '<span class="bad">EXISTS ('.date('Y-m-d H:i:s', filemtime($p)).') — delete it</span>' : '<span class="ok">absent</span>').'</li>';
}
$viewsDir = $base.'/storage/framework/views';
$compiled = is_dir($viewsDir) ? count(glob($viewsDir.'/*.php')) : 0;
echo '<li>storage/framework/views: '.$compiled.' compiled view(s)</li></ul>';
echo '<div>OPcache: '.(function_exists('opcache_get_status') && @opcache_get_status(false) ? '<span class="bad">enabled</span> (old PHP files may be served until reset)' : 'not enabled / not visible').'</div>';

echo '<h3>4. Named routes Laravel actually registered</h3>';
$routes = app('router')->getRoutes();
$names = [];
foreach ($routes as $r) { if ($r->getName()) $names[] = $r->getName(); }
sort($names);
$adminNames = array_values(array_filter($names, fn ($n) => str_starts_with($n, 'admin.')));
echo '<div>Total named routes: <b>'.count($names).'</b> — admin.*: <b>'.count($adminNames).'</b></div>';
$must = ['admin.dashboard', 'admin.gyms.index', 'admin.gyms.store', 'admin.gyms.show', 'admin.settings.index', 'admin.settings.google-auth.setup', 'admin.branded-apps.index'];
echo '<ul>';
foreach ($must as $m) {
    echo '<li>'.$m.': '.(in_array($m, $names, true) ? '<span class="ok">registered</span>' : '<span class="bad">MISSING</span>').'</li>';
}
echo '</ul>';
echo '<details><summary>Show all admin.* route names ('.count($adminNames).')</summary><pre>'.htmlspecialchars(implode("\n", $adminNames)).'</pre></details>';

echo '<h3>5. Actions</h3>';
if (isset($_GET['clear'])) {
    foreach (['route:clear', 'config:clear', 'view:clear', 'cache:clear'] as $cmd) {
        try { $kernel->call($cmd); echo '<div class="ok">'.$cmd.' done</div>'; } catch (\Throwable $e) { echo '<div class="bad">'.$cmd.' failed: '.htmlspecialchars($e->getMessage()).'</div>'; }
    }
    if (function_exists('opcache_reset')) { @opcache_reset(); echo '<div class="ok">opcache_reset done</div>'; }
    echo '<div><a href="route-check.php">Re-run check</a></div>';
} else {
    echo '<a href="route-check.php?clear=1"><b>Clear all caches + OPcache and re-check</b></a>';
}
echo '<p style="margin-top:30px;color:#888">Delete public/route-check.php when finished.</p>';
