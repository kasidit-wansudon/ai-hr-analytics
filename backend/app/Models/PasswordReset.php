<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A one-time code with which somebody chooses a new password. An admin or a
 * command on the server makes it, and a person hands it over; only its hash is
 * stored. One per account, so a new code ends the old one.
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
     * Makes a new code for this account. The answer is the only place where it
     * can be read.
     *
     * @return array{string, CarbonInterface} the code and until when it works
     */
    public static function issue(User $user, ?User $by): array
    {
        $code = Str::random(48);
        $expires = now()->addMinutes(self::MINUTES);
        DB::transaction(function () use ($by, $user, $code, $expires) {
            self::updateOrCreate(['user_id' => $user->id], ['code_hash' => self::hash($code), 'expires_at' => $expires, 'tenant_id' => $user->tenant_id]);
            LogEntry::add($by, 'account.reset_link', $user);
        });

        return [$code, $expires];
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
