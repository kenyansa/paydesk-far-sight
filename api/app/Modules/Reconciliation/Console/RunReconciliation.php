<?php

namespace App\Modules\Reconciliation\Console;

use App\Modules\Reconciliation\Services\ReconciliationService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Reconciles a range of Nairobi days. Scheduled nightly at 00:30 EAT for the
 * previous day (routes/console.php); run_by is null for these runs.
 */
class RunReconciliation extends Command
{
    protected $signature = 'reconciliation:run
        {--from= : First day (Y-m-d, Nairobi). Default: yesterday}
        {--to= : Last day (Y-m-d, Nairobi). Default: same as --from}';

    protected $description = 'Compare payments and the ledger with M-Pesa callbacks and record mismatches';

    public function handle(ReconciliationService $reconciliation): int
    {
        $from = $this->option('from') ?: CarbonImmutable::now('Africa/Nairobi')->subDay()->toDateString();
        $to = $this->option('to') ?: $from;

        $run = $reconciliation->run($from, $to, null);

        $this->info("Run #{$run->id} ({$from} to {$to}): {$run->total_checked} payments checked, {$run->total_mismatches} mismatches.");

        return self::SUCCESS;
    }
}
