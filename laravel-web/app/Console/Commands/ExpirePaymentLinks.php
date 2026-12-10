<?php

namespace App\Console\Commands;

use App\Models\SubscriptionOrder;
use Illuminate\Console\Command;

/**
 * Safety-net sweep: mark unpaid subscription payment links older than
 * 24 hours as EXPIRED. The API also does this lazily on each request, so
 * this only matters for reporting accuracy when nobody opens the app.
 */
class ExpirePaymentLinks extends Command
{
    protected $signature = 'payments:expire-links';
    protected $description = 'Mark unpaid subscription payment links older than 24 hours as EXPIRED';

    public function handle(): int
    {
        $n = SubscriptionOrder::expireStaleLinks();
        $this->info("Expired {$n} stale payment link(s).");
        return self::SUCCESS;
    }
}
