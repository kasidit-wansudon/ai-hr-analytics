<?php

namespace App\Services;

use App\Models\Attendance;
use Illuminate\Support\Carbon;

class AnomalyDetector
{
    public function __construct(private MlService $ml) {}

    /**
     * Checks the last days of one company, updates the flags, and returns how
     * many days are flagged.
     */
    public function run(int $tenantId, int $days = 90): int
    {
        $records = Attendance::where('tenant_id', $tenantId)
            ->where('date', '>=', Carbon::today()->subDays($days)->toDateString())
            ->whereNotNull('check_in')->whereNotNull('check_out')
            ->orderBy('id')->get();
        if ($records->isEmpty()) {
            return 0;
        }
        $results = $this->ml->anomalies($records->map(fn (Attendance $a) => [
            'employee_id' => $a->employee_id,
            'date' => $a->date->toDateString(),
            'check_in' => $a->check_in->format('H:i'),
            'check_out' => $a->check_out->format('H:i'),
            'hours_worked' => min(24, max(0, $a->hours_worked)),
        ])->all());
        [$flagged, $normal] = $records->values()->partition(fn (Attendance $a, int $i) => $results[$i]['is_anomaly']);
        foreach ([[$flagged, true], [$normal, false]] as [$group, $flag]) {
            foreach ($group->where('is_anomaly', ! $flag)->modelKeys() as $id) {
                Attendance::whereKey($id)->update(['is_anomaly' => $flag]);
            }
        }

        return $flagged->count();
    }
}
