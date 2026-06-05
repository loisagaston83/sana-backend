<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOperator;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * PickupTag (SANA-4) — etiqueta/QR del talonario pre-impreso. Online-only (NO offline):
 * se gestiona online y el chofer la descarga al iniciar turno. Hijo directo del Operator
 * (operator_id). `code` es la identidad del QR (no lleva uuid). `status` NO es fillable:
 * cambia por los métodos de ciclo (issued → assigned → used → lost).
 */
class PickupTag extends BaseAuditableModel
{
    use BelongsToOperator;
    use HasFactory;

    public const STATUS_ISSUED = 'issued';

    public const STATUS_ASSIGNED = 'assigned';

    public const STATUS_USED = 'used';

    public const STATUS_LOST = 'lost';

    protected $fillable = [
        'code',
        'operator_id',
        'assigned_to_driver_id',
        'assigned_at',
        'status',
    ];

    protected $casts = [
        'assigned_at' => 'datetime',
        'used_at' => 'datetime',
    ];

    public function isUsed(): bool
    {
        return $this->status === self::STATUS_USED;
    }

    /** Marca la etiqueta como usada por un Pickup (al sincronizar la recolección). */
    public function markUsed(int $pickupId): void
    {
        $this->forceFill([
            'status' => self::STATUS_USED,
            'pickup_id' => $pickupId,
            'used_at' => now(),
        ])->save();
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(Operator::class);
    }

    public function pickup(): BelongsTo
    {
        return $this->belongsTo(Pickup::class);
    }
}
