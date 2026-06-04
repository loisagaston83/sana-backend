<?php

namespace App\Http\Requests\Logistica;

use App\Models\Plant;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Edición de RouteTemplate (PUT|PATCH /api/v1/route-templates/{uuid}). Campos
 * parciales; las paradas se editan por PUT /route-templates/{uuid}/stops. Editar la
 * plantilla NO afecta rutas ya materializadas (FR-014, lo respeta el service).
 */
class UpdateRouteTemplateRequest extends FormRequest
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
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'plant_uuid' => ['sometimes', 'required', 'string', $this->plantRule()],
            'recurrence' => ['sometimes', 'required', 'array'],
            'recurrence.freq' => ['required_with:recurrence', 'in:weekly'],
            'recurrence.days_of_week' => ['required_with:recurrence', 'array', 'min:1'],
            'recurrence.days_of_week.*' => ['integer', 'between:1,7', 'distinct'],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    protected function plantRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if (! Plant::where('uuid', $value)->exists()) {
                $fail('La planta no pertenece al operador o no existe.');
            }
        };
    }
}
