<?php

namespace App\Http\Requests\Trazabilidad;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Subida de una foto del retiro (POST /api/v1/pickups/{uuid}/attachments). authZ via
 * can:pickup.complete. Multipart: `uuid` (del attachment, generado en cliente →
 * idempotencia), `type` y el `file`. El pickup viaja en la URL.
 */
class StoreAttachmentRequest extends FormRequest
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
            'uuid' => ['required', 'uuid'],
            'type' => ['required', Rule::in(['bags_photo', 'scale_photo'])],
            'file' => ['required', 'file', 'image', 'max:10240'],
        ];
    }
}
