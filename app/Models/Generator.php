<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOperator;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Generator — entidad generadora de residuos, primer hijo directo del Operator
 * (data-model; FK operator_id a operators).
 *
 * Persistencia + auto-gen de uuid + casts de fechas + SoftDeletes (T03 ciclo #2a).
 * Multi-tenant vía BelongsToOperator (ciclo #2b): operator_id se resuelve según
 * la precedencia de ADR-0016. Auditoría vía BaseAuditableModel (ciclo #2c/#2d —
 * ADR-0015): como Generator es HIJO del tenant, usa el default
 * auditOperatorScopeId() = operator_id (no override), por lo que el tag del audit
 * es el id del tenant al que pertenece.
 *
 * Los 4 enums (category, size, sector, status) quedan como string (sin cast).
 * La transición de estado (auto-set de status_changed_at) es deuda, no se hace acá.
 *
 * `uuid` no es asignable en masa: se genera en el hook creating si viene vacío.
 */
class Generator extends BaseAuditableModel
{
    use BelongsToOperator;
    use SoftDeletes;

    protected $fillable = [
        'operator_id',
        'business_name',
        'cuit',
        'category',
        'size',
        'sector',
        'opds_registration',
        'municipal_license',
        'sisa_code',
        'caa_number',
        'caa_issued_at',
        'caa_expires_at',
        'status',
        'status_changed_at',
        'status_reason',
        'notes',
    ];

    protected $casts = [
        'caa_issued_at' => 'date',
        'caa_expires_at' => 'date',
        'status_changed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (Generator $generator): void {
            if (empty($generator->uuid)) {
                $generator->uuid = (string) Str::uuid();
            }
        });
    }
}
