<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOperator;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Vehicle — vehículo de la flota, hijo directo del Operator (FK operator_id).
 *
 * Patrón consolidado de entidad de dominio hija (T03 #4): extends
 * BaseAuditableModel (auditoría + tag de scope = operator_id por default, sin
 * override) + BelongsToOperator (multi-tenant, precedencia ADR-0016) +
 * SoftDeletes.
 *
 * allowed_states es la primera columna JSON del dominio → cast 'array'. Los 2
 * enums (vehicle_type, status) quedan string. max_capacity_kg NO se castea
 * (queda string decimal). La relación con residue_types vive en el ciclo #5.
 *
 * `uuid` no es asignable en masa: se genera en el hook creating si viene vacío.
 */
class Vehicle extends BaseAuditableModel
{
    use BelongsToOperator;
    use HasFactory;
    use HasUuid;
    use SoftDeletes;

    protected $fillable = [
        'operator_id',
        'plate',
        'brand',
        'model',
        'year',
        'vehicle_type',
        'max_capacity_kg',
        'allowed_states',
        'caa_number',
        'caa_expires_at',
        'insurance_expires_at',
        'vtv_expires_at',
        'status',
        'notes',
    ];

    protected $casts = [
        'caa_expires_at' => 'date',
        'insurance_expires_at' => 'date',
        'vtv_expires_at' => 'date',
        'allowed_states' => 'array',
    ];

    /**
     * Tipos de residuo que este vehículo está habilitado a transportar.
     * Pivote PURO vehicle_residue_type (PK compuesta, sin status/timestamps):
     * belongsToMany simple, sin wherePivot (no es la convención activas/all).
     */
    public function residueTypes(): BelongsToMany
    {
        return $this->belongsToMany(ResidueType::class, 'vehicle_residue_type');
    }
}
