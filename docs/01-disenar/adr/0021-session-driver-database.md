# ADR-0021: Driver de sesión = database (acota ADR-0011) para invalidación selectiva de sesiones

- **Estado:** Aceptada
- **Fecha:** 2026-06-01
- **Decisores:** Gastón (dev senior) + IA arquitecto (sesión V19 / T04-A3)

## Contexto

ADR-0011 fijó `SESSION_DRIVER=file` para el entorno local del MVP, por coherencia
con el principio de infraestructura mínima (cache=file, queue=database, sin Redis).
Ese ADR dejó explícito que (a) el driver de producción NO se define ahí —depende del
modelo de despliegue, bloqueado por P2—, y (b) migrar a `database` es "un cambio de
variable de entorno + asegurar que la tabla sessions exista vía migración".

T04-A3 (PasswordService) introduce dos requisitos de seguridad que el driver `file`
no puede cumplir:
- **REGLA-010** (reset de contraseña): invalidar TODAS las sesiones del usuario.
- **REGLA-009** (cambio de contraseña): invalidar las OTRAS sesiones, manteniendo
  la actual.

Ambas requieren enumerar/borrar sesiones por usuario. El driver `file` no mantiene
índice usuario→sesión (las sesiones son archivos keyed por session-id); `array`
(tests) tampoco. Solo el driver `database` persiste e indexa sesiones en la tabla
`sessions` (por `user_id`), permitiendo invalidación selectiva con efecto real e
inmediato, y verificable en tests.

Verificación de impacto (recon V19):
- La tabla `sessions` ya existe en el schema base (Laravel estándar, indexada por
  user_id), se migra en tests, y ninguna migración posterior la toca. Costo de
  schema: cero.
- Ningún código en `app/` depende del driver `file` (no hay uso de sesión todavía;
  `ResolveOperator` es agnóstico). El cambio no rompe consumidores.
- El fallback alternativo (mantener `file` + `Auth::logoutOtherDevices()` perezoso)
  también requiere cambios (cablear `AuthenticateSession`/`statefulApi`), deja el
  efecto NO inspeccionable, y para REGLA-010 (flujo no autenticado) ni siquiera
  aplica.

## Decisión

`SESSION_DRIVER=database` para la branch sana-back / MVP. Las sesiones se persisten
en la tabla `sessions` (que ya existe). Esto **acota** ADR-0011: el driver de sesión
deja de ser `file`.

Valor canónico de `SESSION_DRIVER`: **`database`** en `.env.example` y entornos del
MVP. (Reconcilia la discrepancia detectada: el skill auth-sanctum-spatie indicaba
`cookie` —valor incorrecto/heredado— y .env.example indicaba `file`; ambos quedan
obsoletos.)

El driver de sesión sigue siendo configuración de infraestructura, no de dominio
(ADR-0011): no se usa como bandera de comportamiento de la aplicación.

## Relación con ADR-0011

- ADR-0011 **NO se reabre ni se supersede como decisión general** (su análisis de
  infra-mínima sigue siendo válido). Este ADR **acota** su conclusión específica
  sobre el driver: file → database.
- **Coherencia con infra-mínima preservada:** `database` NO agrega un motor nuevo.
  MariaDB/MySQL ya es dependencia operacional —`QUEUE_CONNECTION=database` ya la
  usa—, así que mover sesión a database es "una tabla más en una DB que ya está",
  no un store adicional como Redis. El principio de ADR-0011 (sin Redis, sin motores
  nuevos) se respeta; lo que cede es la coherencia cache/sesión en `file`, a cambio
  de cumplir un requisito de seguridad que `file` no puede satisfacer.
- ADR-0011 ya anticipaba esta migración ("si producción es multi-instancia, migrar
  a database o redis... cambio de env + tabla sessions"). Este ADR la adelanta al
  MVP por una razón distinta (seguridad de sesiones, no despliegue multi-nodo).

## Consecuencias

- REGLA-009/010 se cumplen con efecto real e inmediato: el service borra/enumera
  filas de `sessions` por `user_id`, y los tests aseveran el efecto sobre la tabla.
- Se pierde una ventaja menor de `file`: las sesiones ya no sobreviven a un wipe de
  la DB de la forma en que sobrevivían como archivos a un restart del server local.
  Trade-off aceptado: la persistencia local de sesiones no vale el agujero de
  seguridad de no poder invalidarlas.
- Garbage collection: la tabla `sessions` acumula filas. Laravel limpia expiradas
  vía `session.lottery` (default [2,100]), suficiente para el MVP; afinar/scheduler
  queda diferido al ADR de deploy (igual que en 0011).
- El driver de **producción** sigue sin definirse aquí (depende de P2). Este ADR fija
  el driver del MVP/local; el de producción se revisa post-firma, y database es ya
  la base natural.
- Tests: la suite corre con `SESSION_DRIVER=array` (phpunit.xml). Los tests de
  REGLA-009/010 que necesiten efecto real sobre `sessions` usan override por test
  (`config(['session.driver'=>'database']`) + siembra/aserción sobre la tabla; no
  se cambia phpunit.xml globalmente.

## Alternativas descartadas

- **Mantener `file` + invalidación perezosa** (`logoutOtherDevices` vía
  `AuthenticateSession`): requiere wiring de middleware igual, no da efecto
  inmediato ni inspeccionable, y no cubre REGLA-010 (reset no autenticado). Cumple
  peor a mayor complejidad.
- **`redis`**: prohibido por el principio de infra-mínima (ADR-0011); innecesario
  para la escala del MVP.

## Referencias

- ADR-0011 (driver de sesión = file; acotado por este ADR).
- ADR-0001 (stack), ADR-0010 (MariaDB local).
- REGLA-009 (cambio de contraseña), REGLA-010 (reset de contraseña).
- Migración base `0001_01_01_000000_create_users_table` (crea tabla `sessions`).
- Recon de impacto V19 (tabla lista, cero dependencias de código en file).
- Constitución SANA — principio de infraestructura mínima.
