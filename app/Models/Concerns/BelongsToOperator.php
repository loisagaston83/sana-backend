<?php

namespace App\Models\Concerns;

use App\Exceptions\CrossTenantAssignmentException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

trait BelongsToOperator
{
    protected static function bootBelongsToOperator(): void
    {
        // Global scope: evaluated lazily at query time, not at boot time.
        // Check is deferred so seeder/console contexts without a bound operator work fine.
        static::addGlobalScope('operator', function (Builder $query) {
            if (app()->bound(\App\Models\Operator::class)) {
                $query->where(
                    $query->getModel()->getTable() . '.operator_id',
                    app(\App\Models\Operator::class)->id
                );
            }
        });

        // Resolución de operator_id en creating según la precedencia de ADR-0016.
        // operator_id NUNCA sale del request body (N1 — CA-G-06 / ADR-0003): eso lo
        // garantiza el middleware/validación aguas arriba. "Explícito" acá = un valor
        // asignado por código de confianza (no-null en el modelo en creating).
        static::creating(function (Model $model) {
            $explicit = $model->operator_id;

            if (app()->bound(\App\Models\Operator::class)) {
                // N3 — request context: el operator bindeado es soberano.
                $boundId = app(\App\Models\Operator::class)->id;

                if ($explicit === null) {
                    $model->operator_id = $boundId;

                    return;
                }

                if ((int) $explicit !== (int) $boundId) {
                    // Explícito ≠ bindeado → intento cross-tenant, no se pisa en silencio.
                    throw CrossTenantAssignmentException::conflict(get_class($model), $explicit, $boundId);
                }

                // Explícito == bindeado: ok, no se cambia nada.
                return;
            }

            // N4 — fuera de request (seeder/consola): el explícito por código gana.
            // La herencia desde el padre (N4-padre) es deuda y no está implementada acá;
            // hasta entonces, sin explícito y sin bindeado va directo a excepción
            // (reemplaza el viejo "deja null en silencio").
            if ($explicit === null) {
                throw CrossTenantAssignmentException::missingContext(get_class($model));
            }
        });
    }
}
