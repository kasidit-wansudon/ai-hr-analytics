<?php

namespace App\Models;

use App\Casts\Day;
use Illuminate\Database\Eloquent\Model;

class Attendance extends Model
{
    use BelongsToEmployee, BelongsToTenant;

    protected $fillable = [
        'employee_id', 'date', 'check_in', 'check_out', 'hours_worked', 'status', 'is_anomaly', 'tenant_id',
    ];

    protected $attributes = ['is_anomaly' => false];

    protected function casts(): array
    {
        return [
            'date' => Day::class,
            'check_in' => 'datetime',
            'check_out' => 'datetime',
            'hours_worked' => 'float',
            'is_anomaly' => 'boolean',
        ];
    }
}
