<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table(timestamps: false)]
class District extends Model
{
    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(Incident::class, 'district_id');
    }
}