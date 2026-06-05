<?php

namespace App\Jobs;

use App\Mail\TroquelMail;
use App\Models\Pickup;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

/**
 * SendTroquelEmailJob (SANA-4, F5) — envía el troquel por email al GeneratorResponsible
 * que firmó. Se reintenta independiente del GenerateTroquelJob: el PDF ya está en S3 y
 * accesible desde el portal, el email es notificación, no canal exclusivo. Si el
 * responsable no tiene email, no se envía (queda en S3/portal; se notifica al Admin
 * para regularizar — fuera de alcance del MVP).
 */
class SendTroquelEmailJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public function __construct(public Pickup $pickup) {}

    public function handle(): void
    {
        $email = $this->pickup->responsible?->email;

        if ($email === null) {
            return;
        }

        Mail::to($email)->send(new TroquelMail($this->pickup));
    }
}
