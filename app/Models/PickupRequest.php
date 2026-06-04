<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOperator;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * PickupRequest (SANA-3) — solicitud de recolección bajo demanda, hijo directo del
 * Operator. `status` y `assigned_route_id` NO son fillable: nace 'pending' (default
 * DB) y cambia por los métodos de transición (assign/cancel) en PickupRequestService.
 */
class PickupRequest extends BaseAuditableModel
{
    use BelongsToOperator;
    use HasFactory;
    use HasUuid;
    use SoftDeletes;

    public const STATUS_PENDING = 'pending';

    public const STATUS_ASSIGNED = 'assigned';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'operator_id',
        'sucursal_id',
        'urgency',
        'preferred_window',
        'notes',
    ];

    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(GeneratorSucursal::class, 'sucursal_id');
    }

    public function assignedRoute(): BelongsTo
    {
        return $this->belongsTo(Route::class, 'assigned_route_id');
    }
}
