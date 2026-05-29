<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Se lanza cuando la resolución de operator_id en BelongsToOperator no puede
 * cerrarse sin riesgo de cruzar tenants (ADR-0016):
 *
 *  - conflict():       hay operator_id explícito por código y choca con el
 *                      operator bindeado en el container (intento cross-tenant).
 *  - missingContext(): no hay operator bindeado ni operator_id explícito; no
 *                      se inventa un tenant por default.
 *
 * Los factories arman un mensaje útil para debug (clase del modelo + ids en
 * conflicto), SIN volcar el modelo entero ni atributos sensibles.
 */
class CrossTenantAssignmentException extends RuntimeException
{
    public static function conflict(string $modelClass, int|string $explicitOperatorId, int|string $boundOperatorId): self
    {
        return new self(sprintf(
            'Cross-tenant assignment blocked on [%s]: explicit operator_id=%s conflicts with bound operator_id=%s.',
            $modelClass,
            $explicitOperatorId,
            $boundOperatorId
        ));
    }

    public static function missingContext(string $modelClass): self
    {
        return new self(sprintf(
            'Cannot resolve operator_id on [%s]: no operator bound and no explicit operator_id provided.',
            $modelClass
        ));
    }
}
