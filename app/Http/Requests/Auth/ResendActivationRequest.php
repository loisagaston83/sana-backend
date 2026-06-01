<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class ResendActivationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Solo FORMA/PRESENCIA. La existencia y el estado de la cuenta no se validan
     * acá: la respuesta es idéntica exista o no (anti-enumeración). El reenvío
     * real (invalidar token previo + emitir uno nuevo) lo hace ActivationService.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
        ];
    }
}
