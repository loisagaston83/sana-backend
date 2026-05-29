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
            // N4-PADRE — entidad transitiva: el operator_id SALE del padre de tenancy.
            // Solo aplica si el modelo declara tenantParentRelation() (default null →
            // los hijos directos siguen el flujo N1-N4 de abajo, sin cambio de comportamiento).
            $parentRelation = $model->tenantParentRelation();

            if ($parentRelation !== null) {
                $parentOperatorId = static::resolveTenantParentOperatorId($model, $parentRelation);

                $explicit = $model->operator_id;
                if ($explicit !== null && (int) $explicit !== (int) $parentOperatorId) {
                    // Explícito ≠ padre → intento cross-tenant, no se pisa en silencio.
                    throw CrossTenantAssignmentException::conflict(get_class($model), $explicit, $parentOperatorId);
                }

                if (app()->bound(\App\Models\Operator::class)) {
                    $boundId = app(\App\Models\Operator::class)->id;
                    if ((int) $boundId !== (int) $parentOperatorId) {
                        // Bindeado ≠ padre → mismo guardrail cross-tenant.
                        throw CrossTenantAssignmentException::conflict(get_class($model), $boundId, $parentOperatorId);
                    }
                }

                // Padre autoritativo (D1): el operator_id de la fila es el del padre.
                $model->operator_id = $parentOperatorId;

                return;
            }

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
            // Para entidades transitivas la herencia desde el padre se resuelve arriba
            // (N4-padre); acá, sin explícito y sin bindeado, va directo a excepción.
            if ($explicit === null) {
                throw CrossTenantAssignmentException::missingContext(get_class($model));
            }
        });
    }

    /**
     * Nombre de la relación belongsTo hacia el padre del que esta entidad HEREDA el
     * operator_id (N4-padre, D3). Default null = hijo directo del Operator (resolución
     * N1-N4 sin cambios). Las entidades transitivas (p. ej. GeneratorSucursal) la
     * sobreescriben con el nombre de su relación padre (p. ej. 'generator').
     */
    public function tenantParentRelation(): ?string
    {
        return null;
    }

    /**
     * Lee el operator_id del padre de tenancy vía la relación declarada (D2). Query
     * simple SIN global scopes (withoutScopes) para distinguir "padre inexistente" de
     * "padre de otro tenant" que el scope ocultaría. Si la FK del padre está ausente o
     * el padre no existe → missingContext (excepción CLARA, no un QueryException de FK).
     */
    protected static function resolveTenantParentOperatorId(Model $model, string $relationName)
    {
        $relation = $model->{$relationName}();
        $parentId = $model->getAttribute($relation->getForeignKeyName());

        if ($parentId === null) {
            throw CrossTenantAssignmentException::missingContext(get_class($model));
        }

        $parent = $relation->getRelated()->newQueryWithoutScopes()->find($parentId);

        if ($parent === null) {
            throw CrossTenantAssignmentException::missingContext(get_class($model));
        }

        return $parent->operator_id;
    }
}
