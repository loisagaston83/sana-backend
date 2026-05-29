<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Base de toda entidad de dominio auditable con scope de tenant (ADR-0015 / ADR-0016).
 *
 * Centraliza SOLO lo universal de la auditoría:
 *  - el contrato + trait de owen-it/laravel-auditing;
 *  - generateTags(), que devuelve el id del tenant al que pertenece la fila para
 *    alimentar idx_audits_tags (filtrado del audit trail por operador).
 *
 * generateTags() es un MÉTODO DE CLASE (no de trait) a propósito: así le gana al
 * generateTags() del trait de owen-it (Auditable.php, return []) sin necesidad de
 * resolver colisión con insteadof.
 *
 * El tag de scope se delega a auditOperatorScopeId(), cuyo DEFAULT es operator_id
 * (caso hijo, p. ej. Generator). La raíz del tenant (Operator) lo OVERRIDE para
 * devolver su propio id.
 *
 * NO incluye uuid / SoftDeletes / BelongsToOperator a propósito: esos varían por
 * entidad y quedan en cada modelo concreto.
 */
abstract class BaseAuditableModel extends Model implements Auditable
{
    use AuditableTrait;

    /**
     * Tag de scope del audit trail (owen-it lo persiste como string en `tags`).
     */
    public function generateTags(): array
    {
        return [(string) $this->auditOperatorScopeId()];
    }

    /**
     * Id del operador (tenant) al que pertenece esta fila, para el tag de scope.
     * Default = operator_id (entidad hija). La raíz override a su propio id.
     */
    protected function auditOperatorScopeId()
    {
        return $this->operator_id;
    }
}
