<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

trait BelongsToOperator
{
    protected static function bootBelongsToOperator(): void
    {
        // Global scope: evaluated lazily at query time, not at boot time.
        // Check is deferred so seeder/console contexts without a bound operator work fine.
        static::addGlobalScope('operator', function (Builder $query) {
            if (app()->bound(\App\Models\Operator::class)) {
                $query->where(
                    $query->getModel()->getTable() . '.operator_id',
                    app(\App\Models\Operator::class)->id
                );
            }
        });

        // Auto-set operator_id on creating — never from request body (CA-G-06 / ADR-0003).
        // If no operator is bound (seeder context), the field is left as-is.
        static::creating(function (Model $model) {
            if (app()->bound(\App\Models\Operator::class)) {
                $model->operator_id = app(\App\Models\Operator::class)->id;
            }
        });
    }
}
