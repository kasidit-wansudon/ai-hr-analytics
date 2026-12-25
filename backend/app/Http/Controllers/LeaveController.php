<?php

namespace App\Http\Controllers;

use App\Http\Resources\LeaveResource;
use App\Models\Leave;
use App\Models\LogEntry;
use App\Services\Metrics;
use App\Services\MlService;
use App\Services\WorkingDays;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

class LeaveController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filter = $request->validate([
            'employee_id' => ['integer'], 'status' => ['in:pending,approved,rejected'], 'type' => ['in:annual,sick,personal,parental'],
        ]);
        $leaves = Leave::with('employee', 'decider')
            ->visibleTo($request->user())
            ->when($filter['employee_id'] ?? null, fn ($q, $v) => $q->where('employee_id', $v))
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filter['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")->orderByDesc('start_date')->orderByDesc('id')
            ->paginate($this->perPage($request));

        return LeaveResource::collection($leaves);
    }

    public function store(Request $request): JsonResponse
    {
        $employee = $this->employeeFor($request);
        Gate::authorize('act-for', $employee);
        $data = $request->validate([
            'type' => ['required', 'in:annual,sick,personal,parental'],
            // Nobody plans to be ill, so only sick leave can start in the past.
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.($request->input('type') === 'sick' ? today()->subDays(30)->toDateString() : 'today')],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date', 'before:+2 years'],
            'reason' => ['required', 'string', 'max:1000'],
        ], ['start_date.after_or_equal' => $request->input('type') === 'sick' ? 'Sick leave can begin at most 30 days ago.' : 'Only sick leave can begin in the past.']);
        $leave = WorkingDays::inTurn($employee->tenant_id, function () use ($employee, $data) {
            $days = WorkingDays::count($employee->tenant_id, Carbon::parse($data['start_date']), Carbon::parse($data['end_date']));
            abort_if($days === 0, 422, 'This period has no working day.');
            $overlap = $employee->leaves()->where('status', '!=', 'rejected')
                ->touching($data['start_date'], $data['end_date'])->exists();
            abort_if($overlap, 422, 'There is a request for a part of this period already.');

            return $employee->leaves()->create($data + ['days' => $days]);
        });

        return LeaveResource::make($leave)->response()->setStatusCode(201);
    }

    public function approve(Request $request, Leave $leave): LeaveResource
    {
        return $this->decide($request, $leave, 'approved');
    }

    public function reject(Request $request, Leave $leave): LeaveResource
    {
        return $this->decide($request, $leave, 'rejected');
    }

    private function decide(Request $request, Leave $leave, string $status): LeaveResource
    {
        abort_if($leave->employee === null, 409, 'This employee was deleted.');
        Gate::authorize('decide-leave', $leave);
        // The condition is part of the update, so two decisions at the same time cannot both win.
        WorkingDays::inTurn($leave->tenant_id, function () use ($request, $leave, $status) {
            $changed = Leave::whereKey($leave->id)->where('status', 'pending')->update(['status' => $status, 'decided_by' => $request->user()->id]);
            abort_if($changed === 0, 409, 'Somebody has decided about this request already.');
            $leave->refresh();
            if ($status === 'approved') { // sick leave is often approved after the first days
                $leave->employee->attendances()->where('status', 'absent')
                    ->whereBetween('date', [$leave->start_date->toDateString(), $leave->end_date->toDateString()])->delete();
            }
            LogEntry::add($request->user(), "leave.$status", $leave->employee, [
                'type' => $leave->type, 'start_date' => $leave->start_date->toDateString(), 'end_date' => $leave->end_date->toDateString(), 'days' => $leave->days,
            ]);
        });

        return LeaveResource::make($leave);
    }

    /**
     * Forecast for the whole company from the last twelve complete months.
     */
    public function forecast(Request $request, MlService $ml): JsonResponse
    {
        $metrics = Metrics::for($request->user());
        $start = Carbon::today()->startOfMonth();
        $months = [];
        for ($i = 12; $i >= 1; $i--) {
            $month = $start->copy()->subMonths($i);
            $months[] = ['month' => $month->format('Y-m'), 'days' => $metrics->value('leave_days', $month, $month->copy()->endOfMonth())];
        }

        return response()->json(['data' => ['months' => $months, ...$ml->leave(array_column($months, 'days'))]]);
    }
}
