<?php

namespace App\Http\Controllers;

use App\Http\Resources\AttendanceResource;
use App\Models\Attendance;
use App\Services\AnomalyDetector;
use App\Services\Metrics;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

class AttendanceController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filter = $request->validate([
            'employee_id' => ['integer'], 'status' => ['in:present,late,absent'], 'anomalies' => ['boolean'],
        ]);
        [$from, $to] = $this->period($request);
        $records = Attendance::with('employee')
            ->visibleTo($request->user())
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->when($filter['employee_id'] ?? null, fn ($q, $v) => $q->where('employee_id', $v))
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($request->boolean('anomalies'), fn ($q) => $q->where('is_anomaly', true))
            ->orderByDesc('date')->orderBy('id')
            ->paginate($this->perPage($request));

        return AttendanceResource::collection($records);
    }

    public function stats(Request $request): JsonResponse
    {
        [$from, $to] = $this->period($request);
        $metrics = Metrics::for($request->user());
        $days = $metrics->attendanceByDay($from, $to);

        return response()->json(['data' => [
            'date_from' => $from->toDateString(),
            'date_to' => $to->toDateString(),
            'attendance_rate' => $metrics->value('attendance_rate', $from, $to),
            'late_days' => $metrics->value('late_days', $from, $to),
            'absent_days' => $metrics->value('absent_days', $from, $to),
            'anomalies' => array_sum(array_column($days, 'anomalies')),
            'by_day' => $days,
        ]]);
    }

    public function checkIn(Request $request): JsonResponse
    {
        $employee = $this->employeeFor($request);
        Gate::authorize('act-for', $employee);
        abort_if($employee->status !== 'active', 422, 'This employee has left the company.');
        $now = Carbon::now();
        try {
            $record = $employee->attendances()->create([
                'date' => $now,
                'check_in' => $now,
                'status' => $now->format('H:i') > config('hr.late_after') ? 'late' : 'present',
            ]);
        } catch (UniqueConstraintViolationException) { // also when two clicks arrive together
            abort(409, 'There is a check-in for today already.');
        }

        return AttendanceResource::make($record)->response()->setStatusCode(201);
    }

    public function checkOut(Request $request): AttendanceResource
    {
        $employee = $this->employeeFor($request);
        Gate::authorize('act-for', $employee);
        // Not only today: a shift can end after midnight.
        $record = $employee->attendances()->where('check_in', '>=', now()->subDay())->latest('check_in')->first();
        // The latest check-in only: a second click must not end a forgotten shift of the day before.
        abort_if($record === null || $record->check_out !== null, 409, 'There is no open check-in.');
        $record->update(['check_out' => now(), 'hours_worked' => round($record->check_in->diffInMinutes(now()) / 60, 2)]);

        return AttendanceResource::make($record);
    }

    public function detectAnomalies(Request $request, AnomalyDetector $detector): JsonResponse
    {
        return response()->json(['data' => ['anomalies' => $detector->run($request->user()->tenant_id)]]);
    }
}
