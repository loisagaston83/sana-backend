<?php

namespace App\Http\Requests\Logistica;

use App\Models\Driver;
use App\Models\GeneratorSucursal;
use App\Models\Plant;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Alta de Route ad-hoc (POST /api/v1/routes). authZ via can:route.create en la ruta.
 *
 * `operator_id` y `status` NO se aceptan (los maneja el modelo/scope). Las FKs viajan
 * como uuid y se validan cross-tenant: como el global scope de BelongsToOperator está
 * activo (operador bindeado por resolve.operator), una query scopeada por uuid NO
 * matchea entidades de otro operador → el closure falla con mensaje claro.
 */
class StoreRouteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'plant_uuid' => ['required', 'string', $this->belongsToOperatorRule(Plant::class, 'planta')],
            'driver_uuid' => ['nullable', 'string', $this->belongsToOperatorRule(Driver::class, 'chofer')],
            'vehicle_uuid' => ['nullable', 'string', $this->belongsToOperatorRule(Vehicle::class, 'vehículo')],
            'scheduled_at' => ['required', 'date'],
            'notes' => ['nullable', 'string'],
            'stops' => ['nullable', 'array'],
            'stops.*.sucursal_uuid' => ['required', 'string', $this->belongsToOperatorRule(GeneratorSucursal::class, 'sucursal')],
            'stops.*.sequence_order' => ['required', 'integer', 'min:1', 'distinct'],
            'stops.*.estimated_duration_min' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * Regla cross-tenant: el uuid debe resolver a una fila del modelo dentro del
     * operador activo (el global scope lo garantiza).
     *
     * @param  class-string<Model>  $modelClass
     */
    protected function belongsToOperatorRule(string $modelClass, string $label): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($modelClass, $label): void {
            if (! $modelClass::where('uuid', $value)->exists()) {
                $fail("La {$label} no pertenece al operador o no existe.");
            }
        };
    }
}
