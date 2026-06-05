# ADR-0025: Acceso móvil de la PWA del Recolector — HTTPS + dominio compartido, sin cambiar a auth por token

- **Estado:** Propuesta
- **Fecha:** 2026-06-04
- **Decisores:** Gastón (dev) + IA arquitecto (diseño SANA-4)

## Contexto

La PWA del Recolector (ADR-0006) se usa en el **celular del chofer**, instalada desde el navegador
(S14) y con service worker para funcionar offline. Eso impone dos cosas que el setup actual de
desarrollo no cumple:

1. **Service worker + instalación de PWA + cookies `Secure` exigen HTTPS** (el navegador sólo habilita
   service workers en contextos seguros; única excepción: `localhost`).
2. Los hostnames de dev `*.sana.local` **no resuelven en un dispositivo real**.

Además, la auth es **Sanctum cookie-based** (ADR-0002/0011/0021): depende de `SESSION_DOMAIN` y de que
el dominio del front esté en `SANCTUM_STATEFUL_DOMAINS`. La tentación clásica al "ir a mobile" es
cambiar a auth por **token** (Sanctum personal access tokens / JWT). Hay que decidir el modelo de
acceso móvil. Restricciones: S14, ADR-0006 (service worker), S33 (hosting propio Matrice en AR).

## Opciones consideradas

| Opción | Pros | Contras |
|---|---|---|
| **A. HTTPS sobre dominio raíz común, manteniendo cookie-based** (front y API en subdominios del mismo dominio; `SESSION_DOMAIN=.<dominio>`) | No cambia el modelo de auth ya construido (SANA-1); cookie HttpOnly = más segura que token en storage; sirve igual para back-office y PWA | Requiere TLS y un dominio real (o túnel en dev); config de cookies cross-subdominio |
| **B. Cambiar la PWA a auth por token (Sanctum tokens / JWT)** | "Clásico" para apps móviles; no depende de cookies de dominio | Reescribe la capa de auth ya hecha; token en almacenamiento del cliente (riesgo XSS); dos modelos de auth conviviendo |
| **C. HTTP plano en IP de la LAN** | Cero setup de cert | **Inviable**: sin HTTPS no hay service worker, ni install, ni cookies `Secure` → no hay PWA |

## Decisión

**Opción A.** La PWA y la API se sirven sobre **HTTPS** bajo un **dominio raíz común** (front y API en
subdominios del mismo dominio; `SESSION_DOMAIN` apuntando al dominio raíz y el subdominio del front en
`SANCTUM_STATEFUL_DOMAINS`), **manteniendo la auth cookie-based** de SANA-1. **No** se introduce auth por
token para mobile. En **dev/testing sobre device real**: HTTPS vía túnel (cloudflared/ngrok) o cert
local (mkcert), accediendo **siempre por el dominio**, nunca por IP cruda ni HTTP.

## Consecuencias

- **Producción** (servidor propio Matrice, S33): hace falta cert TLS (Let's Encrypt o provisto) y los
  subdominios resolviendo al servidor.
- **`.env` por entorno**: `APP_URL`, `APP_FRONTEND_URL`, `SESSION_DOMAIN`, `SANCTUM_STATEFUL_DOMAINS` y
  `SESSION_SECURE_COOKIE=true` cambian por entorno → documentar en `.env.example` (dev/test/prod).
- **Cookies**: `Secure` obligatorio; `SameSite=Lax` alcanza si front y API son **subdominios del mismo
  site** (mismo dominio raíz). Si quedaran en sitios distintos, habría que `SameSite=None` (peor).
  Por eso la decisión fuerza el **dominio raíz común**.
- **Login requiere conectividad** (F1: la ruta se descarga al inicio del turno); HTTPS es prerequisito
  del install y del service worker, no opcional.
- **Testing en device real bloqueado** hasta tener un host HTTPS alcanzable (túnel o cert) — es trabajo
  de infra previo a poder probar instalación/offline en un teléfono.
- No se toca el modelo de auth (sigue cookie-based, ADR-0002): cero reescritura de la capa de identidad.

## Referencias

- ADR-0006 (PWA offline-first), ADR-0002 (Sanctum cookie-based), ADR-0011/0021 (sesión/driver),
  ADR-0003 (multi-tenant, header `X-Operator-Id`).
- Supuestos S14 (PWA desde navegador), S33 (hosting propio AR).
- Flujo `docs/01-disenar/flujos/sana-4-pwa-recolector.md` (F1 inicio de turno).
