<?php

namespace App\Providers;

use App\Models\Employee;
use App\Models\Leave;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::define('manage-company', fn (User $user) => $user->isAdmin());

        Gate::define('view-employee', fn (User $user, Employee $employee) => Employee::visibleTo($user)->whereKey($employee->id)->exists());

        // For the own check-in and leave requests; an admin can do it for others.
        Gate::define('act-for', fn (User $user, Employee $employee) => $user->isAdmin() || $employee->user_id === $user->id);

        // Not even an admin decides about the own leave or sees the own risk.
        $oversees = fn (User $user, Employee $employee) => $employee->user_id !== $user->id
            && ($user->isAdmin() || ($user->isManager() && $user->employee?->department_id === $employee->department_id));
        Gate::define('decide-leave', fn (User $user, Leave $leave) => $oversees($user, $leave->employee));
        Gate::define('view-risk', $oversees);
    }
}
