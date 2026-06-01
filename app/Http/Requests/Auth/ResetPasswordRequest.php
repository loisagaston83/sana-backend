<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class ResetPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Solo FORMA/PRESENCIA. La validez del token y que la nueva password sea
     * distinta de la actual (REGLA-012) los resuelve PasswordService, no el Request.
     *
     * `password_confirmation` lleva `required` explícito (además del `confirmed`
     * de password) para que la ausencia caiga en su propia clave del envelope.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'password_confirmation' => ['required'],
        ];
    }
}
