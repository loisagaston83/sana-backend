<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Operator — tenant raíz del sistema (data-model §1).
 *
 * Persistencia + auto-gen de uuid + cast de caa_expires_at (T03 ciclo #1a).
 * Auditoría vía owen-it/laravel-auditing (T03 ciclo #1b — ADR-0015): como
 * Operator es la raíz del tenant, generateTags() devuelve su PROPIO id como
 * tag de scope (alimenta idx_audits_tags). NO lleva BelongsToOperator (ES el
 * scope, no pertenece a uno).
 *
 * `uuid` no es asignable en masa: se genera en el hook creating si viene vacío.
 */
class Operator extends Model implements Auditable
{
    use AuditableTrait;

    protected $fillable = [
        'business_name',
        'cuit',
        'caa_number',
        'caa_expires_at',
        'municipal_license',
        'provincial_license',
        'default_timezone',
        'default_currency',
        'logo_url',
        'status',
    ];

    protected $casts = [
        'caa_expires_at' => 'date',
    ];

    protected static function booted(): void
    {
        static::creating(function (Operator $operator): void {
            if (empty($operator->uuid)) {
                $operator->uuid = (string) Str::uuid();
            }
        });
    }

    /**
     * Tag de scope del audit trail. Operator es la raíz del tenant: su tag
     * es su propio id (owen-it lo persiste como string vía implode en `tags`).
     */
    public function generateTags(): array
    {
        return [(string) $this->id];
    }
}
