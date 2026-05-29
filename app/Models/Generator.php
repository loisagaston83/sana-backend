<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOperator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Generator — entidad generadora de residuos, primer hijo directo del Operator
 * (data-model; FK operator_id a operators).
 *
 * Persistencia + auto-gen de uuid + casts de fechas + SoftDeletes (T03 ciclo #2a).
 * Multi-tenant vía BelongsToOperator (ciclo #2b): operator_id se resuelve según
 * la precedencia de ADR-0016. Auditoría vía owen-it (ciclo #2c — ADR-0015): como
 * Generator es HIJO del tenant, generateTags() devuelve su operator_id (el id del
 * tenant al que pertenece), NO su propio id como hace Operator que es la raíz.
 *
 * Los 4 enums (category, size, sector, status) quedan como string (sin cast).
 * La transición de estado (auto-set de status_changed_at) es deuda, no se hace acá.
 *
 * `uuid` no es asignable en masa: se genera en el hook creating si viene vacío.
 */
class Generator extends Model implements Auditable
{
    use AuditableTrait;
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

    /**
     * Tag de scope del audit trail. Generator es hijo del tenant: su tag es el
     * operator_id al que pertenece (owen-it lo persiste como string en `tags`).
     */
    public function generateTags(): array
    {
        return [(string) $this->operator_id];
    }
}
