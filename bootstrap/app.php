<?php

use App\Exceptions\AccountLockedException;
use App\Exceptions\AccountNotActivatedException;
use App\Exceptions\IncorrectCurrentPasswordException;
use App\Exceptions\InvalidActivationTokenException;
use App\Exceptions\InvalidCredentialsException;
use App\Exceptions\InvalidPasswordResetException;
use App\Exceptions\NewPasswordSameAsCurrentException;
use App\Exceptions\RoleAssignmentException;
use App\Http\Middleware\ResolveOperator;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // SPA cookie-based: marca como stateful los requests del frontend (dominios
        // en config/sanctum.php) e inyecta el grupo web (sesión + CSRF + cookies).
        $middleware->statefulApi();

        $middleware->alias([
            'resolve.operator' => ResolveOperator::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Excepciones de dominio PLANAS de auth → envelope { code, message }
        // (contracts/README.md); el status sale de la tabla del contrato. El
        // message es el de la propia excepción (no se inventa copy acá).
        // AccountLockedException (rama con errors.locked_until) se mapea en E2b;
        // CrossTenantAssignmentException (T03) no se toca acá.
        $exceptions->render(fn (InvalidCredentialsException $e) => response()->json(
            ['code' => 'invalid_credentials', 'message' => $e->getMessage()], 401
        ));

        $exceptions->render(fn (AccountNotActivatedException $e) => response()->json(
            ['code' => 'account_not_activated', 'message' => $e->getMessage()], 401
        ));

        $exceptions->render(fn (InvalidActivationTokenException $e) => response()->json(
            ['code' => 'invalid_activation_token', 'message' => $e->getMessage()], 422
        ));

        $exceptions->render(fn (InvalidPasswordResetException $e) => response()->json(
            ['code' => 'invalid_reset_token', 'message' => $e->getMessage()], 422
        ));

        $exceptions->render(fn (IncorrectCurrentPasswordException $e) => response()->json(
            ['code' => 'wrong_current_password', 'message' => $e->getMessage()], 422
        ));

        $exceptions->render(fn (NewPasswordSameAsCurrentException $e) => response()->json(
            ['code' => 'same_password', 'message' => $e->getMessage()], 422
        ));

        // Única excepción de auth con shape extendido: adjunta errors.locked_until
        // (ISO8601 con offset) además de code/message. Consume el Carbon que la
        // excepción transporta (E1b); el formateo vive acá, no en la excepción.
        $exceptions->render(fn (AccountLockedException $e) => response()->json([
            'code' => 'account_locked',
            'message' => $e->getMessage(),
            'errors' => ['locked_until' => $e->lockedUntil()->format('c')],
        ], 401));

        // Asignación de roles (ADR-0028): el code/status los transporta la propia excepción.
        $exceptions->render(fn (RoleAssignmentException $e) => response()->json(
            ['code' => $e->errorCode, 'message' => $e->getMessage()], $e->status
        ));
    })->create();
