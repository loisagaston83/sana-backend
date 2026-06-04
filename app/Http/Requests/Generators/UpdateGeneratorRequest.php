<?php

namespace App\Http\Requests\Generators;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Edicion de Generador (PUT|PATCH /api/v1/generators/{uuid}). authZ via
 * can:generator.update en la ruta -> authorize() = true. Update PARCIAL: cada campo
 * lleva 'sometimes' (solo se valida si viene en el body).
 *
 * `operator_id` y `status` NO son editables aca (tenant fijo; status via
 * generator.activate). cuit sigue UNIQUE GLOBAL, ignorando el propio registro
 * (matcheado por uuid de la ruta).
 */
class UpdateGeneratorRequest extends FormRequest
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
            'business_name' => ['sometimes', 'required', 'string', 'max:255'],
            'cuit' => ['sometimes', 'required', 'string', 'max:20', Rule::unique('generators', 'cuit')->ignore($this->route('uuid'), 'uuid')],
            'category' => ['sometimes', 'required', 'in:hospital,clinic,lab,office,pharmacy,vet,other'],
            'size' => ['sometimes', 'required', 'in:large,medium,small'],
            'sector' => ['sometimes', 'required', 'in:public,private'],
            'opds_registration' => ['nullable', 'string', 'max:255'],
            'municipal_license' => ['nullable', 'string', 'max:255'],
            'sisa_code' => ['nullable', 'string', 'max:255'],
            'caa_number' => ['nullable', 'string', 'max:255'],
            'caa_issued_at' => ['nullable', 'date'],
            'caa_expires_at' => ['nullable', 'date', 'after_or_equal:caa_issued_at'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
