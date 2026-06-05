<?php

namespace App\Http\Requests\Planta;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Reconciliar una recepción (PATCH /api/v1/receptions/{uuid}/reconcile, SANA-5). authZ via
 * can:reception.reconcile. La exigencia de nota cuando la discrepancia supera el umbral de
 * confirmación (>15%) la valida el ReceptionService (depende del pct calculado en servidor).
 */
class ReconcileReceptionRequest extends FormRequest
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
            'received_weight_kg' => ['required', 'numeric', 'gt:0'],
            'discrepancy_notes' => ['nullable', 'string'],
        ];
    }
}
