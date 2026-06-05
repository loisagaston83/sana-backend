<?php

namespace App\Http\Requests\Planta;

use App\Models\Pickup;
use App\Models\Plant;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Abrir una recepción (POST /api/v1/receptions, SANA-5). authZ via can:reception.create.
 * Las FKs viajan como uuid y se validan dentro del operador (global scope). El Pickup debe
 * estar completado — esa regla de negocio la valida el ReceptionService, no el FormRequest.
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
            'plant_uuid' => ['required', 'string', $this->belongsToOperatorRule(Plant::class, 'planta')],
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
