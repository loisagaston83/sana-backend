# Architecture Decision Records

## Índice

| ID | Título | Estado |
|---|---|---|
| ADR-0001 | Stack: Laravel 12 + Vue 3 + MySQL | Aceptada |
| ADR-0002 | Auth: Sanctum cookie-based + Spatie laravel-permission | Aceptada |
| ADR-0003 | Multi-tenant a nivel Operador | Aceptada |
| ADR-0004 | Modelo de datos core — Pickup como agregado central | Aceptada |
| ADR-0005 | Relación de SANA con SIMEL (compite, no integra) | Aceptada |
| ADR-0006 | Offline-first para la vista del Recolector (PWA) | Aceptada |
| ADR-0007 | UUIDs generados en cliente para entidades offline | Aceptada |
| ADR-0008 | Modelo de desarrollo — dev + Claude Code sobre andamio DDE | Aceptada |
| ADR-0009 | Capa de agentes IA — diseño anticipado para V2 | Aceptada |
| ADR-0010 | Base de datos local en MariaDB compatible con MySQL 8 | Aceptada |
| ADR-0011 | Driver de sesión = file alineado con infraestructura mínima | Aceptada |
| ADR-0012 | Spatie teams mode para roles multi-tenant | Aceptada |
| ADR-0013 | Doble régimen de CAA (Operator + Generator) | Aceptada |
| ADR-0014 | Cardinalidad Driver↔User — 1:N global, 1:1 por operador | Aceptada |
| ADR-0015 | Adopción de owen-it/laravel-auditing para auditoría de entidades de dominio | Aceptada |
| ADR-0016 | Precedencia de operator_id en el trait BelongsToOperator | Aceptada |
| ADR-0017 | User como entidad global con pertenencia N:N a operadores | Aceptada |
| ADR-0018 | Catálogo interno de tipos de residuo — A/B/C canónico, mapeo jurisdiccional diferido | Aceptada |
| ADR-0019 | Acceso de soporte del super-admin dentro de un operador, sin membresía | Aceptada |
| ADR-0020 | Super-admin como autoridad global vía Gate::before | Aceptada |
| ADR-0021 | Driver de sesión = database (acota ADR-0011) | Aceptada |
| ADR-0022 | API Resources como convención de salida JSON | Aceptada |
| ADR-0023 | Máquina de estados de Route — transiciones por métodos de dominio | Propuesta |
| ADR-0024 | Lock window de 24h y materialización de RouteTemplate vía scheduler | Propuesta |
| ADR-0025 | Acceso móvil de la PWA del Recolector — HTTPS + dominio compartido, sin auth por token | Propuesta |
| ADR-0026 | Layout mobile-first dedicado para el Recolector, separado del AppShell | Propuesta |
| ADR-0027 | Librería de generación de PDF del troquel — barryvdh/laravel-dompdf | Propuesta |
| ADR-0028 | Asignación de roles a usuarios por el Administrativo (scope operador) | Propuesta |
| ADR-0029 | Ejecución del scheduler y los workers de cola en producción (cron en VM) | Propuesta |
| ADR-0030 | Materialización eager de RouteTemplate al crear/editar (complemento del scheduler) | Propuesta |

## Reglas

- Una decisión por ADR.
- No borrar ADRs viejos. Si una decisión cambia: nuevo ADR + viejo a `Superseded por ADR-XXXX`.
- Numeración secuencial sin saltos.
- Referenciar supuestos críticos (S1, S2...) cuando la decisión depende de ellos.
- Un ADR en estado `Propuesta` no está activo. Pasas a `Aceptada` al mergear el PR que lo crea.
