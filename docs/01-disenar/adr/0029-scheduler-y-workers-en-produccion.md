# ADR-0029: Ejecución del scheduler y los workers de cola en producción (cron en VM)

- **Estado:** Propuesta
- **Fecha:** 2026-06-10
- **Decisores:** dev + PM

## Contexto

ADR-0024 decidió que la materialización y la publicación de rutas desde plantillas
recurrentes corren como **comandos artisan idempotentes** (`routes:materialize` diario,
`routes:publish-due` horario) disparados por el **scheduler de Laravel** (ya declarados en
`routes/console.php`). Ese mismo ADR **difirió explícitamente al "ADR de deploy"** cómo se
ejecuta el scheduler en producción. Hoy ese proceso no está documentado: los comandos solo
se corren a mano, lo que no es viable en operación.

Además, el sistema usa `QUEUE_CONNECTION=database` (ADR-0011/0021) y ya tiene **jobs en
cola** (`GenerateTroquelJob`, `GenerateCorrectionPdfJob` de SANA-4) que requieren un
**worker** corriendo para procesarse. Es decir, producción necesita **dos procesos de
fondo**: el que dispara el scheduler y el que consume la cola.

Restricciones: el target de deploy definido es **VM / host Linux persistente con crontab**;
principio del repo = **infraestructura mínima** (ADR-0011/0021), sin sumar Redis ni motores
nuevos salvo justificación.

## Opciones consideradas

| Opción | Cómo | Pros | Contras |
|---|---|---|---|
| **1. Cron del sistema → `schedule:run`** | Línea `* * * * * php artisan schedule:run` en el host | Estándar Laravel; cero dependencias nuevas; lo menciona ADR-0024 | Requiere host con crontab; multi-server obliga a coordinar (ver consecuencias) |
| **2. `schedule:work` supervisado** | Proceso long-running bajo Supervisor/systemd | Paridad dev/prod; no toca crontab | Suma config de supervisor |
| **3. Container sidecar / k8s CronJob** | Container dedicado corriendo `schedule:work` / `CronJob` con `schedule:run` | Encaja si se containeriza | Orquestación extra; sobredimensionado para el MVP (hoy no hay Dockerfile) |
| **4. Scheduler gestionado del PaaS** | Toggle de Forge/Laravel Cloud | Mínima operación si ya se usa esa plataforma | Atado al proveedor; no es el target elegido |

## Decisión

**Opción 1**, acorde al target VM:

- **Scheduler:** una entrada de cron, como el usuario de deploy y en el directorio del
  proyecto:
  ```
  * * * * * cd /ruta/al/proyecto && php artisan schedule:run >> storage/logs/schedule.log 2>&1
  ```
  Laravel despacha `routes:materialize` y `routes:publish-due` según `routes/console.php`.
- **Worker de cola:** `php artisan queue:work` como proceso **long-running supervisado**
  (Supervisor o systemd) con reinicio automático ante caída, y `php artisan queue:restart`
  en cada deploy para que tome el código nuevo.

Ambos se documentan en el playbook/script de deploy (no hay pipeline aún; ver consecuencias).

## Consecuencias

- **Infra a definir en el deploy:** la línea de cron + la unidad de Supervisor/systemd del
  worker. Hoy **no existen** `Dockerfile`, `.docker/` ni `bitbucket-pipelines.yml` en el repo
  (el `CLAUDE.md` los menciona pero no están) → el deploy es trabajo pendiente, no un ajuste.
- **Deploy:** sumar `queue:restart` (y, si se cachea config, `config:cache`) al procedimiento.
- **Observabilidad mínima:** `storage/logs/schedule.log` + logs del worker; verificar que el
  cron efectivamente corra y que el worker esté vivo (healthcheck simple).
- **Multi-server (diferido):** con **una sola VM** no hay problema. Si en el futuro hay >1
  instancia, los comandos deben envolverse con `->onOneServer()`, lo que exige un **lock store
  compartido** (hoy `CACHE_STORE=file` es por-servidor y no coordina entre nodos). Se documenta
  el camino, fuera de alcance ahora.
- **Infra mínima respetada:** no se agrega Redis ni otro motor. Si la cola `database` se queda
  corta por volumen, se reevalúa en un ADR aparte.
- **Desfasaje aceptado (heredado de ADR-0024):** el lock no publica "exactamente" a las 24h
  sino en la próxima corrida horaria. P23 (horario exacto) sigue diferida; la cadencia vive en
  `routes/console.php` y es ajustable.

## Referencias

- ADR-0024 (comandos idempotentes + scheduler; difiere el "ADR de deploy").
- ADR-0011 / ADR-0021 (infraestructura mínima; `QUEUE_CONNECTION=database`).
- ADR-0023 (guardas de `publish()` que respeta `routes:publish-due`).
- `routes/console.php` — cadencia de los comandos.
- Preguntas abiertas P23 (horario del lock) — diferida, no bloquea.
