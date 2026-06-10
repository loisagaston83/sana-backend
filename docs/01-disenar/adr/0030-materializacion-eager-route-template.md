# ADR-0030: Materialización eager de RouteTemplate al crear/editar (complemento del scheduler)

- **Estado:** Propuesta
- **Fecha:** 2026-06-10
- **Decisores:** dev + PM

## Contexto

ADR-0024 genera las rutas concretas con `routes:materialize` **diario** (horizonte de 14
días). Eso implica **latencia**: una plantilla creada a las 09:00 no produce rutas hasta la
corrida programada (18:00). La expectativa operativa del Administrativo es **ver las rutas
borrador apenas crea o edita la plantilla**.

ADR-0024 rechazó la Opción A (encolar jobs con *delay* al crear el template) por frágil ante
edición/borrado y porque la cola `database` no sirve para delays de días. **Esa objeción es
sobre publicar con delay**, no sobre **materializar borradores idempotentes** en el acto: la
materialización eager es compatible con ADR-0024.

## Opciones consideradas

| Opción | Pros | Contras |
|---|---|---|
| **A. Solo scheduler diario** | Cero código nuevo | Latencia hasta la corrida; el Admin no ve sus rutas al crear la plantilla |
| **B. Materialización eager sincrónica** (en el request de crear/editar/reactivar) | Inmediata; idempotente; reusa el service | Suma trabajo al request — acotado (1 plantilla × ≤15 fechas), costo bajo |
| **C. Materialización eager vía job en cola** | Request snappy; desacoplado | Leve latencia de cola; depende del worker (ya disponible por ADR-0029) |

## Decisión

Se adopta la **materialización eager** (B, con C como variante si la latencia del request
molesta): en los eventos **RouteTemplate creado / actualizado / reactivado** (`active`
false→true) se dispara `RouteMaterializationService` **acotado a esa plantilla**, generando
sus rutas borrador dentro del horizonte ya mismo.

- El **scheduler diario de ADR-0024 se mantiene** como *backstop* del horizonte rodante: a
  medida que pasan los días, materializa las nuevas fechas que entran a la ventana de 14 días.
- **`routes:publish-due` no se toca:** la publicación sigue ocurriendo **solo** en la ventana
  de 24h vía scheduler, respetando las guardas del ADR-0023. La materialización eager genera
  `draft`, nunca publica.
- **Cambio de código necesario:** hoy `RouteMaterializationService::materialize()` recorre
  **todas** las plantillas activas. Se agrega un camino **por-plantilla** (ej.
  `materializeTemplate(RouteTemplate $t)`) reutilizando la misma lógica idempotente, y un hook
  en el flujo de alta/edición (evento de modelo o `RouteTemplateService`).

## Consecuencias

- **Idempotencia preservada:** el índice único `(template_id, scheduled_at)` evita duplicados
  entre la corrida eager y la del scheduler; un re-run no rompe nada.
- **Costo incómodo — edición de plantilla:** si se cambian los días de la semana, pueden
  quedar rutas borrador de días que ya no aplican. **Por ahora la materialización eager solo
  AGREGA**, no borra rutas previas. La **reconciliación/borrado** de borradores huérfanos al
  editar queda **diferida** (flujo de excepción, junto con P24/P26/P27 de ADR-0024).
- **No reintroduce el patrón rechazado:** no hay jobs de *publish* con delay; solo
  materialización idempotente.
- **Tests (S32):** la creación de una plantilla genera sus rutas dentro del horizonte; doble
  corrida (eager + scheduler) no duplica; reactivar una plantilla materializa; editar paradas
  se refleja en rutas futuras nuevas (sin tocar las ya materializadas).

## Referencias

- ADR-0024 (materialización vía scheduler; rechazo de jobs con delay).
- ADR-0029 (worker de cola disponible, si se opta por la variante C).
- ADR-0023 (`publish()` y guardas — intactas).
- `app/Services/Logistica/RouteMaterializationService.php`, `RouteTemplateService.php`.
- Supuesto S35 (recurrencia semanal); preguntas abiertas P24/P26/P27 (excepciones) — diferidas.
