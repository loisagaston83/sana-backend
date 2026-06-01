<?php

namespace Tests\Feature\Http\Requests\Auth;

use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * LoginRequest (T04-D) — validación de FORMA/PRESENCIA del login (auth.md POST
 * /login). NO valida credenciales/bloqueo/estado (eso es AuthService A4).
 *
 * Decisión FIRME: email = required|string SIN regla de formato (anti-enumeración,
 * REGLA-005). Un email mal formado NO debe dar 422 — debe seguir al flujo de
 * credenciales y terminar en 401 genérico.
 */
class LoginRequestTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $payload
     */
    private function validate(array $payload): \Illuminate\Validation\Validator
    {
        return Validator::make($payload, (new LoginRequest)->rules());
    }

    #[Test]
    public function payload_valido_pasa(): void
    {
        $v = $this->validate(['email' => 'user@example.com', 'password' => 'secret']);

        $this->assertTrue($v->passes());
    }

    #[Test]
    public function email_faltante_falla_en_email(): void
    {
        $v = $this->validate(['password' => 'secret']);

        $this->assertTrue($v->fails());
        $this->assertArrayHasKey('email', $v->errors()->toArray());
    }

    #[Test]
    public function password_faltante_falla_en_password(): void
    {
        $v = $this->validate(['email' => 'user@example.com']);

        $this->assertTrue($v->fails());
        $this->assertArrayHasKey('password', $v->errors()->toArray());
    }

    #[Test]
    public function email_mal_formado_pasa_sin_regla_de_formato(): void
    {
        // REGLA-005 / anti-enumeración: login NO valida formato de email.
        $v = $this->validate(['email' => 'not-an-email', 'password' => 'secret']);

        $this->assertTrue($v->passes());
    }

    #[Test]
    public function authorize_es_publico(): void
    {
        $this->assertTrue((new LoginRequest)->authorize());
    }
}
