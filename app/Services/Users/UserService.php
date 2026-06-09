<?php

namespace App\Services\Users;

use App\Auth\Roles;
use App\Exceptions\RoleAssignmentException;
use App\Models\Operator;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Spatie\Permission\PermissionRegistrar;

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
        // Eager-load de roles para exponer el rol por operador en el Resource sin N+1.
        // El team context (resolve.operator) scopea la relación al operador activo.
        return $operator->users()->with('roles')->get();
    }

    /**
     * Asigna un rol OPERATIVO a un miembro del operador (ADR-0028). Reglas:
     *  1. el rol debe estar en la lista blanca (Roles::ASSIGNABLE_BY_ADMIN);
     *  2. el usuario objetivo debe ser miembro activo del operador;
     *  3. nadie cambia su propio rol;
     *  4. un rol por operador → syncRoles reemplaza el anterior en el team del operador.
     *
     * Se asume que el permiso `role.assign` ya fue verificado por el middleware can:.
     */
    public function assignOperationalRole(Operator $operator, string $targetUuid, string $role, User $actor): User
    {
        if (! in_array($role, Roles::ASSIGNABLE_BY_ADMIN, true)) {
            throw RoleAssignmentException::notAssignable($role);
        }

        $target = $operator->users()->where('uuid', $targetUuid)->first();
        if ($target === null) {
            throw RoleAssignmentException::targetNotInOperator();
        }

        if ($target->id === $actor->id) {
            throw RoleAssignmentException::selfModification();
        }

        // Reemplazo dentro del team del operador (un rol por operador).
        app(PermissionRegistrar::class)->setPermissionsTeamId($operator->id);
        $target->syncRoles([$role]);

        return $target;
    }
}
