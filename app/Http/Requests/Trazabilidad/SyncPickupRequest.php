<?php

namespace App\Http\Requests\Trazabilidad;

use App\Models\GeneratorResponsible;
use App\Models\GeneratorSucursal;
use App\Models\ResidueType;
use App\Models\Route;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Sync de un pickup completado (POST /api/v1/pickups). authZ via can:pickup.complete
 * en la ruta. El `uuid` (del pickup y de cada item) lo GENERA EL CLIENTE (ADR-0007) y
 * es la clave de idempotencia. Las FKs viajan como uuid y se validan dentro del
 * operador activo (global scope). residue_type es catálogo global (sin scope).
 */
class SyncPickupRequest extends FormRequest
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
            'uuid' => ['required', 'uuid'],
            'route_uuid' => ['required', 'string', $this->belongsToOperatorRule(Route::class, 'ruta')],
            'sucursal_uuid' => ['required', 'string', $this->belongsToOperatorRule(GeneratorSucursal::class, 'sucursal')],
            'responsible_uuid' => ['required', 'string', $this->belongsToOperatorRule(GeneratorResponsible::class, 'responsable')],
            'arrived_at' => ['required', 'date'],
            'arrived_lat' => ['nullable', 'numeric'],
            'arrived_lng' => ['nullable', 'numeric'],
            'completed_at' => ['required', 'date'],
            'completed_lat' => ['nullable', 'numeric'],
            'completed_lng' => ['nullable', 'numeric'],
            'signature_data' => ['required', 'string'],
            'tag_code' => ['required', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.uuid' => ['required', 'uuid'],
            'items.*.residue_type_uuid' => ['required', 'string', $this->residueTypeRule()],
            'items.*.bag_count' => ['required', 'integer', 'min:1'],
            'items.*.declared_weight_kg' => ['required', 'numeric', 'min:0'],
        ];
    }

    /**
     * Regla cross-tenant: el uuid debe resolver a una fila del modelo dentro del
     * operador activo (el global scope lo garantiza).
     *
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

    /** El tipo de residuo es catálogo global activo (sin scope de operador). */
    protected function residueTypeRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! ResidueType::where('uuid', $value)->where('active', true)->exists()) {
                $fail('El tipo de residuo no existe o no está activo.');
            }
        };
    }
}
