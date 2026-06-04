<?php

namespace App\Http\Requests\Vehicles;

use App\Models\Operator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Edicion de Vehiculo (PUT|PATCH /api/v1/vehicles/{uuid}). authZ via
 * can:vehicle.update en la ruta -> authorize() = true. Update PARCIAL ('sometimes').
 *
 * `operator_id` no editable (tenant fijo). `status` SI editable aca (operacional,
 * sin permiso dedicado: active/in_maintenance/retired). plate sigue UNIQUE POR
 * OPERADOR, ignorando el propio registro (matcheado por uuid de la ruta).
 */
class UpdateVehicleRequest extends FormRequest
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
            'plate' => ['sometimes', 'required', 'string', 'max:20', Rule::unique('vehicles', 'plate')->where('operator_id', $operatorId)->ignore($this->route('uuid'), 'uuid')],
            'brand' => ['sometimes', 'required', 'string', 'max:255'],
            'model' => ['sometimes', 'required', 'string', 'max:255'],
            'year' => ['sometimes', 'required', 'integer', 'min:1900', 'max:'.((int) date('Y') + 1)],
            'vehicle_type' => ['sometimes', 'required', 'in:pickup,truck_small,truck_medium,truck_large'],
            'max_capacity_kg' => ['sometimes', 'required', 'numeric', 'min:0', 'max:999999.99'],
            'allowed_states' => ['nullable', 'array'],
            'allowed_states.*' => ['string', 'in:solid,liquid,both'],
            'caa_number' => ['nullable', 'string', 'max:255'],
            'caa_expires_at' => ['nullable', 'date'],
            'insurance_expires_at' => ['nullable', 'date'],
            'vtv_expires_at' => ['nullable', 'date'],
            'status' => ['sometimes', 'required', 'in:active,in_maintenance,retired'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
