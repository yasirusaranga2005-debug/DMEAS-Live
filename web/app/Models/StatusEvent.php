<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table(dateFormat: 'Y-m-d H:i:s.u')]
class StatusEvent extends Model
{
    public const CREATED_AT = 'recorded_at';
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['sequence_no' => 'integer'];
    }

    public function incident(): BelongsTo
    {
        return $this->belongsTo(
            Incident::class,
            'incident_id'
        );
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}