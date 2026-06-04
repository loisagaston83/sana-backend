<?php

namespace App\Http\Requests\Plants;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Alta de Planta (POST /api/v1/plants). authZ via can:plant.create en la ruta ->
 * authorize() = true. Solo FORMA/PRESENCIA.
 *
 * `operator_id` NO se acepta (lo setea BelongsToOperator). `uuid` auto-generado.
 * `active` es opcional: si no viene, la columna usa su default DB (true). lat/long
 * NOT NULL (REGLA-040), rango WGS84.
 *
 * `name` NO es unique (decision T01-M Q6): no se valida unicidad.
 */
class StorePlantRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'address_street' => ['required', 'string', 'max:255'],
            'address_number' => ['required', 'string', 'max:50'],
            'address_city' => ['required', 'string', 'max:255'],
            'address_province' => ['required', 'string', 'max:255'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'active' => ['nullable', 'boolean'],
        ];
    }
}
