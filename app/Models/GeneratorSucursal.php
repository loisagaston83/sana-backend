<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOperator;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * GeneratorSucursal — sucursal/sede de un Generator. Entidad TRANSITIVA: cuelga
 * del Generator (FK generator_id), NO directo del Operator.
 *
 * operator_id está DENORMALIZADO (Gate 1) para que el global scope de
 * BelongsToOperator filtre sin JOIN. La invariante operator_id ==
 * generator.operator_id la garantiza el mecanismo N4-padre del trait:
 * tenantParentRelation() => 'generator' hace que el operator_id se HEREDE del
 * padre en creating (padre autoritativo, ADR-0016 / patrón 11).
 *
 * Tag de auditoría = operator_id, SIN override (igual que los hijos directos
 * Generator/Vehicle/Plant/Driver). business_hours es json nullable → cast
 * 'array'. lat/long decimal(10,7) NOT NULL; NO se castean (precedente Vehicle/
 * Plant). jurisdiction enum sin default. SIN inverso Generator::sucursales() (YAGNI).
 *
 * `uuid` no es asignable en masa: se genera en el hook creating si viene vacío.
 */
class GeneratorSucursal extends BaseAuditableModel
{
    use BelongsToOperator;
    use HasFactory;
    use HasUuid;
    use SoftDeletes;

    // Eloquent pluralizaría a "generator_sucursals"; la tabla es "generator_sucursales".
    protected $table = 'generator_sucursales';

    protected $fillable = [
        'generator_id',
        'operator_id',
        'alias',
        'address_street',
        'address_number',
        'address_apartment',
        'address_city',
        'address_province',
        'address_postal_code',
        'latitude',
        'longitude',
        'phone',
        'contact_email',
        'business_hours',
        'pickup_window',
        'special_instructions',
        'jurisdiction',
        'active',
    ];

    protected $casts = [
        'business_hours' => 'array',
        'active' => 'boolean',
    ];

    /**
     * Padre de tenancy: el operator_id se hereda del Generator (N4-padre).
     */
    public function tenantParentRelation(): ?string
    {
        return 'generator';
    }

    /**
     * Generator padre de esta sucursal.
     */
    public function generator(): BelongsTo
    {
        return $this->belongsTo(Generator::class);
    }

    /**
     * Tipos de residuo ESPERADOS en esta sucursal (P60 → S36). Pivote puro
     * sucursal_residue_type. Fuente de `expected_residue_types` en F1 (GET /me/route-today).
     */
    public function residueTypes(): BelongsToMany
    {
        return $this->belongsToMany(ResidueType::class, 'sucursal_residue_type', 'sucursal_id', 'residue_type_id');
    }

    /**
     * Responsables de la sucursal (TODOS). Usado para responsibles_count en el listado
     * de gestión (contracts/generators.md, SANA-2).
     */
    public function responsibles(): HasMany
    {
        return $this->hasMany(GeneratorResponsible::class, 'sucursal_id');
    }

    /**
     * Responsables HABILITADOS a firmar (solo `active`, data-model §4). Lo consume F1
     * (GET /me/route-today): el chofer no debe ver firmantes inactivos.
     */
    public function activeResponsibles(): HasMany
    {
        return $this->hasMany(GeneratorResponsible::class, 'sucursal_id')->where('active', true);
    }
}
