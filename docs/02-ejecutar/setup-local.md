# Setup local de desarrollo — sana-back

> Guía para levantar el backend de SANA en una máquina Windows con WampServer.

**Alcance**: este documento cubre únicamente el backend (`sana-back/`). El
frontend (`sana-front/`) tendrá su propio documento cuando se inicialice el
repo.

**Sistema operativo**: asume Windows 10 / Windows 11. Si trabajás en Linux o
Mac, vas a tener que adaptar paths, comandos y el stack (WampServer es
Windows-only — equivalente en Linux es LAMP/XAMPP, en Mac es MAMP o Valet).

**ADRs que sustentan este setup**:

- ADR-0001 — stack tecnológico (Laravel 12 + Vue 3 + MySQL).
- ADR-0010 — base de datos local en MariaDB compatible con MySQL 8.
- ADR-0011 — driver de sesión = file alineado con infraestructura mínima.

---

## 1. Stack local requerido

| Componente | Versión usada en el proyecto | Notas |
|---|---|---|
| WampServer | La que provee Apache 2.4.59, PHP 8.2.18, MariaDB 11.3.2 | Instalación estándar en `C:\wamp64\` |
| PHP CLI | 8.2.18 (`C:\wamp64\bin\php\php8.2.18\php.exe`) | La constitución pide PHP 8.3+ pero 8.2.18 funciona para desarrollo. Ver ADR-0010 para más contexto sobre versiones locales |
| Composer | 2.9.8 o superior | Importante por el fix de SSL — ver Troubleshooting |
| Git para Windows | Cualquier versión reciente | — |
| Editor | Recomendado VS Code o PhpStorm | — |

---

## 2. Configuración inicial (paso a paso)

### 2.1 Clonar el repositorio

```powershell
git clone <url-del-repo>
cd sana-back
```

Mientras no exista repo remoto (bloqueado por P2 — definición de cliente
firmante), copiar la carpeta `sana-gaston/` desde el origen del training.

### 2.2 Instalar dependencias PHP

```powershell
composer install
```

Si falla con error de SSL (`curl error 60: SSL certificate problem` o
similar), ver **sección 5 — Troubleshooting → Fix de SSL en Composer**.

### 2.3 Configurar variables de entorno

Copiar `.env.example` a `.env`:

```powershell
copy .env.example .env
```

Generar `APP_KEY`:

```powershell
php artisan key:generate
```

Valores críticos a verificar en `.env`:

```
APP_URL=http://sanaback.local
DB_HOST=127.0.0.1
DB_PORT=3307
DB_DATABASE=sana
DB_USERNAME=root
DB_PASSWORD=
SESSION_DRIVER=database
CACHE_STORE=file
QUEUE_CONNECTION=database
```

`SESSION_DRIVER=database` está fijado por ADR-0021 (acota ADR-0011): el driver
`database` permite invalidación selectiva de sesiones por usuario (REGLA-009/010),
que `file` no soporta. `CACHE_STORE=file` se mantiene.

### 2.4 Configurar el archivo hosts de Windows

- **Path**: `C:\Windows\System32\drivers\etc\hosts`
- **Requiere editor abierto como Administrador** (Notepad → click derecho
  → Ejecutar como administrador, después abrir el archivo).
- Agregar al final del archivo:

```
127.0.0.1   sanaback.local
127.0.0.1   sanafront.local
```

Verificación:

```powershell
ping sanaback.local
```

Debe devolver `Respuesta desde 127.0.0.1`.

### 2.5 Configurar el virtual host de Apache

- **Path**: `C:\wamp64\bin\apache\apache2.4.59\conf\extra\httpd-vhosts.conf`
  (ajustar la versión de Apache según la instalación local).
- **Requiere editor abierto como Administrador**.
- Agregar al final del archivo, **sin tocar el vhost de localhost** que
  viene con WampServer:

```apache
<VirtualHost *:80>
  ServerName sanaback.local
  DocumentRoot "C:/ruta/a/sana-back/public"
  <Directory "C:/ruta/a/sana-back/public/">
    Options +Indexes +FollowSymLinks +MultiViews
    AllowOverride All
    Require local
  </Directory>
</VirtualHost>
```

Notas importantes:

- Usar **barras hacia adelante (`/`)** en los paths, no hacia atrás (`\`).
  Apache acepta forward slashes en Windows y evita problemas de escape.
- `AllowOverride All` es necesario para que el `.htaccess` de Laravel
  funcione (rewrite de URLs).
- `Require local` restringe acceso a la misma máquina. Si necesitás acceso
  desde otros dispositivos de la red (ej. probar en un celular), cambiar a
  `Require all granted` — solo en desarrollo, nunca exponer así en
  producción.

### 2.6 Activar mod_rewrite en Apache

1. Click izquierdo sobre el ícono de WampServer en la bandeja del sistema.
2. Apache → Apache modules.
3. Buscar `rewrite_module` en la lista. Debe tener tilde a la izquierda.
4. Si no lo tiene, click sobre el ítem (WampServer reinicia Apache
   automáticamente al activarlo).

### 2.7 Reiniciar Apache

- Ícono WampServer → Apache → Service administration → Restart service.
- Confirmar que el ícono de WampServer queda **verde**. Naranja indica
  algún servicio caído (típicamente conflicto de puerto 80 con IIS,
  Skype antiguo o algún Docker corriendo).

### 2.8 Crear la base de datos

Dos opciones, equivalentes.

**Opción A — CLI (PowerShell)**:

```powershell
& "C:\wamp64\bin\mariadb\mariadb11.3.2\bin\mysql.exe" -u root -P 3307 -e "CREATE DATABASE sana DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

El prefijo `&` (call operator) es necesario por un quirk de PowerShell —
ver **sección 4.3 — Quirk de PowerShell con paths**.

**Opción B — phpMyAdmin**:

1. Abrir `http://localhost/phpmyadmin/`.
2. Login: usuario `root`, sin password.
3. Pestaña "Bases de datos".
4. Nombre: `sana`. Cotejamiento: `utf8mb4_unicode_ci`.
5. Click "Crear".

Verificación:

```powershell
& "C:\wamp64\bin\mariadb\mariadb11.3.2\bin\mysql.exe" -u root -P 3307 -e "SHOW DATABASES LIKE 'sana';"
```

Debe listar la base `sana`.

---

## 3. Verificación final del setup

Ejecutar desde la raíz de `sana-back/`, en orden.

### 3.1 Configuración de Laravel

```powershell
php artisan config:show database.connections.mysql
```

Debe mostrar `host=127.0.0.1`, `port=3307`, `database=sana`, `username=root`.

### 3.2 Conexión Laravel ↔ MariaDB

```powershell
php artisan migrate:status
```

Debe devolver `Migration table not found`. Este error **es esperado** y
confirma que la conexión a la DB funciona: Laravel se conectó pero no
encontró la tabla `migrations` porque todavía no se corrió `migrate`. Si
en cambio aparece un error de conexión (`SQLSTATE[HY000] [2002]` o
similar), la DB no está accesible — revisar puerto 3307, credenciales y
que MariaDB esté corriendo.

### 3.3 Welcome page de Laravel

Abrir `http://sanaback.local` en el navegador. Debe mostrar la welcome
page de Laravel 12 (logo de Laravel, links a Documentation, Laracasts,
News, GitHub).

### 3.4 mod_rewrite funcional

Abrir `http://sanaback.local/ruta-inexistente` en el navegador. Debe
devolver el **404 de Laravel** (página minimalista con "404 | Not
Found"), no el 404 de Apache (HTML feo con "Not Found / The requested
URL was not found on this server"). Si aparece el 404 de Apache,
`mod_rewrite` no está activo o el `.htaccess` no se está aplicando —
revisar `AllowOverride All` en el vhost.

---

## 4. Notas operativas

### 4.1 Comandos frecuentes de Laravel

```powershell
php artisan config:clear           # limpiar config cacheada
php artisan migrate                # ejecutar migraciones pendientes
php artisan migrate:fresh --seed   # reset completo + seeders
php artisan tinker                 # REPL de Laravel
```

### 4.2 Logs útiles

| Archivo | Contenido |
|---|---|
| `storage/logs/laravel.log` | Log de aplicación Laravel |
| `C:\wamp64\logs\apache_error.log` | Errores de Apache (vhost, mod_rewrite, etc.) |
| `C:\wamp64\logs\mysql.log` | Log de MariaDB |

### 4.3 Quirk de PowerShell con paths

PowerShell trata strings entre comillas al inicio de línea como
**expresiones literales**, no como comandos. Si un comando empieza con
un path entre comillas, prefijarlo con el operador `&` (call operator):

```powershell
& "C:\wamp64\bin\mariadb\mariadb11.3.2\bin\mysql.exe" -u root -P 3307
```

Alternativa: agregar el directorio del binario al `PATH` de Windows para
invocarlo sin path completo (`mysql -u root -P 3307`).

---

## 5. Troubleshooting

### 5.1 Fix de SSL en Composer

**Síntoma**:

- `composer install` o `composer create-project` falla con
  `curl error 60: SSL certificate problem: unable to get local issuer
  certificate`.
- `composer diagnose` reporta `FAIL` en `https connectivity to packagist`.
- Aparece previamente el warning `You are running Composer with SSL/TLS
  protection disabled`.

**Causa raíz**: capas acumuladas de workarounds previos, típicas en
entornos Windows + WampServer que vienen arrastrando intentos fallidos
de instalación:

- `cacert.pem` desactualizado en alguna ruta del filesystem (típicamente
  `C:\certs\`).
- Variables de entorno `SSL_CERT_FILE` y `COMPOSER_CAFILE` apuntando a
  esa ruta vieja.
- `disable-tls=true` y `secure-http=false` quedaron seteados en la
  config global de Composer en intentos anteriores.
- PHP respeta `openssl.cafile` y `curl.cainfo` del `php.ini`, pero
  **Composer no resuelve esos valores automáticamente en Windows** — es
  un gap conocido de `composer/ca-bundle`. Por eso configurar solo el
  `php.ini` (que es la receta genérica de StackOverflow) no destraba el
  problema acá.

El resultado neto: Composer sigue usando un bundle CA obsoleto o ninguno,
fallando la verificación TLS contra packagist u otros repos.

**Fix paso a paso**:

1. Bajar `cacert.pem` fresco de `https://curl.se/ca/cacert.pem`.

2. Reemplazar ambas copias del bundle (sobrescribir si ya existen):

   - `C:\wamp64\bin\php\php8.2.18\extras\ssl\cacert.pem`
   - `C:\certs\cacert.pem` (si existe)

3. Eliminar `SSL_CERT_FILE` y `COMPOSER_CAFILE` del **User scope** de
   Windows (Panel de control → Sistema → Configuración avanzada del
   sistema → Variables de entorno → sección "Variables de usuario").

4. Limpiar la config global de Composer de los workarounds heredados:

   ```powershell
   composer config --global --unset disable-tls
   composer config --global --unset secure-http
   ```

5. Actualizar Composer a 2.9.8 o superior:

   ```powershell
   composer self-update
   ```

6. Configurar `cafile` explícitamente en la config global de Composer
   (este es el paso que efectivamente destraba el problema):

   ```powershell
   composer config --global cafile "C:\wamp64\bin\php\php8.2.18\extras\ssl\cacert.pem"
   ```

**Verificación**:

```powershell
composer diagnose
```

Debe pasar todos los checks SSL sin warnings ni `FAIL` sobre packagist.

**No usar como workaround** `composer config --global disable-tls true`
ni desactivar verificación SSL — instala paquetes sin validar firmas y
es un vector de supply chain.

### 5.2 Fix de "dubious ownership" en Git

**Síntoma**: cualquier comando `git` en el repo devuelve:

```
fatal: detected dubious ownership in repository at '<path>'
```

**Causa**: el ownership del directorio del repo en Windows no coincide
con el usuario que corre `git`. Pasa típicamente cuando el repo se
copia entre usuarios, viene de un USB, fue clonado por otra cuenta o el
filesystem perdió coherencia (drive externo, sync interrumpido).

**Solución** (PowerShell como Administrador):

```powershell
takeown /F "C:\ruta\a\sana-back" /R /D Y
icacls "C:\ruta\a\sana-back" /grant "${env:USERNAME}:(OI)(CI)F" /T
```

- `takeown` reasigna ownership recursivo (`/R`) al usuario actual,
  respondiendo "yes" automáticamente (`/D Y`) a prompts de directorios.
- `icacls` otorga control total (`F`) al usuario, heredable a archivos y
  subdirectorios (`(OI)(CI)`), aplicado recursivamente (`/T`).

**Workaround menos invasivo** si solo se necesita destrabar Git rápido
(no resuelve el problema de fondo, solo le dice a Git que ignore el
ownership de este path):

```powershell
git config --global --add safe.directory "C:/ruta/a/sana-back"
```

Preferir el fix de ownership real (`takeown` + `icacls`) — `safe.directory`
solo enmascara el síntoma.

### 5.3 `jq` no se encuentra en el Git Bash de Claude Code

**Contexto**: a diferencia del resto de esta guía (PowerShell), esta entrada
aplica al shell **Git Bash (MINGW64)** que usa Claude Code para ejecutar
comandos. El mismo binario puede estar disponible en PowerShell y no en Git
Bash si los `PATH` de cada shell difieren.

**Síntoma**:

- En el bash de Claude Code, `jq` no se encuentra:

```bash
command -v jq      # no devuelve nada
jq --version       # bash: jq: command not found   (exit 127)
```

- El binario igual está instalado (`jq.exe` en
  `C:\Users\loisa\AppData\Local\Microsoft\WinGet\Links\`) y funciona desde
  una terminal nueva de PowerShell.

**Causa raíz**: `PATH` stale (heredado viejo). `jq` se instaló vía WinGet, que
agrega su carpeta de links (`AppData\Local\Microsoft\WinGet\Links`) al `PATH`
de **usuario de Windows**. Pero los procesos ya en ejecución no se enteran de
los cambios al `PATH` del registro: si Claude Code (o la terminal que lo
lanzó) venía corriendo desde **antes** de instalar jq, heredó un `PATH`
anterior, sin esa entrada. No es un problema de jq ni de Git Bash — es
exclusivamente del `PATH` que heredó el proceso.

**Fix (approach permanente A + C)**:

Combina dos medidas complementarias:

1. **A — reiniciar en un árbol de procesos fresco.** Cerrar y reabrir la
   terminal y Claude Code para que hereden el `PATH` actual de Windows (donde
   `WinGet\Links` ya figura). No alcanza con `/clear` ni con relanzar desde la
   misma terminal vieja: tiene que ser un proceso nuevo de verdad.

2. **C — refuerzo idempotente en `~/.bash_profile`.** Garantiza que el
   directorio de WinGet esté en el `PATH` de todo login shell de Git Bash, aun
   si el `PATH` heredado no lo trae. El archivo vive en
   `C:\Users\loisa\.bash_profile` (**fuera del repo, no se commitea**) y
   contiene:

   ```bash
   WINGET_LINKS="/c/Users/loisa/AppData/Local/Microsoft/WinGet/Links"
   if [ -d "$WINGET_LINKS" ] && [[ ":$PATH:" != *":$WINGET_LINKS:"* ]]; then
       export PATH="$PATH:$WINGET_LINKS"
   fi
   unset WINGET_LINKS
   ```

   El guard `[[ ":$PATH:" != *":$WINGET_LINKS:"* ]]` evita duplicar la entrada
   si el `PATH` ya la contenía: sourcear el archivo dos veces no agrega la ruta
   dos veces.

**Verificación**:

```bash
source ~/.bash_profile
command -v jq        # /c/Users/loisa/AppData/Local/Microsoft/WinGet/Links/jq
jq --version         # jq-1.8.1
```

**Workaround puntual** (una sola sesión, sin reiniciar): exportar el `PATH` a
mano en la corrida actual.

```bash
export PATH="$PATH:/c/Users/loisa/AppData/Local/Microsoft/WinGet/Links"
```

Destraba el momento, pero hay que repetirlo en cada sesión nueva. Preferir el
approach A + C, que resuelve el problema en origen.
