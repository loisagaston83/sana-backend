<?php

namespace App\Http\Requests\Logistica;

use App\Models\GeneratorSucursal;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Alta de PickupRequest (POST /api/v1/pickup-requests). authZ via
 * can:pickup_request.create. `operator_id` y `status` no se aceptan. La sucursal se
 * valida cross-tenant vía el global scope.
 */
class StorePickupRequestRequest extends FormRequest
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
            'sucursal_uuid' => ['required', 'string', $this->sucursalRule()],
            'urgency' => ['nullable', 'in:normal,urgent'],
            'preferred_window' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string'],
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
