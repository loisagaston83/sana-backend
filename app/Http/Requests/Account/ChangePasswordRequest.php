<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;

class ChangePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Solo FORMA/PRESENCIA (account.md PATCH /me/password). NO valida que el
     * `current_password` sea correcto ni que la nueva password sea distinta de la
     * actual (REGLA-012): ambas son dominio en PasswordService::change
     * (wrong_current_password / same_password), no del Request. Por eso
     * `current_password` lleva `string`, NO la regla built-in `current_password`.
     *
     * `password_confirmation` lleva `required` explícito (además del `confirmed`
     * de password) para que la ausencia caiga en su propia clave del envelope.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'password_confirmation' => ['required'],
        ];
    }
}
