<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * PickupAttachment (SANA-4) — foto del retiro en S3. Parte del agregado Pickup;
 * `uuid` del cliente (fillable, idempotencia de subida). Sin operator_id: tenant vía
 * el Pickup padre.
 */
class PickupAttachment extends Model
{
    use HasFactory;
    use HasUuid;

    protected $fillable = [
        'uuid',
        'pickup_id',
        'type',
        'file_path',
        'file_size',
        'mime_type',
        'uploaded_at',
        'uploaded_by_user_id',
    ];

    protected $casts = [
        'uploaded_at' => 'datetime',
    ];

    public function pickup(): BelongsTo
    {
        return $this->belongsTo(Pickup::class);
    }
}
