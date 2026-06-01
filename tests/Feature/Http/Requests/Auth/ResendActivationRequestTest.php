<?php

namespace Tests\Feature\Http\Requests\Auth;

use App\Http\Requests\Auth\ResendActivationRequest;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * ResendActivationRequest (T04-D) — validación de FORMA/PRESENCIA del reenvío de
 * activación (auth.md POST /activate/resend). NO valida existencia ni estado de
 * la cuenta: la respuesta es idéntica exista o no (anti-enumeración, auth.md:186).
 *
 * El email SÍ valida formato (auth.md:193: "faltante o formato inválido").
 */
class ResendActivationRequestTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $payload
     */
    private function validate(array $payload): \Illuminate\Validation\Validator
    {
        return Validator::make($payload, (new ResendActivationRequest)->rules());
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
        // auth.md:193 — formato inválido es 422 acá.
        $v = $this->validate(['email' => 'not-an-email']);

        $this->assertTrue($v->fails());
        $this->assertArrayHasKey('email', $v->errors()->toArray());
    }

    #[Test]
    public function authorize_es_publico(): void
    {
        $this->assertTrue((new ResendActivationRequest)->authorize());
    }
}
