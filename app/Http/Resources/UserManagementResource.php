<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource liviano para la gestion de usuarios (U-1a, index del operador activo).
 * Expone uuid (id de API, ADR-0007), name, email, status y el `role` del usuario EN
 * el operador activo (un rol por operador, ADR-0028; null si no tiene). El team context
 * lo fija resolve.operator, así que `roles` (eager-loaded) ya viene scopeado al operador.
 * NO incluye operators inline (eso es de UserResource, /me).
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
            'role' => $this->roles->pluck('name')->first(),
        ];
    }
}
