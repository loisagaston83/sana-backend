<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOperator;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * RouteStop (SANA-3) — parada de la Route concreta. Entidad TRANSITIVA: hereda
 * operator_id de la route (N4-padre, ADR-0016). Congelada al materializar desde un
 * template o creada ad-hoc. Es lo que consume la PWA del Recolector (SANA-4).
 */
class RouteStop extends BaseAuditableModel
{
    use BelongsToOperator;
    use HasFactory;
    use HasUuid;
    use SoftDeletes;

    protected $fillable = [
        'operator_id',
        'route_id',
        'sucursal_id',
        'sequence_order',
        'estimated_duration_min',
    ];

    /** Padre de tenancy: el operator_id se hereda de la route. */
    public function tenantParentRelation(): ?string
    {
        return 'route';
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(Route::class);
    }

    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(GeneratorSucursal::class, 'sucursal_id');
    }
}
