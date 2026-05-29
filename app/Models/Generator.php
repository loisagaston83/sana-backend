<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOperator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Generator — entidad generadora de residuos, primer hijo directo del Operator
 * (data-model; FK operator_id a operators).
 *
 * Forma "bare" (T03 ciclo #2a): persistencia + auto-gen de uuid + casts de
 * fechas + SoftDeletes. Todavía NO lleva BelongsToOperator (ciclo #2b) ni el
 * trait Auditable (ciclo #2c); en 2a operator_id se pasa explícito.
 *
 * Los 4 enums (category, size, sector, status) quedan como string (sin cast).
 * La transición de estado (auto-set de status_changed_at) es deuda, no se hace acá.
 *
 * `uuid` no es asignable en masa: se genera en el hook creating si viene vacío.
 */
class Generator extends Model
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
