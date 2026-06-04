<?php

namespace App\Http\Requests\Drivers;

use App\Models\Driver;
use App\Models\Operator;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Alta de Chofer (POST /api/v1/drivers). authZ via can:driver.create en la ruta ->
 * authorize() = true. Solo FORMA/PRESENCIA + reglas duras del vinculo persona.
 *
 * `operator_id` NO se acepta (lo setea BelongsToOperator). `status` NO se acepta:
 * nace 'active' (default DB), su cambio es via update. `uuid` auto-generado.
 *
 * `user_uuid` referencia a la persona (User global). El Service lo mapea a user_id.
 * Reglas del vinculo (modelo B / ADR-0014): el user debe existir, ser MIEMBRO ACTIVO
 * del operador activo y NO ser ya chofer de ese operador (unique operator_id+user_id,
 * incluyendo soft-deleted para no chocar con el indice DB).
 */
class StoreDriverRequest extends FormRequest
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
            'user_uuid' => ['required', 'string', 'exists:users,uuid', $this->vinculoPersonaRule()],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'dni' => ['required', 'string', 'max:20'],
            'phone' => ['nullable', 'string', 'max:50'],
            'license_number' => ['required', 'string', 'max:255'],
            'license_class' => ['required', 'string', 'max:50'],
            'license_expires_at' => ['required', 'date'],
            'hazardous_training_cert' => ['nullable', 'string', 'max:255'],
            'hazardous_training_expires_at' => ['nullable', 'date'],
            'preferred_zone' => ['nullable', 'string', 'max:255'],
            'weekly_days_off' => ['required', 'array'],
            'weekly_days_off.*' => ['string', 'in:monday,tuesday,wednesday,thursday,friday,saturday,sunday'],
            'notes' => ['nullable', 'string'],
        ];
    }

    /**
     * Regla del vinculo persona<->operador: miembro activo + no-ya-chofer del operador.
     */
    private function vinculoPersonaRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            $operatorId = app(Operator::class)->id;
            $user = User::where('uuid', $value)->first();

            if ($user === null) {
                return; // 'exists' ya falla por su cuenta
            }

            $esMiembroActivo = $user->operators()
                ->where('operators.id', $operatorId)
                ->exists();
            if (! $esMiembroActivo) {
                $fail('El usuario no es miembro activo del operador.');

                return;
            }

            // Incluye soft-deleted: el unique (operator_id, user_id) de la migracion
            // tambien los cuenta, asi evitamos un QueryException por FK/unique.
            $yaEsChofer = Driver::withTrashed()
                ->where('operator_id', $operatorId)
                ->where('user_id', $user->id)
                ->exists();
            if ($yaEsChofer) {
                $fail('El usuario ya es chofer de este operador.');
            }
        };
    }
}
