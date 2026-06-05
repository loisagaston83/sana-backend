<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * PickupCodeSequence (SANA-4) — correlativo del código de troquel (TRQ) por operador y
 * fecha. Infra de bajo nivel: PK compuesta (operator_id, date), sin id ni timestamps.
 * El GenerateTroquelJob hace `lockForUpdate` sobre la fila antes de incrementar
 * `last_sequence` para que dos jobs concurrentes no asignen el mismo TRQ.
 */
class PickupCodeSequence extends Model
{
    protected $table = 'pickup_code_sequences';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = [
        'operator_id',
        'date',
        'last_sequence',
    ];

    protected $casts = [
        'date' => 'date',
        'last_sequence' => 'integer',
    ];
}
