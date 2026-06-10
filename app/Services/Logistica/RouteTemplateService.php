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
    public function __construct(
        private readonly RouteMaterializationService $materializer,
    ) {}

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
        $template = DB::transaction(function () use ($data) {
            $template = RouteTemplate::create([
                'plant_id' => $this->plantId($data['plant_uuid']),
                'name' => $data['name'],
                'recurrence' => $data['recurrence'],
                'active' => $data['active'] ?? true,
            ]);

            if (! empty($data['stops'])) {
                $this->replaceStops($template, $data['stops']);
            }

            return $template;
        });

        // Materialización eager (ADR-0030): las rutas del horizonte se generan en el acto,
        // sin esperar a la corrida diaria de routes:materialize.
        $this->materializer->materializeTemplate($template);

        return $this->findForActiveOperator($template->uuid);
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

        // Materialización eager (ADR-0030): cubre la reactivación (active false→true) y los
        // días nuevos de la recurrencia. Idempotente y solo-agrega; no toca rutas ya
        // materializadas (FR-014). Una plantilla que quedó inactiva no genera nada.
        $this->materializer->materializeTemplate($template);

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

        // Materialización eager (ADR-0030): si la plantilla se creó sin paradas y recién
        // ahora se le agregan, genera sus rutas. Idempotente: las fechas ya materializadas
        // conservan sus paradas previas (FR-014).
        $this->materializer->materializeTemplate($template);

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
