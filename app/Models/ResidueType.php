<?php

namespace App\Models;

use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * ResidueType — catálogo GLOBAL de tipos de residuo (data-model T01-A).
 *
 * Compartido entre todos los operadores: NO lleva operator_id ni
 * BelongsToOperator (no pertenece a un tenant), NO lleva SoftDeletes. La baja
 * lógica es la columna `active` (boolean, default true en la migración).
 *
 * Mismo patrón de "raíz global" que Operator: extends BaseAuditableModel con
 * override auditOperatorScopeId()→id, por lo que el tag del audit es su PROPIO
 * id (no un operator_id que no existe). uuid auto-generado vía HasUuid.
 *
 * `uuid` no es asignable en masa: se genera en el hook creating si viene vacío.
 */
class ResidueType extends BaseAuditableModel
{
    use HasFactory;
    use HasUuid;

    protected $fillable = [
        'code',
        'name',
        'description',
        'color_code',
        'hazard_class',
        'active',
    ];

    protected $casts = [
        'active' => 'boolean',
    ];

    /**
     * Catálogo global: su tag de scope es su propio id, no un operator_id (que
     * no tiene). Override del default de BaseAuditableModel (= operator_id).
     */
    protected function auditOperatorScopeId()
    {
        return $this->id;
    }

    /**
     * Vehículos habilitados para transportar este tipo de residuo.
     * Pivote PURO vehicle_residue_type (PK compuesta, sin status): belongsToMany
     * simple, sin wherePivot.
     */
    public function vehicles(): BelongsToMany
    {
        return $this->belongsToMany(Vehicle::class, 'vehicle_residue_type');
    }
}
