<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class AccountResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $employee = $this->person;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'is_active' => $this->is_active,
            'employee_id' => $employee?->id,
            'employee' => $employee === null ? null : [
                'id' => $employee->id,
                'name' => $employee->full_name,
                'has_left' => $employee->trashed() || $employee->status !== 'active',
            ],
            'is_self' => $this->id === $request->user()->id,
        ];
    }
}
