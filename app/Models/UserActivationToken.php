<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * UserActivationToken — token de activación de cuenta (T01-D / data-model NC-7).
 *
 * NO es entidad de dominio auditable: es una tabla de tokens (single-use,
 * renovable). Por eso NO lleva HasUuid, SoftDeletes ni Auditable — modelo
 * Eloquent plano.
 *
 * `$timestamps = false`: la tabla tiene `created_at` (useCurrent en la migración)
 * pero NO `updated_at`; con timestamps activos Eloquent intentaría escribir
 * `updated_at` y rompería. Cuelga 1:N de User (FK user_id) vía
 * User::activationTokens().
 */
class UserActivationToken extends Model
{
    use HasFactory;

    protected $table = 'user_activation_tokens';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'token',
        'expires_at',
        'used_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'used_at' => 'datetime',
    ];
}
