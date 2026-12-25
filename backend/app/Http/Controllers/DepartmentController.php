<?php

namespace App\Http\Controllers;

use App\Models\Department;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class DepartmentController extends Controller
{
    public function index(): JsonResponse
    {
        $departments = Department::with('manager', 'positions')->withCount('employees')->orderBy('name')->get();

        return response()->json(['data' => $departments->map($this->show(...))]);
    }

    public function store(Request $request): JsonResponse
    {
        $department = $this->saveOnce(fn () => $this->validated($request), Department::create(...));

        return response()->json(['data' => $this->show($department)], 201);
    }

    public function update(Request $request, Department $department): JsonResponse
    {
        $this->saveOnce(fn () => $this->validated($request, $department), $department->update(...));

        return response()->json(['data' => $this->show($department)]);
    }

    public function destroy(Department $department): Response
    {
        // Also the ones that left: their history belongs to the department.
        abort_if($department->employees()->withTrashed()->exists(), 409, 'This department has employees.');
        $department->delete();

        return response()->noContent();
    }

    public function storePosition(Request $request, Department $department): JsonResponse
    {
        $position = $department->positions()->create($request->validate([
            'title' => ['required', 'string', 'max:255'],
            'level' => ['required', 'string', 'max:50'],
        ]));

        return response()->json(['data' => $position->only('id', 'title', 'level')], 201);
    }

    private function validated(Request $request, ?Department $department = null): array
    {
        $needed = $department ? 'sometimes' : 'required';

        return $request->validate([
            'name' => [$needed, 'string', 'max:255'],
            'code' => [$needed, 'string', 'max:20', Rule::unique('departments')->where('tenant_id', $request->user()->tenant_id)->ignore($department)],
            'manager_id' => ['nullable', 'integer', $this->ours($request, 'employees')->whereNull('deleted_at')],
        ]);
    }

    private function show(Department $department): array
    {
        return $department->only('id', 'name', 'code') + [
            'manager' => $department->manager?->full_name,
            'employees_count' => $department->employees_count ?? $department->employees()->count(),
            'positions' => $department->positions->map->only('id', 'title', 'level'),
        ];
    }
}
