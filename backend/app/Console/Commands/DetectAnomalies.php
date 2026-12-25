<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AnomalyDetector;
use App\Services\DingTalk;
use Illuminate\Console\Command;

class DetectAnomalies extends Command
{
    protected $signature = 'attendance:detect-anomalies';

    protected $description = 'Mark unusual working days of the last 90 days';

    public function handle(AnomalyDetector $detector, DingTalk $dingTalk): int
    {
        foreach (User::distinct()->pluck('tenant_id') as $tenantId) {
            $count = $detector->run($tenantId);
            $this->info("Company $tenantId: $count unusual days");
            if ($count > 0) {
                // Only the number: names and times stay in the application.
                $dingTalk->send('Attendance', "$count unusual working days in the last 90 days. Details are in HR Analytics.");
            }
        }

        return self::SUCCESS;
    }
}
