<?php

namespace App\Http\Requests\Drivers;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Edicion de Chofer (PUT|PATCH /api/v1/drivers/{uuid}). authZ via can:driver.update
 * en la ruta -> authorize() = true. Update PARCIAL ('sometimes').
 *
 * `user_uuid` NO es editable: la persona del legajo no se cambia (se da de baja el
 * chofer y se crea otro). `operator_id` tampoco (tenant fijo). `status` SI editable
 * (operacional: active/on_leave/inactive).
 */
class UpdateDriverRequest extends FormRequest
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
            'first_name' => ['sometimes', 'required', 'string', 'max:255'],
            'last_name' => ['sometimes', 'required', 'string', 'max:255'],
            'dni' => ['sometimes', 'required', 'string', 'max:20'],
            'phone' => ['nullable', 'string', 'max:50'],
            'license_number' => ['sometimes', 'required', 'string', 'max:255'],
            'license_class' => ['sometimes', 'required', 'string', 'max:50'],
            'license_expires_at' => ['sometimes', 'required', 'date'],
            'hazardous_training_cert' => ['nullable', 'string', 'max:255'],
            'hazardous_training_expires_at' => ['nullable', 'date'],
            'preferred_zone' => ['nullable', 'string', 'max:255'],
            'weekly_days_off' => ['sometimes', 'required', 'array'],
            'weekly_days_off.*' => ['string', 'in:monday,tuesday,wednesday,thursday,friday,saturday,sunday'],
            'status' => ['sometimes', 'required', 'in:active,on_leave,inactive'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
