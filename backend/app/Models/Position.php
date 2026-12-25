<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Position extends Model
{
    use BelongsToTenant;

    protected $fillable = ['title', 'level', 'department_id', 'tenant_id'];
}
