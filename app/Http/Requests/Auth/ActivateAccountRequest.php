<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class ActivateAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Solo FORMA/PRESENCIA. La validez del token (existencia/expiración/uso único)
     * la resuelve ActivationService, no el Request. /activate NO recibe `email`.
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
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'password_confirmation' => ['required'],
        ];
    }
}
