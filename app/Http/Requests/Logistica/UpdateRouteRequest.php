<?php

namespace App\Http\Requests\Logistica;

use App\Models\Driver;
use App\Models\Plant;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Edición de Route (PUT|PATCH /api/v1/routes/{uuid}). authZ via can:route.update.
 * Solo campos parciales; las paradas se editan por PUT /routes/{uuid}/stops. El
 * bloqueo "solo en draft" (route.locked) lo aplica RouteService::update.
 */
class UpdateRouteRequest extends FormRequest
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
            'plant_uuid' => ['sometimes', 'required', 'string', $this->belongsToOperatorRule(Plant::class, 'planta')],
            'driver_uuid' => ['sometimes', 'nullable', 'string', $this->belongsToOperatorRule(Driver::class, 'chofer')],
            'vehicle_uuid' => ['sometimes', 'nullable', 'string', $this->belongsToOperatorRule(Vehicle::class, 'vehículo')],
            'scheduled_at' => ['sometimes', 'required', 'date'],
            'notes' => ['sometimes', 'nullable', 'string'],
        ];
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    protected function belongsToOperatorRule(string $modelClass, string $label): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($modelClass, $label): void {
            if ($value === null) {
                return;
            }
            if (! $modelClass::where('uuid', $value)->exists()) {
                $fail("La {$label} no pertenece al operador o no existe.");
            }
        };
    }
}
