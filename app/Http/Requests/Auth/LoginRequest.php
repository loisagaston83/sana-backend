<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Solo FORMA/PRESENCIA. `email` SIN regla de formato a propósito
     * (anti-enumeración, REGLA-005): credenciales/bloqueo/estado los resuelve
     * AuthService, no el Request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string'],
            'password' => ['required', 'string'],
        ];
    }
}
