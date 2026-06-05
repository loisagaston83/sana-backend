<?php

namespace App\Services\Trazabilidad;

use App\Models\Pickup;
use App\Models\PickupAttachment;
use App\Models\User;
use Illuminate\Http\UploadedFile;

/**
 * PickupAttachmentService (SANA-4) — sube la(s) foto(s) del retiro. Idempotente por
 * `uuid` del attachment (ADR-0007): reintentar la subida del mismo uuid devuelve el
 * registro existente y NO vuelve a almacenar el archivo. El pickup se resuelve dentro
 * del operador activo (global scope → 404 si es de otro operador).
 */
class PickupAttachmentService
{
    /**
     * @param  array<string, mixed>  $data  payload validado (uuid, type)
     * @return array{0: PickupAttachment, 1: bool} [attachment, created]
     */
    public function store(string $pickupUuid, array $data, UploadedFile $file, User $user): array
    {
        $existing = PickupAttachment::where('uuid', $data['uuid'])->first();

        if ($existing !== null) {
            return [$existing, false];
        }

        $pickup = Pickup::where('uuid', $pickupUuid)->firstOrFail();

        $path = $file->store('pickups');

        $attachment = $pickup->attachments()->create([
            'uuid' => $data['uuid'],
            'type' => $data['type'],
            'file_path' => $path,
            'file_size' => $file->getSize(),
            'mime_type' => $file->getMimeType(),
            'uploaded_at' => now(),
            'uploaded_by_user_id' => $user->id,
        ]);

        return [$attachment, true];
    }
}
