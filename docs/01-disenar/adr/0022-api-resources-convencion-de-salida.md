# ADR-0022: API Resources como convención de salida JSON

- **Estado:** Propuesta
- **Fecha:** 2026-06-02
- **Decisores:** Tech Lead / Dev (SANA-1)

## Contexto

Hasta ahora los endpoints del back (login, logout, cambio de contraseña) devuelven
JSON plano armado a mano en el controller o el service. No existe ningún
`App\Http\Resources` en el proyecto: la carpeta está vacía y no hay convención de
serialización establecida.

La unidad B1 de SANA-1 introduce los primeros endpoints de lectura que devuelven
entidades de dominio: `GET /me` retorna el usuario autenticado con sus roles y los
operadores a los que pertenece. Es el primer caso en que la forma de salida JSON deja
de ser un objeto ad-hoc de auth y pasa a representar entidades (`User`, `Operator`) que
van a reaparecer en endpoints futuros (CRUDs del Administrativo, listados, detalle).

Serializar entidades a mano en cada controller lleva a divergencia: el mismo `Operator`
podría exponerse con campos distintos en dos endpoints, y un cambio de forma obliga a
buscar y editar todos los puntos donde se arma el array. Laravel ofrece `JsonResource`
justamente para centralizar la forma de salida de una entidad en un único lugar.

## Decisión

Se adopta **`Illuminate\Http\Resources\Json\JsonResource`** como convención de salida
para entidades de dominio. A partir de B1:

1. Cada entidad que se expone en una respuesta JSON tiene un Resource dedicado en
   `app/Http/Resources/` (p. ej. `UserResource`, `OperatorResource`).
2. Un Resource define la forma pública de su entidad en un único `toArray()`. Los
   endpoints devuelven Resources (o colecciones de Resources), no arrays armados a mano.
3. Los Resources componen: un `UserResource` que incluye operadores anida
   `OperatorResource::collection(...)` en vez de re-mapear los campos del operador.
4. **Alcance acotado a entidades.** Una respuesta que no representa una entidad —por
   ejemplo una lista de claves de permisos (`string[]`)— se devuelve como JSON plano
   (`{ "permissions": [...] }`). Envolver primitivos en un Resource es ceremonia sin
   valor y queda explícitamente fuera de esta convención.
5. **No retroactivo.** Los endpoints de auth existentes (login, logout, cambio de
   contraseña) NO se migran en este ticket. Devuelven respuestas de control o de sesión,
   no entidades, y reescribirlos no aporta a SANA-1. Se migran solo si una tarea futura
   los toca por otra razón.

## Consecuencias

- Centraliza la forma de salida de cada entidad: un cambio de campos se hace en un solo
  archivo, no en cada controller.
- Las respuestas que exponen la misma entidad quedan consistentes por construcción.
- Inaugura una convención que los endpoints futuros deben sostener: toda entidad nueva
  expuesta requiere su Resource. Es un costo de disciplina asumido conscientemente.
- Introduce una capa nueva (`app/Http/Resources/`) que antes no existía. El equipo debe
  conocer el patrón de composición de Resources.
- No genera deuda sobre el código existente: la convención es hacia adelante; los
  endpoints de auth conviven con JSON plano sin inconsistencia, porque no exponen
  entidades.

## Alternativas descartadas

- **JSON plano a mano (status quo).** Cero infra nueva y más rápido en lo inmediato, pero
  cada entidad se serializa en N lugares y diverge con el tiempo. Aceptable para tres
  endpoints de auth; no escala a los CRUDs que vienen.
- **Fractal / transformers (league/fractal).** Más potente para APIs públicas con
  versionado e includes dinámicos. Sobredimensionado para una SPA interna con un único
  consumidor; suma una dependencia y una curva de aprendizaje que el MVP no necesita.
- **DTOs de salida propios.** Control total sobre la forma, pero reimplementa lo que
  `JsonResource` ya da integrado con Eloquent (colecciones, paginación, `whenLoaded`).
  Sin beneficio que justifique el código extra.

## Referencias

- ADR-0017 — User como entidad global con pertenencia N:N a operadores (la relación
  `operators()` que `UserResource` serializa).
- ADR-0003 — Multi-tenant a nivel Operador (`OperatorResource` representa el tenant).
- SANA-1, unidad B1 — endpoints `GET /me` y `GET /me/permissions` (primer consumidor de
  esta convención).
- `app/Http/Resources/` — ubicación de los Resources (inaugurada por este ADR).
