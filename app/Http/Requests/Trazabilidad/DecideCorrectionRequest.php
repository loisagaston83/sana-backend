<?php

namespace App\Http\Requests\Trazabilidad;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Decisión sobre una corrección (POST /api/v1/pickup-corrections/{uuid}/approve, F4).
 * authZ via can:pickup_correction.approve. La segregación (aprobador ≠ solicitante) y
 * el estado pending los valida el service.
 */
class DecideCorrectionRequest extends FormRequest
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
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
        ];
    }
}
