<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOperator;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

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
    use HasFactory;
    use HasUuid;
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

    /** Usuarios de portal (rol Generador) que representan a este generador (SANA-9). */
    public function portalUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'generator_user')->withTimestamps();
    }
}
