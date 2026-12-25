<?php

namespace App\Console\Commands;

use App\Services\AnomalyDetector;
use App\Services\DingTalk;
use Illuminate\Console\Command;

class DetectAnomalies extends Command
{
    use WorksForEveryCompany;

    protected $signature = 'attendance:detect-anomalies';

    protected $description = 'Mark unusual working days of the last 90 days';

    public function handle(AnomalyDetector $detector, DingTalk $dingTalk): int
    {
        return $this->forEveryCompany(function (int $tenantId) use ($detector, $dingTalk) {
            $count = $detector->run($tenantId);
            if ($count > 0) {
                // Only the number: names and times stay in the application.
                $dingTalk->send('Attendance', "$count unusual working days in the last 90 days. Details are in HR Analytics.");
            }

            return "$count unusual days";
        });
    }
}
