<?php

namespace App\Http\Resources;

use App\Models\Attendance;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Attendance */
class AttendanceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'employee' => ['id' => $this->employee_id, 'name' => $this->employee->full_name],
            'date' => $this->date->toDateString(),
            'check_in' => $this->check_in?->format('H:i'),
            'check_out' => $this->check_out?->format('H:i'),
            'hours_worked' => $this->hours_worked,
            'status' => $this->status,
            'is_anomaly' => $this->is_anomaly,
        ];
    }
}
