# ADR-0002: Auth — Sanctum cookie-based + Spatie laravel-permission

- **Estado:** Aceptada
- **Fecha:** 2026-05-19
- **Decisores:** Tech Lead

## Contexto

SANA necesita autenticación y autorización para una SPA Vue consumiendo una API Laravel. No hay IdP corporativo del cliente. Los 5 roles del sistema (Generador, Recolector, Operador, Administrativo, Gerencia) y sus permisos viven en DB.

Supuestos: S4 (Sanctum cookie-based acordado), S7 (multi-tenant a nivel Operador).

## Opciones consideradas

**A. Sanctum cookie-based + Spatie** — nativo Laravel, cookies HttpOnly, CSRF nativo, Spatie es estándar de facto para permisos.

**B. Sanctum token-based (Bearer)** — tokens en el front, riesgo XSS si van a localStorage, pierde protección CSRF.

**C. Keycloak** — infra adicional para MVP sin requerimiento de SSO. Sobre-ingeniería.

## Decisión

**Opción A.** SPA en subdominio del mismo dominio padre. Cookie `SESSION_DOMAIN=.sana.local` compartida.

## Consecuencias

- Front debe usar `withCredentials: true` en todas las llamadas Axios.
- Flujo de login: `GET /sanctum/csrf-cookie` antes de `POST /login`. El orden importa.
- Catálogo de permisos en código (`app/Auth/Permissions.php`) + PermissionSeeder. No se crean permisos desde UI.
- Verificación en código siempre por permiso: `$user->can('manifest.create')`, nunca por nombre de rol.
- Sin app móvil nativa en MVP. Si en fase 2 entra mobile, evaluar Sanctum token-based en paralelo.
- Ver skill `auth-sanctum-spatie` para implementación completa.

## Referencias

- Skill `auth-sanctum-spatie` (back) y `auth-sanctum-spa` (front).
- Supuestos S4, S7. ADR-0003.
