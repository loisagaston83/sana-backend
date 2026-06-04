<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOperator;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * RouteTemplate (SANA-3) — plantilla recurrente de ruta, hijo directo del Operator.
 *
 * Patrón consolidado (igual que Plant/Driver): extends BaseAuditableModel +
 * BelongsToOperator + HasUuid + SoftDeletes. `recurrence` es json NOT NULL → cast
 * 'array'; en el MVP solo {freq:weekly, days_of_week:[...]} (S35). Materializa Routes
 * vía routes:materialize (ADR-0024); editarla NO afecta rutas ya generadas.
 */
class RouteTemplate extends BaseAuditableModel
{
    use BelongsToOperator;
    use HasFactory;
    use HasUuid;
    use SoftDeletes;

    protected $fillable = [
        'operator_id',
        'plant_id',
        'name',
        'recurrence',
        'active',
    ];

    protected $casts = [
        'recurrence' => 'array',
        'active' => 'boolean',
    ];

    public function plant(): BelongsTo
    {
        return $this->belongsTo(Plant::class);
    }

    /** Paradas de la plantilla, en orden de visita. */
    public function stops(): HasMany
    {
        return $this->hasMany(RouteTemplateStop::class, 'template_id')->orderBy('sequence_order');
    }
}
