<?php

namespace App\Http\Requests\Logistica;

use App\Models\GeneratorSucursal;
use App\Models\Plant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Alta de RouteTemplate (POST /api/v1/route-templates). authZ via
 * can:route_template.create. `recurrence` semanal (S35): freq=weekly + días ISO 1-7.
 * Las FKs viajan como uuid y se validan cross-tenant vía el global scope.
 */
class StoreRouteTemplateRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'plant_uuid' => ['required', 'string', $this->belongsToOperatorRule(Plant::class, 'planta')],
            'recurrence' => ['required', 'array'],
            'recurrence.freq' => ['required', 'in:weekly'],
            'recurrence.days_of_week' => ['required', 'array', 'min:1'],
            'recurrence.days_of_week.*' => ['integer', 'between:1,7', 'distinct'],
            'active' => ['nullable', 'boolean'],
            'stops' => ['nullable', 'array'],
            'stops.*.sucursal_uuid' => ['required', 'string', $this->belongsToOperatorRule(GeneratorSucursal::class, 'sucursal')],
            'stops.*.sequence_order' => ['required', 'integer', 'min:1', 'distinct'],
            'stops.*.estimated_duration_min' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    protected function belongsToOperatorRule(string $modelClass, string $label): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($modelClass, $label): void {
            if (! $modelClass::where('uuid', $value)->exists()) {
                $fail("La {$label} no pertenece al operador o no existe.");
            }
        };
    }
}
