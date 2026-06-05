<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOperator;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Pickup (SANA-4) — evento de recolección en una parada. Raíz del agregado.
 *
 * `uuid` ES DEL CLIENTE (ADR-0007): fillable, clave de idempotencia del sync. HasUuid
 * solo lo autogenera si viene vacío (entidades originadas en back), respetando el del
 * cliente cuando llega en el payload.
 *
 * Máquina de estados: pending → arrived → in_progress → completed | cancelled.
 * `status` NO es fillable (igual que Route, ADR-0023): nace 'pending' (default DB) y
 * solo cambia por los métodos de transición (forceFill). `completed`/`cancelled` son
 * INMUTABLES (Art. V): no se editan, solo se corrigen vía PickupCorrection.
 *
 * `code` (TRQ) y `signature_hash`/`troquel_pdf_url` NO son fillable: los asigna el
 * sync / GenerateTroquelJob (lock pesimista), nunca la captura offline.
 */
class Pickup extends BaseAuditableModel
{
    use BelongsToOperator;
    use HasFactory;
    use HasUuid;
    use SoftDeletes;

    public const STATUS_PENDING = 'pending';

    public const STATUS_ARRIVED = 'arrived';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'uuid',
        'operator_id',
        'route_id',
        'sucursal_id',
        'responsible_id',
        'arrived_at',
        'arrived_lat',
        'arrived_lng',
        'completed_at',
        'completed_lat',
        'completed_lng',
        'signature_data',
        'cancellation_reason',
        'cancellation_notes',
    ];

    protected $casts = [
        'arrived_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    /** Estados terminales inmutables (Art. V): no se editan, solo se corrigen. */
    public function isImmutable(): bool
    {
        return $this->isCompleted() || $this->isCancelled();
    }

    /** Transición → arrived (llegada a la parada, con GPS/hora de campo). */
    public function markArrived(): void
    {
        $this->forceFill(['status' => self::STATUS_ARRIVED])->save();
    }

    /**
     * Transición → completed (firma del responsable). Sella el estado inmutable.
     * El `code` TRQ y el hash los asigna el job de troquel, no este método.
     */
    public function complete(): void
    {
        $this->forceFill(['status' => self::STATUS_COMPLETED])->save();
    }

    /** Transición → cancelled (parada no realizada). No emite troquel. */
    public function cancel(): void
    {
        $this->forceFill(['status' => self::STATUS_CANCELLED])->save();
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(Operator::class);
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(Route::class);
    }

    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(GeneratorSucursal::class, 'sucursal_id');
    }

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(GeneratorResponsible::class, 'responsible_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PickupItem::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(PickupAttachment::class);
    }

    public function corrections(): HasMany
    {
        return $this->hasMany(PickupCorrection::class);
    }
}
