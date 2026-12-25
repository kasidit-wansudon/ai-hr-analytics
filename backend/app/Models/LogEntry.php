<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Who changed what. Entries are only added; nothing in the application changes
 * or deletes them. Never put a password or a code into the details.
 */
class LogEntry extends Model
{
    use BelongsToTenant;

    // The first part of every action.
    public const KINDS = ['account', 'employee', 'salary', 'leave', 'holiday'];

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'user_name', 'action', 'subject_id', 'subject_name', 'details', 'tenant_id'];

    protected function casts(): array
    {
        return ['details' => 'array'];
    }

    /**
     * Call this in the transaction of the change, so that there is never one without the other.
     * Without a user it was a command on the server.
     */
    public static function add(?User $by, string $action, Model $about, array $details = []): void
    {
        self::create([
            'user_id' => $by?->id,
            'user_name' => $by->name ?? 'a command on the server',
            'action' => $action,
            'subject_id' => $about->getKey(),
            'subject_name' => $about instanceof Employee ? $about->full_name : $about->name,
            'details' => $details,
            'tenant_id' => $by->tenant_id ?? $about->tenant_id,
        ]);
    }
}
