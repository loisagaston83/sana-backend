# ADR-0013: Doble régimen de CAA (Operator + Generator)

- **Estado:** Aceptada
- **Fecha:** 2026-05-27
- **Decisores:** Gaston (dev) + IA arquitecto (sesión 9)

## Contexto

NC-2 de la Phase 0 de SANA-1 (`/speckit-plan`). El `data-model.md` heredado de Matias pone el CAA
solo en `operators` (`caa_number`, `caa_expires_at`). Pero el flujo F4, las historias H-ADMIN-05 /
H-ADMIN-06 y REGLA-035 requieren que el **Generador** también tenga CAA y que esté vigente para
pasar a `active`. REGLA-042, por su parte, habla del "CAA vencido del **operador**" como bloqueante
de operaciones.

Es un **conflicto real entre fuentes**: la misma sigla (CAA) aparece a dos niveles distintos sin
que el modelo lo reconcilie.

## Decisión

**Doble régimen de CAA.** Son dos certificados regulatorios distintos en el marco de la Ley 24.051
y normativas provinciales, y conviven:

- **CAA del Operator** (transportista): habilitación de la empresa que transporta/opera. Su
  vencimiento bloquea operaciones principales (creación de Pickup, asignación de Route, generación
  de troquel), conforme REGLA-042.
- **CAA del Generator** (generador): habilitación del establecimiento que genera el residuo. Su
  vencimiento bloquea la firma de troqueles del Generador.

## Consecuencias

- Agregar a `generators` las columnas `caa_number`, `caa_issued_at`, `caa_expires_at` (espejo de las
  de `operators`, más `caa_issued_at` para registrar la emisión).
- **REGLA-035 se reformula:** un Generador en `prospect` no puede firmar troqueles; además, un
  Generador `active` con CAA vencido tampoco puede firmar.
- Las validaciones de vencimiento aplican a **ambos** CAA (Operator y Generator).
- Las alertas de vencimiento (30 días antes) aplican a **ambos** CAA. La implementación de la
  alerta vive en la feature de alertas; el dato se captura en SANA-1.

## Referencias

- ADR-0004 (modelo de datos core).
- REGLA-035, REGLA-042 (spec SANA-1).
- `research.md` sección G (resolución de NC-2 y reformulación de REGLA-035) de
  `.specify/specs/001-auth-multi-tenant/`.
