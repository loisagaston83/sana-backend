<?php

namespace App\Http\Requests\Trazabilidad;

use App\Models\GeneratorSucursal;
use App\Models\Route;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cancelación de una parada (POST /api/v1/pickups/{uuid}/cancel, F2b). authZ via
 * can:pickup.complete. El uuid del pickup viaja en la URL (no en el body). Una parada
 * cancelada NO emite troquel. Las FKs viajan como uuid y se validan dentro del operador.
 */
class CancelPickupRequest extends FormRequest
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
            'route_uuid' => ['required', 'string', $this->belongsToOperatorRule(Route::class, 'ruta')],
            'sucursal_uuid' => ['required', 'string', $this->belongsToOperatorRule(GeneratorSucursal::class, 'sucursal')],
            'cancellation_reason' => ['required', Rule::in([
                'no_responsible_present', 'no_residues_today', 'sucursal_closed', 'refused_signature', 'other',
            ])],
            'cancellation_notes' => ['nullable', 'string'],
            'arrived_at' => ['nullable', 'date'],
            'arrived_lat' => ['nullable', 'numeric'],
            'arrived_lng' => ['nullable', 'numeric'],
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
