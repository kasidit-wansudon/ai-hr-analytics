<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Leave;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Counts everything that the dashboard, the reports and the chat show, so the
 * same question has the same answer everywhere. With a user it counts what
 * that user may see; without one, the whole company.
 */
class Metrics
{
    public const NAMES = [
        'headcount' => 'Employees',
        'leavers' => 'Employees who left',
        'attendance_rate' => 'Attendance rate',
        'late_days' => 'Late arrivals',
        'absent_days' => 'Absent days',
        'leave_days' => 'Approved leave days',
        'pending_leaves' => 'Open leave requests',
    ];

    public function __construct(private int $tenantId, private ?User $user = null) {}

    public static function for(User $user): self
    {
        return new self($user->tenant_id, $user);
    }

    /**
     * Metrics that describe the present and ignore the period.
     */
    public static function isCurrent(string $metric): bool
    {
        return in_array($metric, ['headcount', 'pending_leaves'], true);
    }

    public function value(string $metric, Carbon $from, Carbon $to): int|float|null
    {
        return $this->grouped($metric, $from, $to, "'all'")['all'] ?? ($metric === 'attendance_rate' ? null : 0);
    }

    /**
     * @return array<string, int|float|null> department name => value, the highest first
     */
    public function byDepartment(string $metric, Carbon $from, Carbon $to): array
    {
        $values = $this->grouped($metric, $from, $to, 'departments.name');
        arsort($values);

        return $values;
    }

    /**
     * @return list<array{date: string, rate: float, anomalies: int}>
     */
    public function attendanceByDay(Carbon $from, Carbon $to): array
    {
        return $this->attendance($from, $to)
            ->selectRaw("attendances.date as day, count(*) as days, sum(case when attendances.status = 'absent' then 1 else 0 end) as absences, sum(attendances.is_anomaly) as anomalies")
            ->groupBy('attendances.date')->orderBy('attendances.date')->toBase()->get()
            ->map(fn ($r) => [
                'date' => substr($r->day, 0, 10),
                'rate' => self::rate($r->days, $r->absences),
                'anomalies' => (int) $r->anomalies,
            ])->all();
    }

    /**
     * @return array<string, int> leave type => days
     */
    public function leaveByType(Carbon $from, Carbon $to): array
    {
        return $this->leaveDays($from, $to, 'leaves.type');
    }

    /** @return array<string, int> label => approved days inside the period */
    private function leaveDays(Carbon $from, Carbon $to, string $label): array
    {
        $leaves = $this->records(Leave::query())->where('leaves.status', 'approved')->touching($from->toDateString(), $to->toDateString());
        $inside = fn ($q) => $q->where('leaves.start_date', '>=', $from->toDateString())->where('leaves.end_date', '<=', $to->toDateString());
        // The database adds up what is completely inside; only the rest has to be divided here.
        $whole = $leaves->clone()->where($inside)->selectRaw("$label as label, sum(leaves.days) as value")->groupBy('label')->toBase()->pluck('value', 'label');
        $parts = $leaves->clone()->whereNot($inside)->selectRaw("$label as label, leaves.start_date, leaves.end_date, leaves.days")->get()
            ->groupBy('label')->map(fn (Collection $leaves) => $leaves->sum(WorkingDays::inside($this->tenantId, $from, $to)));

        return $whole->keys()->merge($parts->keys())->unique()->mapWithKeys(fn (int|string $label) => [$label => (int) $whole->get($label) + $parts->get($label, 0)])
            ->filter()->sortKeys()->all();
    }

    /** @return array<string, int|float|null> */
    private function grouped(string $metric, Carbon $from, Carbon $to, string $label): array
    {
        if ($metric === 'leave_days') {
            return $this->leaveDays($from, $to, $label);
        }
        $period = [$from->toDateString(), $to->toDateString()];
        $count = fn (Builder $q, string $what = 'count(*)') => $q->selectRaw("$label as label, $what as value");
        $query = match ($metric) {
            'headcount' => $count($this->employees()->where('employees.status', 'active')),
            'leavers' => $count($this->employees()->where('employees.status', '!=', 'active')->whereBetween('employees.resign_date', $period)),
            'late_days' => $count($this->attendance($from, $to)->where('attendances.status', 'late')),
            'absent_days' => $count($this->attendance($from, $to)->where('attendances.status', 'absent')),
            'attendance_rate' => $count($this->attendance($from, $to), "100.0 * sum(case when attendances.status = 'absent' then 0 else 1 end) / count(*)"),
            'pending_leaves' => $count($this->records(Leave::query())->where('leaves.status', 'pending')),
        };

        return $query->groupBy('label')->toBase()->pluck('value', 'label')
            ->map(fn ($v) => $metric === 'attendance_rate' ? round((float) $v, 1) : (int) $v)->all();
    }

    private function attendance(Carbon $from, Carbon $to): Builder
    {
        return $this->records(Attendance::query())->whereBetween('attendances.date', [$from->toDateString(), $to->toDateString()]);
    }

    private function employees(): Builder
    {
        return Employee::query()
            ->where('employees.tenant_id', $this->tenantId)
            ->when($this->user, fn ($q) => $q->visibleTo($this->user))
            ->join('departments', 'departments.id', '=', 'employees.department_id');
    }

    private function records(Builder $query): Builder
    {
        return $query
            ->where($query->qualifyColumn('tenant_id'), $this->tenantId)
            ->when($this->user, fn ($q) => $q->visibleTo($this->user))
            ->join('employees', 'employees.id', '=', $query->qualifyColumn('employee_id'))
            ->whereNull('employees.deleted_at') // the lists do not show them either
            ->join('departments', 'departments.id', '=', 'employees.department_id');
    }

    private static function rate(int|string $days, int|string $absences): float
    {
        return round(100 * ($days - $absences) / $days, 1);
    }
}
