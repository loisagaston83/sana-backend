<?php

namespace App\Http\Controllers\Api\Users;

use App\Http\Controllers\Controller;
use App\Http\Requests\Users\AssignRoleRequest;
use App\Http\Resources\UserManagementResource;
use App\Models\Operator;
use App\Services\Users\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Gestion de usuarios del operador activo (U-1a). Controller delgado: resuelve el
 * operador activo y delega la query en UserService. La autorizacion por permiso
 * (user.view) la hace el middleware can: de la ruta, no este controller.
 */
class UsersController extends Controller
{
    public function __construct(
        private readonly UserService $users,
    ) {}

    /**
     * GET /api/v1/users — miembros activos del operador activo.
     *
     * resolve.operator bindea el operador del header como stdClass (DB::table);
     * se rehidrata el modelo Eloquent para usar la relacion ->users().
     */
    public function index(): AnonymousResourceCollection
    {
        $bound = app(Operator::class);
        $operator = Operator::findOrFail($bound->id);

        return UserManagementResource::collection(
            $this->users->listActiveMembers($operator)
        );
    }

    /**
     * PATCH /api/v1/users/{uuid}/role — asigna un rol operativo a un miembro del operador
     * activo (ADR-0028). authZ: can:role.assign (ruta). Reglas de segregación en el service.
     */
    public function assignRole(AssignRoleRequest $request, string $uuid): JsonResponse
    {
        $bound = app(Operator::class);
        $operator = Operator::findOrFail($bound->id);
        $role = $request->validated()['role'];

        $target = $this->users->assignOperationalRole($operator, $uuid, $role, $request->user());

        return response()->json(['data' => ['uuid' => $target->uuid, 'role' => $role]], 200);
    }
}
