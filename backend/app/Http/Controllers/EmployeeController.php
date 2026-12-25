<?php

namespace App\Http\Controllers;

use App\Http\Resources\EmployeeResource;
use App\Models\Employee;
use App\Services\TurnoverRisk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class EmployeeController extends Controller
{
    private const SORTS = ['name' => 'first_name', 'code' => 'employee_code', 'hire_date' => 'hire_date', 'status' => 'status'];

    public function index(Request $request): AnonymousResourceCollection
    {
        $filter = $request->validate([
            'search' => ['string', 'max:100'],
            'status' => ['in:active,resigned,terminated'],
            'department_id' => ['integer'],
            'sort' => ['in:'.implode(',', array_keys(self::SORTS))],
            'direction' => ['in:asc,desc'],
        ]);
        $employees = Employee::with('department', 'position')
            ->visibleTo($request->user())
            ->when($filter['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filter['department_id'] ?? null, fn ($q, $v) => $q->where('department_id', $v))
            ->when($filter['search'] ?? null, function ($q, $search) {
                // Every word has to be found, so "Alice Johnson" works too.
                foreach (preg_split('/\s+/', trim($search)) as $word) {
                    $like = '%'.addcslashes($word, '%_\\').'%';
                    $q->where(fn ($q) => $q->whereLike('first_name', $like)->orWhereLike('last_name', $like)
                        ->orWhereLike('email', $like)->orWhereLike('employee_code', $like));
                }
            })
            ->orderBy(self::SORTS[$filter['sort'] ?? 'name'], $filter['direction'] ?? 'asc')->orderBy('id')
            ->paginate($this->perPage($request));

        return EmployeeResource::collection($employees);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('manage-company');
        $employee = Employee::create($this->validated($request));

        return EmployeeResource::make($employee->refresh())->response()->setStatusCode(201);
    }

    public function show(Employee $employee): EmployeeResource
    {
        Gate::authorize('view-employee', $employee);
        $days = fn (string $status) => $employee->attendances()->where('date', '>=', now()->subDays(90)->toDateString())->where('status', $status)->count();

        return EmployeeResource::make($employee)->additional(['summary' => [
            'attendance_90_days' => ['present' => $days('present'), 'late' => $days('late'), 'absent' => $days('absent')],
            'leave_this_year' => $employee->leaves()->where('status', 'approved')->where('start_date', '>=', now()->startOfYear()->toDateString())
                ->selectRaw('type, sum(days) as total')->groupBy('type')->pluck('total', 'type')->map(fn ($v) => (int) $v),
        ]]);
    }

    public function update(Request $request, Employee $employee): EmployeeResource
    {
        Gate::authorize('manage-company');
        $employee->update($this->validated($request, $employee));

        return EmployeeResource::make($employee->refresh());
    }

    public function destroy(Employee $employee): Response
    {
        Gate::authorize('manage-company');
        $employee->delete();

        return response()->noContent();
    }

    public function risk(Employee $employee, TurnoverRisk $risk): JsonResponse
    {
        Gate::authorize('view-risk', $employee);

        return response()->json(['data' => $risk->for([$employee->id])->first()]);
    }

    private function validated(Request $request, ?Employee $employee = null): array
    {
        $needed = $employee ? 'sometimes' : 'required';
        $unique = fn (string $column) => Rule::unique('employees', $column)->where('tenant_id', $request->user()->tenant_id)->ignore($employee);
        $department = $request->input('department_id', $employee?->department_id);

        $data = $request->validate([
            'department_id' => [$needed, 'integer', $this->ours($request, 'departments')],
            // A new department needs a position of that department.
            'position_id' => [$request->has('department_id') ? 'required' : $needed, 'integer', $this->ours($request, 'positions')->where('department_id', $department)],
            'employee_code' => [$needed, 'string', 'max:50', $unique('employee_code')],
            'first_name' => [$needed, 'string', 'max:255'],
            'last_name' => [$needed, 'string', 'max:255'],
            'email' => [$needed, 'string', 'email', 'max:255', $unique('email')],
            'phone' => ['nullable', 'string', 'max:20'],
            'hire_date' => [$needed, 'date_format:Y-m-d'],
            'salary' => [$needed, 'numeric', 'min:0', 'max:9999999999'],
            'status' => ['sometimes', 'in:active,resigned,terminated'],
            'resign_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$request->input('hire_date', $employee?->hire_date->toDateString() ?? 'today')],
        ]);
        // The last day belongs to everybody who left and to nobody else; the
        // number of leavers in a period is counted with it.
        $status = $data['status'] ?? $employee?->status ?? 'active';
        $data['resign_date'] = $status === 'active' ? null : ($data['resign_date'] ?? $employee?->resign_date ?? now()->toDateString());

        return $data;
    }
}
