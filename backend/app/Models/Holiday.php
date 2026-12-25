<?php

namespace App\Models;

use App\Casts\Day;
use Illuminate\Database\Eloquent\Model;

/**
 * A day on which a company does not work. The admin enters them; the
 * application knows no list of its own.
 */
class Holiday extends Model
{
    use BelongsToTenant;

    protected $fillable = ['date', 'name', 'tenant_id'];

    protected function casts(): array
    {
        return ['date' => Day::class];
    }
}
