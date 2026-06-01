<?php

namespace Tests\Feature\Http\Requests\Auth;

use App\Http\Requests\Auth\ResetPasswordRequest;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * ResetPasswordRequest (T04-D) — validación de FORMA/PRESENCIA del reset
 * (auth.md POST /reset-password). NO valida validez del token ni que la nueva
 * password sea distinta (token inválido / same_password → PasswordService A3).
 *
 * Notas de la matriz ratificada:
 *  - email = required|string|email: el FORMATO supera el contrato a propósito
 *    (auth.md:131-134 no lo menciona; tratado como omisión → deuda documental).
 *  - password_confirmation = required EXPLÍCITO (no solo `confirmed`): así el
 *    error cae en su propia clave para el envelope {message, errors:{campo:[]}}.
 */
class ResetPasswordRequestTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $payload
     */
    private function validate(array $payload): \Illuminate\Validation\Validator
    {
        return Validator::make($payload, (new ResetPasswordRequest)->rules());
    }

    /**
     * @return array<string, mixed>
     */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'token' => 'plain-token-abc',
            'email' => 'user@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ], $overrides);
    }

    #[Test]
    public function payload_valido_pasa(): void
    {
        $v = $this->validate($this->validPayload());

        $this->assertTrue($v->passes());
    }

    #[Test]
    public function token_faltante_falla_en_token(): void
    {
        $payload = $this->validPayload();
        unset($payload['token']);

        $v = $this->validate($payload);

        $this->assertTrue($v->fails());
        $this->assertArrayHasKey('token', $v->errors()->toArray());
    }

    #[Test]
    public function email_faltante_falla_en_email(): void
    {
        $payload = $this->validPayload();
        unset($payload['email']);

        $v = $this->validate($payload);

        $this->assertTrue($v->fails());
        $this->assertArrayHasKey('email', $v->errors()->toArray());
    }

    #[Test]
    public function email_mal_formado_falla_en_email(): void
    {
        // Matriz ratificada: formato ON (supera contrato, deuda documental).
        $v = $this->validate($this->validPayload(['email' => 'not-an-email']));

        $this->assertTrue($v->fails());
        $this->assertArrayHasKey('email', $v->errors()->toArray());
    }

    #[Test]
    public function password_faltante_falla_en_password(): void
    {
        $payload = $this->validPayload();
        unset($payload['password']);

        $v = $this->validate($payload);

        $this->assertTrue($v->fails());
        $this->assertArrayHasKey('password', $v->errors()->toArray());
    }

    #[Test]
    public function password_corta_falla_en_password(): void
    {
        // REGLA-003: mínimo 8 caracteres.
        $v = $this->validate($this->validPayload([
            'password' => 'short7!',
            'password_confirmation' => 'short7!',
        ]));

        $this->assertTrue($v->fails());
        $this->assertArrayHasKey('password', $v->errors()->toArray());
    }

    #[Test]
    public function password_confirmation_faltante_falla_en_su_propia_clave(): void
    {
        // Ratificado: required explícito → error en `password_confirmation`.
        $payload = $this->validPayload();
        unset($payload['password_confirmation']);

        $v = $this->validate($payload);

        $this->assertTrue($v->fails());
        $this->assertArrayHasKey('password_confirmation', $v->errors()->toArray());
    }

    #[Test]
    public function password_confirmation_no_coincide_falla_en_password(): void
    {
        // `confirmed` reporta el desajuste en la clave `password`.
        $v = $this->validate($this->validPayload([
            'password_confirmation' => 'otra-distinta',
        ]));

        $this->assertTrue($v->fails());
        $this->assertArrayHasKey('password', $v->errors()->toArray());
    }

    #[Test]
    public function authorize_es_publico(): void
    {
        $this->assertTrue((new ResetPasswordRequest)->authorize());
    }
}
