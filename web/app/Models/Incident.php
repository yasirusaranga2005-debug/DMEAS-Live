<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Table(dateFormat: 'Y-m-d H:i:s.u')]
#[Fillable([
    'category_id',
    'district_id',
    'title',
    'description',
    'severity',
    'landmark',
    'latitude',
    'longitude',
    'occurred_at',
])]
class Incident extends Model
{
    public const CREATED_AT = 'reported_at';
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:6',
            'longitude' => 'decimal:6',
            'occurred_at' => 'datetime',
        ];
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class, 'district_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(
            DisasterCategory::class,
            'category_id'
        );
    }

    public function media(): HasMany
    {
        return $this->hasMany(
            IncidentMedia::class,
            'incident_id'
        );
    }

    public function statusEvents(): HasMany
    {
        return $this->hasMany(StatusEvent::class, 'incident_id')
            ->orderBy('sequence_no');
    }

    public function latestStatus(): HasOne
    {
        return $this->hasOne(StatusEvent::class, 'incident_id')
            ->latestOfMany('sequence_no');
    }
}