<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOperator;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Reception (SANA-5) — recepción en planta de un Pickup. Hijo directo del Operator.
 *
 * Patrón de entidad de dominio (igual que Plant/Route): BaseAuditableModel +
 * BelongsToOperator + HasUuid + SoftDeletes. `uuid` server-side (HasUuid).
 *
 * Dos acciones: abrir (copia el peso declarado, `received_at` null) y reconciliar
 * (pesa, calcula discrepancia, sella `received_at`). Los campos computados de la
 * reconciliación (received_weight_kg, discrepancy_*, received_at) NO son fillable: los
 * setea el ReceptionService vía forceFill, no la asignación masiva.
 */
class Reception extends BaseAuditableModel
{
    use BelongsToOperator;
    use HasFactory;
    use HasUuid;
    use SoftDeletes;

    protected $fillable = [
        'operator_id',
        'pickup_id',
        'plant_id',
        'declared_weight_kg',
        'pickup_tag_code',
    ];

    protected $casts = [
        'discrepancy_flagged' => 'boolean',
        'received_at' => 'datetime',
    ];

    /** Reconciliada = ya se pesó y selló (received_at no nulo). */
    public function isReconciled(): bool
    {
        return $this->received_at !== null;
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(Operator::class);
    }

    public function pickup(): BelongsTo
    {
        return $this->belongsTo(Pickup::class);
    }

    public function plant(): BelongsTo
    {
        return $this->belongsTo(Plant::class);
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by_user_id');
    }
}
