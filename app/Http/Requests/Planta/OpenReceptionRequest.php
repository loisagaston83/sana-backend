<?php

namespace App\Http\Requests\Planta;

use App\Models\Pickup;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Abrir una recepción (POST /api/v1/receptions, SANA-5). authZ via can:reception.create.
 * El Pickup viaja como uuid y se valida dentro del operador (global scope). El Pickup debe
 * estar completado — esa regla de negocio la valida el ReceptionService, no el FormRequest.
 * La planta NO se pide: se deriva de la ruta del Pickup (su planta destino), así el Operador
 * no necesita permiso plant.view para listar plantas.
 */
class OpenReceptionRequest extends FormRequest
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
            'pickup_uuid' => ['required', 'string', $this->belongsToOperatorRule(Pickup::class, 'recolección')],
            'pickup_tag_code' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    protected function belongsToOperatorRule(string $modelClass, string $label): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($modelClass, $label): void {
            if (! $modelClass::where('uuid', $value)->exists()) {
                $fail("La {$label} no pertenece al operador o no existe.");
            }
        };
    }
}
