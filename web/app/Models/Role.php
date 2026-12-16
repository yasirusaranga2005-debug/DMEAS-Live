<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

// The roles migration defines only id, code and name.
#[Table(timestamps: false)]
class Role extends Model
{
    // A role can have zero or more users.
    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'role_id');
    }
}
