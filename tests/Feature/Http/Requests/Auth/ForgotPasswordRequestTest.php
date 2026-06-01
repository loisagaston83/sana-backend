<?php

namespace Tests\Feature\Http\Requests\Auth;

use App\Http\Requests\Auth\ForgotPasswordRequest;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * ForgotPasswordRequest (T04-D) — validación de FORMA/PRESENCIA del envío de
 * reset link (auth.md POST /forgot-password). NO valida existencia del email ni
 * rate-limit (eso es PasswordService A3, silencioso REGLA-011).
 *
 * Acá el email SÍ valida formato (auth.md:105: "faltante o formato inválido"),
 * a diferencia de login.
 */
class ForgotPasswordRequestTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $payload
     */
    private function validate(array $payload): \Illuminate\Validation\Validator
    {
        return Validator::make($payload, (new ForgotPasswordRequest)->rules());
    }

    #[Test]
    public function payload_valido_pasa(): void
    {
        $v = $this->validate(['email' => 'user@example.com']);

        $this->assertTrue($v->passes());
    }

    #[Test]
    public function email_faltante_falla_en_email(): void
    {
        $v = $this->validate([]);

        $this->assertTrue($v->fails());
        $this->assertArrayHasKey('email', $v->errors()->toArray());
    }

    #[Test]
    public function email_mal_formado_falla_en_email(): void
    {
        // auth.md:105 — formato inválido es 422 acá (a diferencia de login).
        $v = $this->validate(['email' => 'not-an-email']);

        $this->assertTrue($v->fails());
        $this->assertArrayHasKey('email', $v->errors()->toArray());
    }

    #[Test]
    public function authorize_es_publico(): void
    {
        $this->assertTrue((new ForgotPasswordRequest)->authorize());
    }
}
