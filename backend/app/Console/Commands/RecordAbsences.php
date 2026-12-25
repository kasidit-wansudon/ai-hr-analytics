<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Models\Employee;
use App\Services\WorkingDays;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Nobody reports the own absence, so it is written down when the day is over.
 */
class RecordAbsences extends Command
{
    use WorksForEveryCompany;

    // More than one day, for nights in which the server did not run.
    private const DAYS = 7;

    protected $signature = 'attendance:record-absences';

    protected $description = 'Write an absence for everybody without a check-in or approved leave on the last working days';

    public function handle(): int
    {
        return $this->forEveryCompany(fn (int $tenantId) => WorkingDays::inTurn($tenantId, function () use ($tenantId) {
            $count = 0;
            for ($i = self::DAYS; $i >= 1; $i--) {
                $count += $this->record($tenantId, Carbon::today()->subDays($i));
            }

            return $count.' '.Str::plural('absence', $count);
        }));
    }

    private function record(int $tenantId, Carbon $date): int
    {
        $day = $date->toDateString();
        // Without a single check-in the company was closed, or does not use the check-in at all.
        $open = WorkingDays::count($tenantId, $date, $date) === 1
            && Attendance::where('tenant_id', $tenantId)->where('date', $day)->whereNotNull('check_in')->exists();
        if (! $open) {
            return 0;
        }
        $absent = Employee::where('tenant_id', $tenantId)
            ->where('hire_date', '<=', $day)->where('created_at', '<', $date)
            ->where(fn ($q) => $q->whereNull('resign_date')->orWhere('resign_date', '>=', $day))
            ->whereDoesntHave('attendances', fn ($q) => $q->where('date', $day))
            ->whereDoesntHave('leaves', fn ($q) => $q->where('status', 'approved')->touching($day, $day))
            ->pluck('id');

        return Attendance::insertOrIgnore($absent->map(fn (int $id) => [
            'employee_id' => $id, 'date' => $day, 'status' => 'absent', 'tenant_id' => $tenantId, 'created_at' => now(), 'updated_at' => now(),
        ])->all());
    }
}
