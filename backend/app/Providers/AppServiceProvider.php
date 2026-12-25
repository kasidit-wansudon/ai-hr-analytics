<?php

namespace App\Providers;

use App\Models\Employee;
use App\Models\Leave;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Guessing for one account stops soon, and so does trying many accounts,
        // but nobody is locked out by the mistakes of others.
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(10)->by('account|'.$request->ip().'|'.(is_string($email = $request->input('email')) ? Str::lower($email) : '')),
            Limit::perMinute(60)->by('address|'.$request->ip()),
        ]);

        // The second font of the reports, for Thai letters.
        config(['dompdf.options.font_dir' => resource_path('fonts'), 'dompdf.options.font_cache' => storage_path('framework/cache')]);

        Password::defaults(fn () => Password::min(12));

        // Whoever is switched off or leaves loses all tokens. This also stops
        // one that was made in the same moment.
        Sanctum::authenticateAccessTokensUsing(fn (PersonalAccessToken $token, bool $valid) => $valid && $token->tokenable?->mayLogIn());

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
