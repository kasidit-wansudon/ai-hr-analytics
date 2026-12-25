<?php

namespace App\Models;

use App\Casts\Day;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Leave extends Model
{
    use BelongsToEmployee, BelongsToTenant;

    protected $fillable = [
        'employee_id', 'type', 'start_date', 'end_date', 'days', 'reason', 'status', 'decided_by', 'tenant_id',
    ];

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return ['start_date' => Day::class, 'end_date' => Day::class];
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
