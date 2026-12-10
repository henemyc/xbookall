<?php
require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->call('route:clear');
$kernel->call('config:clear');
$kernel->call('cache:clear');
$kernel->call('view:clear');
if (function_exists('opcache_reset')) { @opcache_reset(); echo "OPcache reset. "; }
echo "All cache cleared! <a href='/admin/login'>Go to Admin Login</a>";
?>
