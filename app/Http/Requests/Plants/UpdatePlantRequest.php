<?php

namespace App\Http\Requests\Plants;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Edicion de Planta (PUT|PATCH /api/v1/plants/{uuid}). authZ via can:plant.update en
 * la ruta -> authorize() = true. Update PARCIAL ('sometimes').
 *
 * `operator_id` no editable (tenant fijo). `active` SI editable (pausa/reactivacion
 * operativa). lat/long mantienen el rango WGS84.
 */
class UpdatePlantRequest extends FormRequest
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
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'address_street' => ['sometimes', 'required', 'string', 'max:255'],
            'address_number' => ['sometimes', 'required', 'string', 'max:50'],
            'address_city' => ['sometimes', 'required', 'string', 'max:255'],
            'address_province' => ['sometimes', 'required', 'string', 'max:255'],
            'latitude' => ['sometimes', 'required', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'required', 'numeric', 'between:-180,180'],
            'active' => ['sometimes', 'required', 'boolean'],
        ];
    }
}
