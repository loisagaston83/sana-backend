<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOperator;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Driver — chofer/recolector, hijo directo del Operator (FK operator_id).
 *
 * Patrón consolidado de entidad de dominio hija (igual que Generator/Vehicle/
 * Plant): extends BaseAuditableModel (auditoría + tag de scope = operator_id
 * por default, SIN override) + BelongsToOperator (multi-tenant, precedencia
 * ADR-0016) + HasUuid + SoftDeletes.
 *
 * Vínculo con User: 1:N global / 1:1 por operador (ADR-0014 / REGLA-037 modelo
 * B) — la misma persona puede ser chofer de N operadores. El unique compuesto
 * (operator_id, user_id) lo garantiza a nivel DB (patrón 13). La lógica de
 * dominio "ya es chofer del operador activo" vive en capa superior (Service),
 * NO acá.
 *
 * weekly_days_off es json NOT NULL → cast 'array'. status queda string (enum a
 * nivel DB). license_expires_at / hazardous_training_expires_at → cast 'date'
 * (precedente Vehicle/Generator).
 *
 * `uuid` no es asignable en masa: se genera en el hook creating si viene vacío.
 */
class Driver extends BaseAuditableModel
{
    use BelongsToOperator;
    use HasFactory;
    use HasUuid;
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'operator_id',
        'first_name',
        'last_name',
        'dni',
        'phone',
        'license_number',
        'license_class',
        'license_expires_at',
        'hazardous_training_cert',
        'hazardous_training_expires_at',
        'preferred_zone',
        'weekly_days_off',
        'status',
        'notes',
    ];

    protected $casts = [
        'license_expires_at' => 'date',
        'hazardous_training_expires_at' => 'date',
        'weekly_days_off' => 'array',
    ];

    /**
     * Usuario (identidad global) vinculado a este chofer.
     * belongsTo: 1:N global, 1:1 por operador (ADR-0014). Sin inverso
     * User::drivers() (YAGNI).
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
