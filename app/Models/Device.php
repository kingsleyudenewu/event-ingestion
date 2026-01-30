<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Device extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'uid',
        'name',
        'status',
        'last_event_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'last_event_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    public static function findOrCreateForTenant(Tenant $tenant, string $uid): static
    {
        return static::firstOrCreate(
            ['tenant_id' => $tenant->id, 'uid' => $uid],
            ['name' => $uid]
        );
    }
}
