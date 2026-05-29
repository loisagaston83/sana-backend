<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Auto-generación de `uuid` en el hook creating (T03 — refactor puro).
 *
 * Extrae el hook duplicado de Operator/Generator/Vehicle. Preserva el
 * comportamiento EXACTO: si `uuid` viene vacío, se puebla con Str::uuid()
 * casteado a string. `uuid` no es asignable en masa: nunca sale del request.
 *
 * Usa la convención bootTrait de Eloquent (bootHasUuid), independiente de
 * booted() y de bootBelongsToOperator(). El hook toca solo la columna `uuid`,
 * por lo que el orden relativo a otros hooks creating es irrelevante.
 */
trait HasUuid
{
    protected static function bootHasUuid(): void
    {
        static::creating(function (Model $model): void {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }
}
