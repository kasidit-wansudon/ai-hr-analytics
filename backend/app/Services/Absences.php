<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\LogEntry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class Absences
{
    /**
     * Writes an absence for everybody who should have come on a day that is
     * over and did not. Returns how many are new. Call this inside of
     * WorkingDays::inTurn, so that no leave or holiday comes in between.
     */
    public static function record(int $tenantId, Carbon $date): int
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
            ->pluck('id')->diff(self::gone($tenantId, $date));

        return $absent->chunk(1000)->sum(fn (Collection $ids) => Attendance::insertOrIgnore($ids->map(fn (int $id) => [
            'employee_id' => $id, 'date' => $day, 'status' => 'absent', 'tenant_id' => $tenantId, 'created_at' => now(), 'updated_at' => now(),
        ])->values()->all()));
    }

    /**
     * Who had left before this day and came back later: the record of the
     * employee has forgotten that, the log has not.
     *
     * @return Collection<int, int>
     */
    private static function gone(int $tenantId, Carbon $date): Collection
    {
        return LogEntry::where('tenant_id', $tenantId)->where('action', 'employee.status')->where('created_at', '>=', $date)
            ->orderBy('id')->get()->unique('subject_id')->where('details.from', '!=', 'active')->pluck('subject_id');
    }
}
