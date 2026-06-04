<?php

namespace App\Http\Controllers\Api\Users;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserManagementResource;
use App\Models\Operator;
use App\Services\Users\UserService;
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
}
