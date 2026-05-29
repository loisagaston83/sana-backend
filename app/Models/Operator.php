<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Operator — tenant raíz del sistema (data-model §1).
 *
 * Forma "bare" (T03 ciclo #1a): persistencia + auto-gen de uuid + cast de
 * caa_expires_at. NO lleva BelongsToOperator (ES el scope, no pertenece a uno)
 * ni el trait Auditable todavía (se aplica en un ciclo posterior).
 *
 * `uuid` no es asignable en masa: se genera en el hook creating si viene vacío.
 */
class Operator extends Model
{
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
}
