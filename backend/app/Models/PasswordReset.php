<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A one-time code with which somebody chooses a new password. An admin makes
 * it and hands it over; only its hash is stored. One per account, so a new
 * code ends the old one.
 */
class PasswordReset extends Model
{
    use BelongsToTenant;

    public const MINUTES = 60;

    protected $fillable = ['user_id', 'code_hash', 'expires_at', 'tenant_id'];

    protected $hidden = ['code_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    /**
     * The code is long and random, so a fast hash is enough and can be searched.
     */
    public static function hash(string $code): string
    {
        return hash('sha256', $code);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
