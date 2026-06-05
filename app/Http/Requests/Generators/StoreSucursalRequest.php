<?php

namespace App\Http\Requests\Generators;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Alta de Sucursal (POST /api/v1/generators/{uuid}/sucursales). authZ via
 * can:generator.update en la ruta → authorize() = true. Solo FORMA/PRESENCIA.
 *
 * `operator_id` NO se acepta (lo hereda del generador). `generator_id` sale del
 * route param, resuelto y scopeado en el service. `active` opcional (default true).
 * lat/long NOT NULL (REGLA-040), rango WGS84. jurisdiction enum.
 */
class StoreSucursalRequest extends FormRequest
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
            'alias' => ['required', 'string', 'max:255'],
            'address_street' => ['required', 'string', 'max:255'],
            'address_number' => ['required', 'string', 'max:50'],
            'address_apartment' => ['nullable', 'string', 'max:50'],
            'address_city' => ['required', 'string', 'max:255'],
            'address_province' => ['required', 'string', 'max:255'],
            'address_postal_code' => ['required', 'string', 'max:20'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'phone' => ['nullable', 'string', 'max:50'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'business_hours' => ['nullable', 'array'],
            'pickup_window' => ['nullable', 'string', 'max:50'],
            'special_instructions' => ['nullable', 'string'],
            'jurisdiction' => ['required', 'in:nacional,baires_provincia,caba,larioja,otro'],
            'active' => ['nullable', 'boolean'],
        ];
    }
}
