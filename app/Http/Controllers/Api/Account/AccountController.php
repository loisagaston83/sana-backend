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
}
