<?php

namespace App\Http\Requests\Logistica;

use App\Models\Route;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Asignación de una PickupRequest a una Route (POST /pickup-requests/{uuid}/assign).
 * authZ via can:pickup_request.assign. La ruta se valida cross-tenant.
 */
class AssignPickupRequestRequest extends FormRequest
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
            'route_uuid' => ['required', 'string', $this->routeRule()],
        ];
    }

    protected function routeRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if (! Route::where('uuid', $value)->exists()) {
                $fail('La ruta no pertenece al operador o no existe.');
            }
        };
    }
}
