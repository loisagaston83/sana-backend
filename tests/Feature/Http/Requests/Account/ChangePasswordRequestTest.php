<?php

namespace Tests\Feature\Http\Requests\Account;

use App\Http\Requests\Account\ChangePasswordRequest;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * ChangePasswordRequest (cierra T04-D 6/6) — validación de FORMA/PRESENCIA del
 * cambio de password autenticado (account.md PATCH /me/password). NO valida que
 * el current sea correcto (→ wrong_current_password) ni que el nuevo sea distinto
 * del actual (→ same_password, REGLA-012): ambas son dominio en PasswordService.
 *
 * password_confirmation = required EXPLÍCITO (no solo `confirmed`): así su ausencia
 * cae en su propia clave del envelope {message, errors:{campo:[]}}.
 */
class ChangePasswordRequestTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $payload
     */
    private function validate(array $payload): \Illuminate\Validation\Validator
    {
        return Validator::make($payload, (new ChangePasswordRequest)->rules());
    }

    /**
     * @return array<string, mixed>
     */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'current_password' => 'old-password123',
            'password' => 'new-password123',
            'password_confirmation' => 'new-password123',
        ], $overrides);
    }

    #[Test]
    public function payload_valido_pasa(): void
    {
        $v = $this->validate($this->validPayload());

        $this->assertTrue($v->passes());
    }

    #[Test]
    public function current_password_faltante_falla_en_current_password(): void
    {
        $payload = $this->validPayload();
        unset($payload['current_password']);

        $v = $this->validate($payload);

        $this->assertTrue($v->fails());
        $this->assertArrayHasKey('current_password', $v->errors()->toArray());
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
        // required explícito → error en `password_confirmation`.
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
        $this->assertTrue((new ChangePasswordRequest)->authorize());
    }
}
