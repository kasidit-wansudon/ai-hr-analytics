<?php

namespace App\Models;

use App\Casts\Day;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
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

    /**
     * Requests of which at least one day is in the period.
     */
    #[Scope]
    protected function touching(Builder $query, string $from, string $to): void
    {
        $query->where($query->qualifyColumn('start_date'), '<=', $to)->where($query->qualifyColumn('end_date'), '>=', $from);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
