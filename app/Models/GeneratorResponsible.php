<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOperator;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * GeneratorResponsible — persona responsable de una sucursal de generador.
 * Entidad TRANSITIVA: cuelga de GeneratorSucursal (FK sucursal_id), NO directo
 * del Operator.
 *
 * operator_id está DENORMALIZADO (Gate 1) y se HEREDA de la Sucursal padre vía
 * el mecanismo N4-padre del trait: tenantParentRelation() => 'sucursal' (un solo
 * salto; la Sucursal ya tiene operator_id denormalizado).
 *
 * PRIMERA entidad del proyecto SIN SoftDeletes: la baja lógica es la columna
 * `active` (boolean default true), no un deleted_at — los troqueles firmados no
 * deben invalidarse al desactivar (data-model §4 / contracts/generators.md).
 *
 * Tag de auditoría = operator_id, SIN override (igual que las demás entidades de
 * dominio). SIN inverso GeneratorSucursal::responsibles() (YAGNI).
 *
 * `uuid` no es asignable en masa: se genera en el hook creating si viene vacío.
 */
class GeneratorResponsible extends BaseAuditableModel
{
    use BelongsToOperator;
    use HasFactory;
    use HasUuid;

    protected $fillable = [
        'sucursal_id',
        'operator_id',
        'name',
        'dni',
        'role',
        'phone',
        'email',
        'active',
    ];

    protected $casts = [
        'active' => 'boolean',
    ];

    /**
     * Padre de tenancy: el operator_id se hereda de la Sucursal (N4-padre).
     */
    public function tenantParentRelation(): ?string
    {
        return 'sucursal';
    }

    /**
     * Sucursal a la que pertenece este responsable.
     */
    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(GeneratorSucursal::class);
    }
}
