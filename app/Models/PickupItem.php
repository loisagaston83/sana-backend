<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * PickupItem (SANA-4) — detalle por tipo de residuo de un Pickup (bolsas, peso).
 * Parte del agregado Pickup; `uuid` del cliente (fillable, idempotencia del sync).
 * Sin operator_id ni BelongsToOperator: el tenant se resuelve vía el Pickup padre.
 */
class PickupItem extends Model
{
    use HasFactory;
    use HasUuid;

    protected $fillable = [
        'uuid',
        'pickup_id',
        'residue_type_id',
        'bag_count',
        'declared_weight_kg',
        'notes',
    ];

    public function pickup(): BelongsTo
    {
        return $this->belongsTo(Pickup::class);
    }

    public function residueType(): BelongsTo
    {
        return $this->belongsTo(ResidueType::class);
    }
}
