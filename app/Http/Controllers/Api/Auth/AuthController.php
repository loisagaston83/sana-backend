<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ActivateAccountRequest;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\ResendActivationRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Services\Auth\ActivationService;
use App\Services\Auth\AuthService;
use App\Services\Auth\PasswordService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * AuthController (E3b) — bounded context Auth (auth.md). Skinny: valida vía
 * FormRequest, delega en los services de T04-A y devuelve el envelope de éxito.
 * Los fallos de dominio los lanzan los services y los traduce el Handler (E2);
 * el controller NO usa try/catch.
 *
 * Solo endpoints PÚBLICOS sin sesión. login (E3d) y logout (E4) viven aparte.
 */
class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly PasswordService $password,
        private readonly ActivationService $activation,
    ) {}

    public function login(LoginRequest $request): JsonResponse
    {
        $v = $request->validated();
        $user = $this->auth->attempt($v['email'], $v['password'], $request);

        return response()->json([
            'data' => [
                'uuid' => $user->uuid,
                'name' => $user->name,
                'email' => $user->email,
                'status' => $user->status,
                'operators_count' => $user->operators()->count(),
            ],
        ], 200);
    }

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $this->password->sendResetLink($request->validated()['email']);

        return response()->json([
            'message' => 'Si el email existe en el sistema, recibirás un link de recuperación en breve.',
        ], 200);
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $this->password->reset($request->validated());

        return response()->json([
            'message' => 'Contraseña restablecida correctamente. Iniciá sesión con tu nueva contraseña.',
        ], 200);
    }

    public function activate(ActivateAccountRequest $request): JsonResponse
    {
        // Secuenciación, no try/catch: si validate() lanza, consume() no corre y
        // el Handler traduce InvalidActivationTokenException → 422.
        $token = $this->activation->validate($request->validated()['token']);
        $this->activation->consume($token, $request->validated()['password']);

        return response()->json([
            'message' => 'Cuenta activada correctamente. Ya podés iniciar sesión.',
        ], 200);
    }

    public function resendActivation(ResendActivationRequest $request): JsonResponse
    {
        // Silencio anti-enumeración: el service decide si genera; el endpoint
        // devuelve SIEMPRE el mismo 200, exista o no la cuenta / sea cual sea el estado.
        $this->activation->resend($request->validated()['email']);

        return response()->json([
            'message' => 'Si tu cuenta existe y aún no fue activada, recibirás un nuevo link de activación.',
        ], 200);
    }

    public function logout(Request $request): JsonResponse
    {
        $this->auth->logout($request);

        return response()->json([
            'message' => 'Sesión cerrada correctamente.',
        ], 200);
    }
}
