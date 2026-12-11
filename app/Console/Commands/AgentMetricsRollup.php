<?php

namespace App\Console\Commands;

use App\Services\AgentMetricRollup;
use Illuminate\Console\Command;

class AgentMetricsRollup extends Command
{
    protected $signature = 'agent:metrics-rollup';

    protected $description = 'Meringkas riwayat CPU/RAM agent per jam dan memangkas data lama';

    public function handle(AgentMetricRollup $rollup): int
    {
        $r = $rollup->run();
        $this->info("Ringkasan per jam: {$r['hours']} baris; dipangkas: {$r['pruned_raw']} titik mentah, {$r['pruned_hourly']} ringkasan, {$r['pruned_events']} peristiwa jeda.");

        return self::SUCCESS;
    }
}
