<?php

namespace App\Http\Requests\Generators;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Edición de Sucursal (PATCH /api/v1/sucursales/{uuid}). authZ via can:generator.update.
 * Campos parciales (mismos que el alta). `generator_id`/`operator_id` no editables.
 */
class UpdateSucursalRequest extends FormRequest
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
            'alias' => ['sometimes', 'required', 'string', 'max:255'],
            'address_street' => ['sometimes', 'required', 'string', 'max:255'],
            'address_number' => ['sometimes', 'required', 'string', 'max:50'],
            'address_apartment' => ['sometimes', 'nullable', 'string', 'max:50'],
            'address_city' => ['sometimes', 'required', 'string', 'max:255'],
            'address_province' => ['sometimes', 'required', 'string', 'max:255'],
            'address_postal_code' => ['sometimes', 'required', 'string', 'max:20'],
            'latitude' => ['sometimes', 'required', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'required', 'numeric', 'between:-180,180'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:50'],
            'contact_email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'business_hours' => ['sometimes', 'nullable', 'array'],
            'pickup_window' => ['sometimes', 'nullable', 'string', 'max:50'],
            'special_instructions' => ['sometimes', 'nullable', 'string'],
            'jurisdiction' => ['sometimes', 'required', 'in:nacional,baires_provincia,caba,larioja,otro'],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
