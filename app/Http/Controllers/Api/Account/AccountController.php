<?php

namespace App\Http\Controllers\Api\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ChangePasswordRequest;
use App\Http\Resources\UserResource;
use App\Services\Auth\PasswordService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * AccountController (E4-4) — bounded context Account (account.md): operaciones del
 * usuario autenticado sobre su propia cuenta. Skinny: valida vía FormRequest,
 * delega en el service y devuelve el envelope. Los fallos de dominio los traduce
 * el Handler (E2). Sin contexto de operador (no lleva resolve.operator).
 */
class AccountController extends Controller
{
    public function __construct(
        private readonly PasswordService $password,
    ) {}

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $v = $request->validated();
        $this->password->change($request->user(), $v['current_password'], $v['password']);

        return response()->json([
            'message' => 'Contraseña actualizada correctamente.',
        ], 200);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    /**
     * Roles y permisos efectivos del usuario, scopeados al operador activo
     * (resolve.operator setea el team context). Lectura trivial, sin Service ni
     * Resource: salida PLANA sin wrapper data (D-ENVELOPE-1).
     */
    public function context(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'roles' => $user->effectiveRoleNames(),
            'permissions' => $user->effectivePermissionNames(),
        ]);
    }
}
