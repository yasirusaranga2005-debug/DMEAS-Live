<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('incident_media', dateFormat: 'Y-m-d H:i:s.u')]
#[Hidden(['storage_key', 'sha256'])]
class IncidentMedia extends Model
{
    public const UPDATED_AT = null;

    public function incident(): BelongsTo
    {
        return $this->belongsTo(
            Incident::class,
            'incident_id'
        );
    }
}