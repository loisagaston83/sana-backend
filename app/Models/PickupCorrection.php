<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * PickupCorrection (SANA-4 / F4) — corrección post-firma de un Pickup inmutable.
 * `status` NO es fillable: nace 'pending' (default DB) y solo cambia por approve()/
 * reject(). La regla de segregación (approved_by != requested_by) vive en el service.
 * `uuid` puede originarse en back (fillable, autogenerado si viene vacío).
 */
class PickupCorrection extends Model
{
    use HasFactory;
    use HasUuid;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'uuid',
        'pickup_id',
        'field_corrected',
        'old_value',
        'new_value',
        'reason',
        'requested_by_user_id',
    ];

    protected $casts = [
        'approved_at' => 'datetime',
    ];

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /** Aprobación por un usuario distinto del solicitante (regla en el service). */
    public function approve(int $approvedByUserId): void
    {
        $this->forceFill([
            'status' => self::STATUS_APPROVED,
            'approved_by_user_id' => $approvedByUserId,
            'approved_at' => now(),
        ])->save();
    }

    public function reject(int $approvedByUserId): void
    {
        $this->forceFill([
            'status' => self::STATUS_REJECTED,
            'approved_by_user_id' => $approvedByUserId,
            'approved_at' => now(),
        ])->save();
    }

    public function pickup(): BelongsTo
    {
        return $this->belongsTo(Pickup::class);
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }
}
