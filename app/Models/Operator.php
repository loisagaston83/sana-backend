<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

/**
 * Operator — tenant raíz del sistema (data-model §1).
 *
 * Persistencia + auto-gen de uuid + cast de caa_expires_at (T03 ciclo #1a).
 * Auditoría vía BaseAuditableModel (T03 ciclo #1b/#2d — ADR-0015): como Operator
 * es la raíz del tenant, override auditOperatorScopeId() para taggear con su
 * PROPIO id (no con operator_id). NO lleva BelongsToOperator (ES el scope, no
 * pertenece a uno).
 *
 * `uuid` no es asignable en masa: se genera en el hook creating si viene vacío.
 */
class Operator extends BaseAuditableModel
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

    /**
     * Operator es la raíz del tenant: su tag de scope es su propio id, no un
     * operator_id (que no tiene). Override del default de BaseAuditableModel.
     */
    protected function auditOperatorScopeId()
    {
        return $this->id;
    }

    /**
     * Usuarios con membresía ACTIVA en este operador (ADR-0017 D2).
     * Para todos (activos + revocados) usar allUsers().
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'operator_user')
            ->withPivot('status', 'joined_at')
            ->withTimestamps()
            ->wherePivot('status', 'active');
    }

    /**
     * Todas las membresías del operador (activas + revocadas), sin filtrar por status.
     */
    public function allUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'operator_user')
            ->withPivot('status', 'joined_at')
            ->withTimestamps();
    }
}
