<?php

namespace App\Http\Requests\Generators;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Alta de Generador (POST /api/v1/generators). authZ via can:generator.create en la
 * ruta -> authorize() = true. Solo FORMA/PRESENCIA.
 *
 * `operator_id` NO se valida ni se acepta: lo setea BelongsToOperator desde el
 * operador activo (ADR-0003). `status` NO se acepta: nace 'prospect' (default DB);
 * la transicion a 'active' es flujo aparte (generator.activate), no del alta. `uuid`
 * es auto-generado (HasUuid).
 *
 * cuit es UNIQUE GLOBAL (idx_generators_cuit) -> regla unique a nivel sistema.
 */
class StoreGeneratorRequest extends FormRequest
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
            'business_name' => ['required', 'string', 'max:255'],
            'cuit' => ['required', 'string', 'max:20', 'unique:generators,cuit'],
            'category' => ['required', 'in:hospital,clinic,lab,office,pharmacy,vet,other'],
            'size' => ['required', 'in:large,medium,small'],
            'sector' => ['required', 'in:public,private'],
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
