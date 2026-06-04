<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOperator;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * RouteTemplateStop (SANA-3) — parada de una plantilla. Entidad TRANSITIVA: hereda
 * operator_id del template (N4-padre, ADR-0016), igual que GeneratorSucursal hereda
 * del Generator. `uuid` auto-generado.
 */
class RouteTemplateStop extends BaseAuditableModel
{
    use BelongsToOperator;
    use HasFactory;
    use HasUuid;
    use SoftDeletes;

    protected $fillable = [
        'operator_id',
        'template_id',
        'sucursal_id',
        'sequence_order',
        'estimated_duration_min',
    ];

    /** Padre de tenancy: el operator_id se hereda del template. */
    public function tenantParentRelation(): ?string
    {
        return 'template';
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(RouteTemplate::class, 'template_id');
    }

    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(GeneratorSucursal::class, 'sucursal_id');
    }
}
