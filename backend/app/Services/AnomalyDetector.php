<?php

namespace App\Services;

use App\Models\Attendance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class AnomalyDetector
{
    /**
     * @param  int  $atOnce  records in one request; the service takes up to 50,000
     */
    public function __construct(private MlService $ml, private int $atOnce = 20_000) {}

    /**
     * Checks the last days of one company, updates the flags, and returns how
     * many days are flagged. A large company is checked in several groups of
     * employees: a request to the service has a limit, and so has the memory.
     */
    public function run(int $tenantId, int $days = 90): int
    {
        $records = Attendance::where('tenant_id', $tenantId)
            ->where('date', '>=', Carbon::today()->subDays($days)->toDateString())
            ->whereNotNull('check_in')->whereNotNull('check_out');
        $groups = (int) ceil($records->count() / $this->atOnce);
        $employees = $records->clone()->distinct()->orderBy('employee_id')->pluck('employee_id');

        return $groups === 0 ? 0 : $employees->split($groups)->sum(fn (Collection $ids) => $this->check($records->clone()->whereIn('employee_id', $ids)));
    }

    private function check(Builder $records): int
    {
        $rows = $records->orderBy('id')->toBase()->get(['id', 'employee_id', 'date', 'check_in', 'check_out', 'hours_worked', 'is_anomaly']);
        $results = $this->ml->anomalies($rows->map(fn (object $row) => [
            'employee_id' => $row->employee_id,
            'date' => substr($row->date, 0, 10),
            'check_in' => substr($row->check_in, 11, 5),
            'check_out' => substr($row->check_out, 11, 5),
            'hours_worked' => min(24, max(0, (float) $row->hours_worked)),
        ])->all());
        [$flagged, $normal] = $rows->partition(fn (object $row, int $i) => $results[$i]['is_anomaly']);
        foreach ([[$flagged, true], [$normal, false]] as [$group, $flag]) {
            foreach ($group->where('is_anomaly', ! $flag)->pluck('id')->chunk(1000) as $ids) {
                Attendance::whereKey($ids)->update(['is_anomaly' => $flag]);
            }
        }

        return $flagged->count();
    }
}
