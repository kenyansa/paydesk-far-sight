<?php

namespace App\Modules\Payments\Console;

use App\Modules\Payments\Services\PaymentSweeper;
use Illuminate\Console\Command;

/** Scheduled every minute (routes/console.php). */
class SweepPendingPayments extends Command
{
    protected $signature = 'payments:sweep {--limit=100 : Most payments to resolve in one run}';

    protected $description = 'Resolve pending payments past their expiry via STK Query (success, failed or timeout)';

    public function handle(PaymentSweeper $sweeper): int
    {
        $counts = $sweeper->sweep((int) $this->option('limit'));

        $this->info($counts === []
            ? 'No expired pending payments.'
            : collect($counts)->map(fn ($n, $outcome) => "{$outcome}: {$n}")->implode(', '));

        return self::SUCCESS;
    }
}
