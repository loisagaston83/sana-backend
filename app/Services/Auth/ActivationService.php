<?php

namespace App\Services\Auth;

use App\Exceptions\InvalidActivationTokenException;
use App\Models\User;
use App\Models\UserActivationToken;
use App\Notifications\ActivationNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ActivationService (T04-A2) — emisión, validación y consumo de tokens de
 * activación de cuenta.
 *
 * Seguridad del token: el valor PLANO viaja solo en el mail; en DB se guarda su
 * hash SHA-256 (la columna `token` es unique y buscable por el hash). Los tokens
 * son single-use (used_at) y caducan a las TTL_HOURS (REGLA-008). "Invalidar el
 * anterior" = marcar used_at, no borrar (preserva el rastro 1:N de A0).
 */
class ActivationService
{
    /** Vigencia del token de activación, en horas (REGLA-008). */
    public const TTL_HOURS = 48;

    /**
     * Emite un token nuevo para el usuario, invalidando los previos no usados, y
     * encola la notificación con el token plano. Retorna el modelo persistido
     * (que contiene el HASH, nunca el plano).
     */
    public function generate(User $user): UserActivationToken
    {
        // Invalida los tokens previos aún activos: el alta de uno nuevo deja sin
        // efecto a los anteriores (renovación bajo demanda, data-model NC-7).
        $user->activationTokens()->whereNull('used_at')->update(['used_at' => now()]);

        $plain = Str::random(64);

        $token = $user->activationTokens()->create([
            'token' => hash('sha256', $plain),
            'expires_at' => now()->addHours(self::TTL_HOURS),
            'used_at' => null,
        ]);

        $user->notify(new ActivationNotification($plain));

        return $token;
    }

    /**
     * Devuelve el token si es utilizable (existe, no usado, no expirado). Si no,
     * lanza InvalidActivationTokenException con mensaje genérico (sin distinguir
     * el motivo, para no dar pistas).
     */
    public function validate(string $plainToken): UserActivationToken
    {
        $token = UserActivationToken::query()
            ->where('token', hash('sha256', $plainToken))
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->first();

        if ($token === null) {
            throw InvalidActivationTokenException::invalid();
        }

        return $token;
    }

    /**
     * Activa la cuenta de forma ATÓMICA (todo o nada): setea la contraseña (el
     * cast `hashed` de User la hashea), pasa el estado a `active`, registra
     * activated_at y marca el token como usado. Retorna el User.
     */
    public function consume(UserActivationToken $token, string $password): User
    {
        return DB::transaction(function () use ($token, $password) {
            $user = User::findOrFail($token->user_id);

            $user->password = $password; // cast 'hashed' → se hashea al asignar
            $user->status = 'active';
            $user->activated_at = now();
            $user->save();

            $token->used_at = now();
            $token->save();

            return $user;
        });
    }
}
