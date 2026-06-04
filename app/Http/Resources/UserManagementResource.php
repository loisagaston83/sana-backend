<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource liviano para la gestion de usuarios (U-1a, index del operador activo).
 * Expone solo lo que la grilla necesita: uuid (id de API, ADR-0007), name, email y
 * status del usuario. NO incluye operators inline (eso es de UserResource, /me).
 */
class UserManagementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'email' => $this->email,
            'status' => $this->status,
        ];
    }
}
