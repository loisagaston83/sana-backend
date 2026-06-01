<?php

namespace Tests\Feature\Http\Requests\Auth;

use App\Http\Requests\Auth\ActivateAccountRequest;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * ActivateAccountRequest (T04-D) — validación de FORMA/PRESENCIA de la activación
 * de cuenta (auth.md POST /activate). NO valida la validez del token (token
 * inválido/expirado/usado → ActivationService A2).
 *
 * A diferencia de reset-password, /activate NO recibe `email` (auth.md:144-151):
 * el token solo ya identifica al usuario.
 *
 * `password_confirmation` lleva `required` explícito (matriz ratificada) para que
 * la ausencia caiga en su propia clave del envelope.
 */
class ActivateAccountRequestTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $payload
     */
    private function validate(array $payload): \Illuminate\Validation\Validator
    {
        return Validator::make($payload, (new ActivateAccountRequest)->rules());
    }

    /**
     * @return array<string, mixed>
     */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'token' => 'plain-token-abc',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ], $overrides);
    }

    #[Test]
    public function payload_valido_pasa(): void
    {
        // Sin `email`: /activate no lo recibe y el payload válido igual pasa.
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
        $payload = $this->validPayload();
        unset($payload['password_confirmation']);

        $v = $this->validate($payload);

        $this->assertTrue($v->fails());
        $this->assertArrayHasKey('password_confirmation', $v->errors()->toArray());
    }

    #[Test]
    public function password_confirmation_no_coincide_falla_en_password(): void
    {
        $v = $this->validate($this->validPayload([
            'password_confirmation' => 'otra-distinta',
        ]));

        $this->assertTrue($v->fails());
        $this->assertArrayHasKey('password', $v->errors()->toArray());
    }

    #[Test]
    public function authorize_es_publico(): void
    {
        $this->assertTrue((new ActivateAccountRequest)->authorize());
    }
}
