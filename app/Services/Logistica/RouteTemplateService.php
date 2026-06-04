<?php

namespace App\Services\Logistica;

use App\Models\GeneratorSucursal;
use App\Models\Plant;
use App\Models\RouteTemplate;
use App\Models\RouteTemplateStop;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Capa de dominio de las plantillas de ruta (Logística). Scoping por operador vía
 * global scope de BelongsToOperator. Las FKs llegan como uuid ya validado
 * cross-tenant en el FormRequest; acá se resuelven a id dentro del scope.
 */
class RouteTemplateService
{
    /**
     * @return Collection<int, RouteTemplate>
     */
    public function listForActiveOperator(?bool $active = null): Collection
    {
        return RouteTemplate::query()
            ->when($active !== null, fn ($q) => $q->where('active', $active))
            ->with('plant')
            ->withCount('stops')
            ->orderBy('name')
            ->get();
    }

    public function findForActiveOperator(string $uuid): RouteTemplate
    {
        return RouteTemplate::where('uuid', $uuid)
            ->with(['plant', 'stops.sucursal'])
            ->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): RouteTemplate
    {
        return DB::transaction(function () use ($data) {
            $template = RouteTemplate::create([
                'plant_id' => $this->plantId($data['plant_uuid']),
                'name' => $data['name'],
                'recurrence' => $data['recurrence'],
                'active' => $data['active'] ?? true,
            ]);

            if (! empty($data['stops'])) {
                $this->replaceStops($template, $data['stops']);
            }

            return $this->findForActiveOperator($template->uuid);
        });
    }

    /**
     * Editar la plantilla NO toca rutas ya materializadas (FR-014).
     *
     * @param  array<string, mixed>  $data
     */
    public function update(string $uuid, array $data): RouteTemplate
    {
        $template = $this->findForActiveOperator($uuid);

        $template->update([
            'plant_id' => array_key_exists('plant_uuid', $data) ? $this->plantId($data['plant_uuid']) : $template->plant_id,
            'name' => $data['name'] ?? $template->name,
            'recurrence' => $data['recurrence'] ?? $template->recurrence,
            'active' => array_key_exists('active', $data) ? $data['active'] : $template->active,
        ]);

        return $this->findForActiveOperator($uuid);
    }

    public function delete(string $uuid): void
    {
        $this->findForActiveOperator($uuid)->delete();
    }

    /**
     * @param  array<int, array<string, mixed>>  $stops
     */
    public function syncStops(string $uuid, array $stops): RouteTemplate
    {
        $template = $this->findForActiveOperator($uuid);

        DB::transaction(fn () => $this->replaceStops($template, $stops));

        return $this->findForActiveOperator($uuid);
    }

    /**
     * @param  array<int, array<string, mixed>>  $stops
     */
    private function replaceStops(RouteTemplate $template, array $stops): void
    {
        // Hard delete: el unique (template_id, sequence_order) no excluye soft-deleted.
        $template->stops()->forceDelete();

        foreach ($stops as $stop) {
            RouteTemplateStop::create([
                'template_id' => $template->id,
                'sucursal_id' => GeneratorSucursal::where('uuid', $stop['sucursal_uuid'])->firstOrFail()->id,
                'sequence_order' => $stop['sequence_order'],
                'estimated_duration_min' => $stop['estimated_duration_min'] ?? null,
            ]);
        }
    }

    private function plantId(string $uuid): int
    {
        return Plant::where('uuid', $uuid)->firstOrFail()->id;
    }
}
