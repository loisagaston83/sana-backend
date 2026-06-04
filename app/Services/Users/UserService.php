<?php

namespace App\Services\Users;

use App\Models\Operator;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Capa de dominio del vertical Users. Encapsula las queries; el controller queda
 * delgado (pide y devuelve el Resource).
 */
class UserService
{
    /**
     * Miembros con membresia ACTIVA del operador dado. El scoping (operator_id del
     * operador activo + status='active') lo provee la relacion Operator::users()
     * (Operator.php: belongsToMany operator_user ->wherePivot('status','active')).
     * No se reimplementa el where a mano.
     *
     * @return Collection<int, User>
     */
    public function listActiveMembers(Operator $operator): Collection
    {
        return $operator->users()->get();
    }
}
