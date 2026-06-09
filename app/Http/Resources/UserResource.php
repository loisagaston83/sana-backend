<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            // uuid: identificador externo del usuario, el MISMO que devuelve POST /login.
            // Aditivo (no rompe consumidores existentes); cierra D4 — el front deja de
            // preservar a mano el uuid del login durante hydrate (refresh incluido).
            'uuid' => $this->uuid,
            'name' => $this->name,
            'email' => $this->email,
            'operators' => OperatorResource::collection($this->operators),
        ];
    }
}
