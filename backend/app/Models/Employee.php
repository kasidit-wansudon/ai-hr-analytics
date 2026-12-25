<?php

namespace App\Models;

use App\Casts\Day;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Employee extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $fillable = [
        'user_id', 'department_id', 'position_id', 'employee_code', 'first_name', 'last_name', 'email', 'phone',
        'hire_date', 'resign_date', 'salary', 'status', 'tenant_id',
    ];

    protected function casts(): array
    {
        return ['hire_date' => Day::class, 'resign_date' => Day::class, 'salary' => 'float'];
    }

    protected static function booted(): void
    {
        // Whoever leaves loses access at once, not at the next login.
        $revoke = fn (self $employee) => $employee->user?->tokens()->delete();
        static::deleted($revoke);
        static::updated(fn (self $employee) => $employee->status === 'active' ? null : $revoke($employee));
    }

    public function getFullNameAttribute(): string
    {
        return "{$this->first_name} {$this->last_name}";
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function leaves(): HasMany
    {
        return $this->hasMany(Leave::class);
    }

    /**
     * An admin sees the company, a manager the own department, everybody else
     * only the own record.
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        if ($user->isAdmin()) {
            return;
        }
        $own = $user->employee;
        if ($own !== null && $user->isManager()) {
            $query->where('employees.department_id', $own->department_id);
        } else {
            $query->where('employees.id', $own?->id);
        }
    }
}
