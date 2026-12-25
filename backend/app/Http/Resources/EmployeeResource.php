<?php

namespace App\Http\Resources;

use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Employee */
class EmployeeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();

        return [
            'id' => $this->id,
            'employee_code' => $this->employee_code,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'full_name' => $this->full_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'department' => $this->department->only('id', 'name'),
            'position' => $this->position->only('id', 'title', 'level'),
            'hire_date' => $this->hire_date->toDateString(),
            'resign_date' => $this->resign_date?->toDateString(),
            'status' => $this->status,
            // Managers do not see what their people earn.
            'salary' => $this->when($user->isAdmin() || $this->user_id === $user->id, $this->salary),
            'can_view_risk' => $user->can('view-risk', $this->resource),
        ];
    }
}
