# ADR-0011: Driver de sesión = file alineado con infraestructura mínima

- **Estado:** Aceptada
- **Fecha:** 2026-05-21
- **Decisores:** Tech Lead (Gastón Loisa)

## Contexto

La skeleton de Laravel 12 trae `SESSION_DRIVER=database` por default
en su `.env.example`. Esto implica una tabla `sessions` adicional en
MariaDB y dependencia del motor de DB para servir cada request
autenticado.

La constitución de SANA, en su principio de infraestructura mínima,
define explícitamente para el MVP:

- `CACHE_STORE=file`
- `QUEUE_CONNECTION=database`
- Sin Redis ni otros stores adicionales

`SESSION_DRIVER=database` rompe esa coherencia: agrega una tabla
operacional sin valor funcional para el caso de uso actual (entorno
local de un dev, futuro despliegue de baja escala todavía no
definido).

## Decisión

Usar `SESSION_DRIVER=file` en `.env.example` y por extensión en el
entorno local del dev. Las sesiones se persisten como archivos en el
path definido por `config/session.php > files` (default
`storage/framework/sessions/`).

El driver de sesión para producción no se define en este ADR —
depende del modelo de despliegue final (single-node vs.
multi-instancia detrás de load balancer), que está bloqueado por P2
de la constitución (cliente firmante pendiente).

## Consecuencias

Positivas:

- Coherencia con `CACHE_STORE=file`: misma familia de storage para
  sesión y cache, sin agregar infraestructura.
- Evita una tabla `sessions` adicional en MariaDB y los queries
  asociados a cada request autenticado.
- Setup local funciona sin requerir que la tabla `sessions` exista
  antes de la primera autenticación.
- Las sesiones persisten entre reinicios del server local: tanto
  `php artisan serve` como un restart de Apache no invalidan
  sesiones activas, porque los archivos viven en disco.

Trade-off:

- En un eventual despliegue multi-instancia (varios nodos detrás de
  un load balancer sin sticky sessions), `file` no sirve: cada nodo
  tendría su propio filesystem y por lo tanto su propio set de
  sesiones. Un usuario ruteado a un nodo distinto al que creó su
  sesión aparecería deslogueado.
- Si en producción se opta por multi-instancia, hay que migrar a
  `database` o `redis` antes de ese despliegue. La migración es un
  cambio de variable de entorno + (si va a `database`) asegurar que
  la tabla `sessions` exista vía migración.

Acciones:

- Cuando se defina el modelo de despliegue de producción (post-firma
  de contrato, P2), revisar este ADR. Si el deploy es
  multi-instancia, abrir un ADR nuevo que supersede este para
  producción manteniendo `file` solo en local.
- No usar `SESSION_DRIVER` como bandera para diferenciar
  comportamiento de aplicación — es configuración de infraestructura,
  no de dominio.
- Definir estrategia de garbage collection de sesiones cuando se
  cierre el modelo de despliegue de producción. Laravel limpia
  sesiones expiradas vía `session.lottery` (probabilístico por
  request, default `[2, 100]`). En single-node de baja escala
  alcanza con el default; en producción con tráfico real conviene
  bajar el lottery o correr `php artisan session:gc` desde el
  scheduler. Decisión queda diferida al ADR de deploy.

## Referencias

- ADR-0001 (stack tecnológico)
- ADR-0010 (base de datos local en MariaDB)
- Constitución SANA — principio de infraestructura mínima
- CLAUDE.md líneas 102-109 (variables de entorno esenciales)
- Sesión de trabajo Gastón + Claude, 2026-05-21
