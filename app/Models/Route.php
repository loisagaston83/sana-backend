<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOperator;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Route (SANA-3) — hoja de ruta concreta de un día, hijo directo del Operator.
 *
 * Máquina de estados (ADR-0023): draft → published → in_progress → completed →
 * closed, en una sola dirección. `status` NO es fillable: nace 'draft' (default DB)
 * y sólo cambia por los métodos de transición markPublished()/markStarted()/
 * markCompleted()/markClosed() (forceFill, no asignación masiva). La GUARDA de la
 * transición (CAA, asignación, compatibilidad) vive en RouteService::publish().
 *
 * `scheduled_at` es date; los timestamps de ciclo de vida son datetime.
 */
class Route extends BaseAuditableModel
{
    use BelongsToOperator;
    use HasFactory;
    use HasUuid;
    use SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CLOSED = 'closed';

    protected $fillable = [
        'operator_id',
        'plant_id',
        'template_id',
        'driver_id',
        'vehicle_id',
        'scheduled_at',
        'notes',
    ];

    protected $casts = [
        'scheduled_at' => 'date',
        'published_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    /** Transición draft → published. Sella el momento de bloqueo (lock window). */
    public function markPublished(): void
    {
        $this->forceFill(['status' => self::STATUS_PUBLISHED, 'published_at' => now()])->save();
    }

    /** Transición published → in_progress (disparada por la PWA en SANA-4). */
    public function markStarted(): void
    {
        $this->forceFill(['status' => self::STATUS_IN_PROGRESS, 'started_at' => now()])->save();
    }

    /** Transición in_progress → completed (disparada por la PWA en SANA-4). */
    public function markCompleted(): void
    {
        $this->forceFill(['status' => self::STATUS_COMPLETED, 'completed_at' => now()])->save();
    }

    /** Transición completed → closed (cierre administrativo). */
    public function markClosed(): void
    {
        $this->forceFill(['status' => self::STATUS_CLOSED, 'closed_at' => now()])->save();
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(Operator::class);
    }

    public function plant(): BelongsTo
    {
        return $this->belongsTo(Plant::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(RouteTemplate::class, 'template_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** Paradas de la ruta, en orden de visita. */
    public function stops(): HasMany
    {
        return $this->hasMany(RouteStop::class)->orderBy('sequence_order');
    }

    /**
     * Recolecciones capturadas contra esta ruta (SANA-4). Cada Pickup se asocia a una
     * parada por `sucursal_id`. Es el insumo del progreso del chofer que ve el admin.
     */
    public function pickups(): HasMany
    {
        return $this->hasMany(Pickup::class);
    }
}
