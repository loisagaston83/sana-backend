<?php

namespace App\Http\Requests\Logistica;

use App\Models\GeneratorSucursal;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Sync de paradas de una Route (PUT /api/v1/routes/{uuid}/stops). authZ via
 * can:route.update. Reemplaza el set completo. sequence_order distinct para no chocar
 * con el unique (route_id, sequence_order).
 */
class PutRouteStopsRequest extends FormRequest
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
            'stops' => ['required', 'array', 'min:1'],
            'stops.*.sucursal_uuid' => ['required', 'string', $this->belongsToOperatorRule()],
            'stops.*.sequence_order' => ['required', 'integer', 'min:1', 'distinct'],
            'stops.*.estimated_duration_min' => ['nullable', 'integer', 'min:0'],
        ];
    }

    protected function belongsToOperatorRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if (! GeneratorSucursal::where('uuid', $value)->exists()) {
                $fail('La sucursal no pertenece al operador o no existe.');
            }
        };
    }
}
