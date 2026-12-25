<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * Keeps companies apart: during a request every query of the model sees only
 * the company of the user, route parameters included. Without a user, as in
 * scheduled commands, the caller has to name the company.
 */
trait BelongsToTenant
{
    protected static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $query) {
            if (Auth::hasUser()) {
                $query->where($query->qualifyColumn('tenant_id'), Auth::user()->tenant_id);
            }
        });
        static::creating(function (self $model) {
            $model->tenant_id ??= Auth::user()?->tenant_id;
        });
    }
}
