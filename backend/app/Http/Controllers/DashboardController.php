<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Services\Metrics;
use App\Services\MlServiceUnavailable;
use App\Services\TurnoverRisk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request, TurnoverRisk $risk): JsonResponse
    {
        $user = $request->user();
        [$from, $to] = $this->period($request);
        $metrics = Metrics::for($user);
        $levels = null;
        if ($user->isAdmin() || $user->isManager()) {
            $ids = Employee::visibleTo($user)->where('status', 'active')
                ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $user->id))->pluck('id')->all();
            try {
                $levels = $risk->for($ids, $user)->countBy('risk_level')->union(['low' => 0, 'medium' => 0, 'high' => 0]);
            } catch (MlServiceUnavailable) {
                // The dashboard says that the risk is not available; the rest still works.
            }
        }

        return response()->json(['data' => [
            'headcount' => $metrics->value('headcount', $from, $to),
            'attendance_rate' => $metrics->value('attendance_rate', $from, $to),
            'pending_leaves' => $metrics->value('pending_leaves', $from, $to),
            'departments' => $metrics->byDepartment('headcount', $from, $to),
            'attendance_by_day' => $metrics->attendanceByDay($from, $to),
            'risk_levels' => $levels,
        ]]);
    }
}
