<?php

namespace Tests\Concerns;

use App\Models\Operator;
use App\Models\User;
use Illuminate\Support\Facades\DB;

trait InteractsWithOperators
{
    /**
     * Crea un Operator con business_name y CUIT únicos (cuit es NOT NULL unique).
     * uuid/status se autogeneran (HasUuid + default 'active').
     */
    protected function createOperator(string $businessName = 'Operador Test'): Operator
    {
        static $seq = 0;
        $seq++;

        return Operator::create([
            'business_name' => $businessName,
            // CUIT sintético único por operador; no se valida dígito verificador en el modelo.
            'cuit' => sprintf('30-71%06d-4', $seq),
        ]);
    }

    /**
     * Inserta membresía en operator_user (DB cruda, igual que el patrón existente).
     */
    protected function addMembership(User $user, Operator $operator, string $status = 'active'): void
    {
        DB::table('operator_user')->insert([
            'operator_id' => $operator->id,
            'user_id' => $user->id,
            'joined_at' => now(),
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
