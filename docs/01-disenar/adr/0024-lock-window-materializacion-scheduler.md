# ADR-0024: Lock window de 24h y materialización de RouteTemplate vía comandos idempotentes en el scheduler

- **Estado:** Propuesta
- **Fecha:** 2026-06-04
- **Decisores:** Gastón (dev) + IA arquitecto (diseño SANA-3)

## Contexto

Dos automatismos de SANA-3 sin precedente en el código:

1. **Lock window:** el glosario define que una Route pasa de `draft` a `published` automáticamente
   24h antes de su ejecución (transición de ADR-0023 disparada por un job programado).
2. **Materialización:** las `RouteTemplate` recurrentes (~70% del volumen — S15) deben generar
   Routes concretas periódicamente.

Es el **primer uso de scheduling** del proyecto: no hay tareas en el scheduler de Laravel todavía.
La infra ya tiene `QUEUE_CONNECTION=database` (ADR-0021/0011), pero la cola database no es buena
para *delays* de días. Supuestos vigentes que acotan el alcance: S15 (70/30), S17 (una ruta por
chofer por día), S19 (jornadas intra-día), S28 (planta destino fija), y los nuevos S34 (asignación
manual) y S35 (recurrencia semanal).

## Opciones consideradas

| Opción | Pros | Contras |
|---|---|---|
| **A. Jobs con delay a futuro** (al crear el template, encolar el job de publish con `delay`) | Reactivo | Frágil: editar/borrar un template obliga a cancelar y reprogramar jobs; la cola `database` no está pensada para delays de días; difícil de inspeccionar |
| **B. Comandos artisan idempotentes + scheduler (cron)** | Re-ejecutables, inspeccionables, sin estado pendiente en la cola; patrón estándar de Laravel; un re-run no rompe nada | Requiere un proceso que corra el scheduler (cron / `schedule:work`) — infra nueva |
| **C. Materialización lazy** (generar la Route al abrir el día en el panel) | Sin proceso de fondo | Mezcla generación con lectura; el lock automático no tiene dónde dispararse; auditoría confusa |

## Decisión

**Opción B.** Dos comandos artisan idempotentes, ejecutados por el scheduler de Laravel:

- **`routes:materialize`** — recorre las `RouteTemplate` activas y genera Routes en `draft` para las
  fechas que caen dentro de un **horizonte de generación** (ej. próximos N días), copiando las
  paradas del template a la ruta concreta. **Idempotente** vía índice único `(template_id,
  scheduled_at)`: si la Route de esa fecha ya existe, no se duplica.
- **`routes:publish-due`** — transiciona `draft → published` (método `publish()` del ADR-0023) las
  Routes cuyo `scheduled_at` entró en la ventana de 24h, sellando `published_at`. **Idempotente:**
  solo toca filas en `draft`; un re-run no afecta las ya publicadas.

Cadencia en el scheduler: `routes:materialize` **diario**; `routes:publish-due` **cada hora**. El
**horario exacto del lock depende de P23** (sin responder) → se deja **configurable por env**
(`ROUTE_LOCK_HOUR` / horizonte), con un default razonable, para no bloquear el diseño.

Cálculo de tiempos según `operator.default_timezone` (S19: jornadas intra-día, no cruzan medianoche).

## Consecuencias

- **Infra nueva:** hace falta un proceso que dispare el scheduler. Local/MVP: `php artisan
  schedule:work`. Producción: cron `* * * * * php artisan schedule:run` — se documenta en el ADR de
  deploy (igual que el GC de sesiones quedó diferido en ADR-0021). No agrega un motor nuevo: respeta
  el principio de infraestructura mínima.
- **`recurrence` (JSON):** formato mínimo `{ "freq": "weekly", "days_of_week": [1,3,5] }` bajo S35.
  Si P21 trae quincenal/mensual, se extiende el parser sin cambiar el resto del diseño.
- **El publish automático respeta las guardas del ADR-0023:** si una Route no cumple precondiciones
  al entrar en la ventana (CAA vencido, sin chofer/vehículo asignado), **no se fuerza el publish**:
  queda en `draft` y se registra para alerta del Admin. La publicación nunca saltea una guarda
  regulatoria.
- **Flujos de excepción diferidos:** urgencias dentro de las 24h (P26), planificación tardía del
  Admin (P24) y desbloqueo (P27) **no** se resuelven acá. El diseño por comandos idempotentes +
  guard centralizado deja lugar para sumarlos.
- **Costo incómodo:** un sistema basado en cron no publica "exactamente" a las 24h sino en la
  próxima corrida horaria (hasta ~1h de desfasaje). Aceptable para una operación que planifica con
  un día de anticipación; si se necesita precisión al minuto, se ajusta la cadencia.
- **Tests (S32):** ambos comandos se testean con fechas inyectadas (`Carbon::setTestNow`) para
  cubrir la idempotencia (doble corrida no duplica) y la ventana de publicación.

## Referencias

- Glosario: `Route`, `RouteTemplate`, `RouteTemplateStop`, lock window 24h.
- `docs/01-disenar/data-model.md` — tablas `routes`, `route_templates`, `route_template_stops`
  (campo `recurrence` JSON, `scheduled_at`, `published_at`).
- ADR-0023 (máquina de estados — `publish()` y sus guardas), ADR-0013 (CAA — guarda de publish),
  ADR-0011/0021 (infraestructura mínima, `QUEUE_CONNECTION=database`).
- Supuestos S15 (70/30), S17 (una ruta/día), S19 (intra-día), S28 (planta fija), S34 (asignación
  manual), S35 (recurrencia semanal).
- Preguntas abiertas P21 (frecuencia de plantillas), P23 (horario del lock), P24/P26/P27 (flujos de
  excepción) — diferidas, no bloquean esta decisión.
