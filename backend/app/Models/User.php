<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use BelongsToTenant, HasApiTokens;

    protected $fillable = ['name', 'email', 'password', 'role', 'is_active', 'tenant_id'];

    protected $attributes = ['is_active' => true];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'is_active' => 'boolean'];
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isManager(): bool
    {
        return $this->role === 'manager';
    }

    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    /**
     * The employee, also after leaving the company.
     */
    public function person(): HasOne
    {
        return $this->employee()->withTrashed();
    }

    public function passwordReset(): HasOne
    {
        return $this->hasOne(PasswordReset::class);
    }

    /**
     * People who left the company keep their records but not their access.
     */
    public function mayLogIn(): bool
    {
        if (! $this->is_active) {
            return false;
        }
        $employee = $this->person()->first();

        return $employee === null || ($employee->status === 'active' && ! $employee->trashed());
    }
}
