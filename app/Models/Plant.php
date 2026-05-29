<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOperator;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Plant — planta de tratamiento, hijo directo del Operator (FK operator_id).
 *
 * Patrón consolidado de entidad de dominio hija (igual que Generator/Vehicle):
 * extends BaseAuditableModel (auditoría + tag de scope = operator_id por
 * default, SIN override) + BelongsToOperator (multi-tenant, precedencia
 * ADR-0016) + HasUuid + SoftDeletes.
 *
 * Plant es auditable (REGLA-029): el comentario de la migración plants que la
 * declara "sin Auditable" es pre-REGLA-029 y quedó stale (deuda conocida).
 *
 * name es NO-unique por decisión (T01-M Q6): la pregunta (operator_id, name)
 * queda abierta. latitude/longitude son decimal(10,7) NOT NULL (REGLA-040);
 * NO se castean (igual que Vehicle::max_capacity_kg, quedan string decimal).
 *
 * `uuid` no es asignable en masa: se genera en el hook creating si viene vacío.
 */
class Plant extends BaseAuditableModel
{
    use BelongsToOperator;
    use HasFactory;
    use HasUuid;
    use SoftDeletes;

    protected $fillable = [
        'operator_id',
        'name',
        'address_street',
        'address_number',
        'address_city',
        'address_province',
        'latitude',
        'longitude',
        'active',
    ];

    protected $casts = [
        'active' => 'boolean',
    ];

    /**
     * Tipos de residuo que esta planta está habilitada a recibir.
     * Pivote PURO plant_residue_type (PK compuesta, sin status/timestamps):
     * belongsToMany simple, sin wherePivot — espejo de Vehicle::residueTypes().
     */
    public function residueTypes(): BelongsToMany
    {
        return $this->belongsToMany(ResidueType::class, 'plant_residue_type');
    }
}
