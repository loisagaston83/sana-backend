<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OperatorResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            // uuid: identificador externo del operador en contratos (data-model §residue_types/507,
            // ADR-0007). Es el valor que el front reenvía en el header X-Operator-Id; ResolveOperator
            // resuelve por uuid, no por la PK id.
            'uuid' => $this->uuid,
            // 'name' es el nombre público del operador; la columna interna es business_name (ADR-0022).
            'name' => $this->business_name,
        ];
    }
}
