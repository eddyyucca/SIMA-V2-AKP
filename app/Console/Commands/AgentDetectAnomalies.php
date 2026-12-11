<?php

namespace App\Console\Commands;

use App\Services\AgentAnomalyDetector;
use Illuminate\Console\Command;

class AgentDetectAnomalies extends Command
{
    protected $signature = 'agent:detect-anomalies';

    protected $description = 'Mencatat anomali perangkat agent (beban berkelanjutan, keamanan, agent diam) beserta penyelesaiannya';

    public function handle(AgentAnomalyDetector $detector): int
    {
        $r = $detector->run();
        $this->info("Anomali: {$r['opened']} dibuka, {$r['resolved']} selesai.");

        return self::SUCCESS;
    }
}
