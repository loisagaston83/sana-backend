<?php

namespace App\Http\Requests\Vehicles;

use App\Models\Operator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Alta de Vehiculo (POST /api/v1/vehicles). authZ via can:vehicle.create en la ruta
 * -> authorize() = true. Solo FORMA/PRESENCIA.
 *
 * `operator_id` NO se acepta (lo setea BelongsToOperator). `status` NO se acepta:
 * nace 'active' (default DB); su cambio es operacional, via update. `uuid`
 * auto-generado (HasUuid).
 *
 * plate es UNIQUE POR OPERADOR (idx_vehicles_operator_plate, scoped): la regla
 * unique se acota al operador activo, no global.
 */
class StoreVehicleRequest extends FormRequest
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
        $operatorId = app(Operator::class)->id;

        return [
            'plate' => ['required', 'string', 'max:20', Rule::unique('vehicles', 'plate')->where('operator_id', $operatorId)],
            'brand' => ['required', 'string', 'max:255'],
            'model' => ['required', 'string', 'max:255'],
            'year' => ['required', 'integer', 'min:1900', 'max:'.((int) date('Y') + 1)],
            'vehicle_type' => ['required', 'in:pickup,truck_small,truck_medium,truck_large'],
            'max_capacity_kg' => ['required', 'numeric', 'min:0', 'max:999999.99'],
            'allowed_states' => ['nullable', 'array'],
            'allowed_states.*' => ['string', 'in:solid,liquid,both'],
            'caa_number' => ['nullable', 'string', 'max:255'],
            'caa_expires_at' => ['nullable', 'date'],
            'insurance_expires_at' => ['nullable', 'date'],
            'vtv_expires_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
