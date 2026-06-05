<?php

namespace App\Http\Requests\Trazabilidad;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Registro de una corrección post-firma (POST /api/v1/pickups/{uuid}/corrections, F4).
 * authZ via can:pickup_correction.create. El pickup viaja en la URL; el original es
 * inmutable, la corrección queda en estado pending hasta que la apruebe OTRO Admin.
 */
class CreateCorrectionRequest extends FormRequest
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
            'field_corrected' => ['required', Rule::in(['bag_count', 'declared_weight_kg'])],
            'old_value' => ['required', 'string'],
            'new_value' => ['required', 'string'],
            'reason' => ['required', 'string'],
        ];
    }
}
