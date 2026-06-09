<?php

namespace App\Http\Requests\Users;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida la FORMA del payload de asignación de rol (ADR-0028). La lista blanca de roles
 * asignables NO se valida acá: vive en el service (UserService) para devolver el code
 * `role_not_assignable`. La autorización la hace el middleware `can:role.assign`.
 */
class AssignRoleRequest extends FormRequest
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
            'role' => ['required', 'string'],
        ];
    }
}
