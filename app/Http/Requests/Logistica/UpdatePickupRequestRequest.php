<?php

namespace App\Http\Requests\Logistica;

use App\Models\GeneratorSucursal;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Edición de PickupRequest (PUT/PATCH /api/v1/pickup-requests/{uuid}). authZ via
 * can:pickup_request.update. Campos opcionales (`sometimes`): sólo se actualiza lo
 * enviado. `operator_id`, `status` y `assigned_route_id` no se aceptan. El guard de
 * estado pending vive en el service (S37). La sucursal se valida cross-tenant vía el
 * global scope.
 */
class UpdatePickupRequestRequest extends FormRequest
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
            'sucursal_uuid' => ['sometimes', 'required', 'string', $this->sucursalRule()],
            'urgency' => ['sometimes', 'required', 'in:normal,urgent'],
            'preferred_window' => ['sometimes', 'nullable', 'string', 'max:50'],
            'notes' => ['sometimes', 'nullable', 'string'],
        ];
    }

    protected function sucursalRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if (! GeneratorSucursal::where('uuid', $value)->exists()) {
                $fail('La sucursal no pertenece al operador o no existe.');
            }
        };
    }
}
