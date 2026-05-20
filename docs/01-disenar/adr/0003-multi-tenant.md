# ADR-0003: Multi-tenant a nivel Operador

- **Estado:** Aceptada
- **Fecha:** 2026-05-15
- **Decisores:** Tech Lead Matrice + PM

## Contexto

El PDF maestro describe SANA como "multi-tenant — un sistema, múltiples operadores/clientes". El término "operador" aparece de forma consistente en R1-R4 referido a la empresa que opera la planta de tratamiento. Un mismo usuario puede pertenecer a más de un operador (caso de un consultor externo, o de personal que rota entre empresas del mismo grupo).

Supuesto relevante: S7. Pregunta abierta P3 (audiencias) no afecta esta decisión.

## Opciones consideradas

**A. Multi-tenant por columna (`operator_id` en cada tabla de dominio)**

- Pros: simple, todas las queries pasan por la misma DB, fácil hacer reportes agregados cuando se necesite (admin global). Global scope Eloquent automatiza el filtrado.
- Contras: si un tenant crece mucho, las queries pueden volverse lentas; se mitiga con índices. Riesgo de bug que filtre datos entre tenants si se olvida el scope — se mitiga con tests obligatorios.

**B. Multi-tenant por base de datos (una DB por operador)**

- Pros: aislamiento fuerte, performance predecible.
- Contras: complica deploy, migraciones, backups. Sobre-ingeniería para MVP.

**C. Multi-tenant por schema (un schema PostgreSQL por operador)**

- Pros: aislamiento medio.
- Contras: MySQL no tiene schemas en el sentido PostgreSQL. Descartado por ADR-0001.

## Decisión

**Opción A**: multi-tenant por columna `operator_id`.

Implementación:

- Toda entidad de dominio tiene `operator_id` con FK a `operators`.
- Modelos de dominio usan trait `BelongsToOperator` que añade global scope por operador activo y setea `operator_id` automáticamente en `creating`.
- El operador activo se resuelve por request via middleware `ResolveOperator` que lee header `X-Operator-Id`, valida que el usuario pertenezca, y lo bindea en el container.
- La tabla pivot `operator_user` relaciona usuarios a operadores (n:m). Un usuario sin operadores no puede operar nada — el middleware rechaza con 403.

## Consecuencias

- Toda entidad nueva del dominio empieza con `operator_id` + trait + tests específicos de aislamiento.
- Las rutas que requieren contexto de operador usan el middleware en grupo: `Route::middleware(['auth:sanctum', 'operator'])->group(...)`.
- Las rutas de admin global (catálogos compartidos: tipos de residuo, etc.) NO usan el middleware.
- Las migraciones deben crear el índice `(operator_id, ...)` en las columnas frecuentemente consultadas para mantener performance.
- Reportes cross-operator (si los hay para un rol admin global) requieren método explícito que bypasee el scope (`withoutGlobalScope`).
- Tests obligatorios: usuario de operador X NO puede ver/modificar datos del operador Y.

## Referencias

- Skill `auth-sanctum-spatie`.
- Supuesto S7.
- Patrón similar a `concessionaire` en Defensoria ACARA.
