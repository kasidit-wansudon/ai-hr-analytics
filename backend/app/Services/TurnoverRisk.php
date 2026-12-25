<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Collection;

class TurnoverRisk
{
    private const DAYS = 90;

    public function __construct(private MlService $ml) {}

    /**
     * Without the salary for whoever may not know it: the weights are public,
     * so the score and its factors would tell it.
     *
     * @param  list<int>  $ids
     * @return Collection<int, array{risk_score: float, risk_level: string, factors: array<string, float>}> by employee id
     */
    public function for(array $ids, User $viewer): Collection
    {
        if ($ids === []) {
            return collect();
        }
        $since = now()->subDays(self::DAYS)->toDateString();
        $employees = Employee::with('department')
            ->whereKey($ids)
            ->withCount([
                'attendances as days' => fn ($q) => $q->where('date', '>=', $since),
                'attendances as absences' => fn ($q) => $q->where('date', '>=', $since)->where('status', 'absent'),
            ])
            ->withSum(['leaves as leave_days' => fn ($q) => $q->where('status', 'approved')->whereBetween('start_date', [$since, now()->toDateString()])], 'days')
            ->orderBy('id')
            ->get();
        $scores = $this->ml->turnover($employees->map(fn (Employee $e) => ($viewer->isAdmin() ? ['salary' => max(1, $e->salary)] : []) + [
            'tenure_months' => max(0, (int) $e->hire_date->diffInMonths(now())),
            'absence_rate' => $e->days > 0 ? round($e->absences / $e->days, 4) : 0,
            'department' => $e->department->name,
            'recent_leave_days' => (int) $e->leave_days,
        ])->all());

        return $employees->pluck('id')->combine($scores);
    }
}
