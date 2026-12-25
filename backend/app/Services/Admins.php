<?php

namespace App\Services;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * A company without an admin who can sign in could never be repaired from
 * inside the application.
 */
class Admins
{
    /**
     * Runs a change that could take the last admin away, and undoes it if it did.
     * The change can run more than once, so it has to read its records itself.
     *
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     */
    public static function keepOne(int $tenantId, Closure $change): mixed
    {
        return DB::transaction(function () use ($tenantId, $change) {
            $admins = User::where('tenant_id', $tenantId)->where('role', 'admin');
            // Changes of one company wait here for each other, so two admins
            // cannot switch each other off at the same time.
            $admins->clone()->lockForUpdate()->pluck('id');
            $result = $change();
            abort_unless($admins->get()->contains(fn (User $user) => $user->mayLogIn()), 409, 'This is the last admin of the company. Make somebody else an admin first.');

            return $result;
        }, attempts: 5); // MySQL ends one of two changes that wait for each other
    }
}
