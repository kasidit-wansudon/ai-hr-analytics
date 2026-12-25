<?php

namespace App\Models;

use App\Casts\Day;
use Illuminate\Database\Eloquent\Model;

class Report extends Model
{
    use BelongsToTenant;

    protected $fillable = ['title', 'type', 'date_from', 'date_to', 'file_path', 'generated_by', 'tenant_id'];

    protected function casts(): array
    {
        return ['date_from' => Day::class, 'date_to' => Day::class];
    }
}
