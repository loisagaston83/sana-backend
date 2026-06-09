<?php

namespace App\Http\Requests\Users;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Alta de usuario por el Administrativo (F2 / ADR-0028). Valida la FORMA: nombre, email
 * único global (ADR-0017: User es entidad global) y presencia del rol. La lista blanca de
 * roles NO se valida acá (vive en el service para devolver el code `role_not_assignable`).
 * La autorización la hace el middleware `can:user.create`.
 */
class CreateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', 'string'],
        ];
    }
}
