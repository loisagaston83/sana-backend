# SANA — Backend

API REST de la plataforma SANA (trazabilidad y gestión de residuos especiales).

## Stack

Laravel 12 · PHP 8.2+ · MySQL · Sanctum cookie-based · Spatie laravel-permission · Bitbucket Pipelines.

Ver `CLAUDE.md` para contexto completo y `docs/01-disenar/adr/0001-stack.md` para la justificación.

## Cómo arrancar (cuando exista el código)

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

(Por ahora este repo es el **andamio metodológico**: no contiene aún la app Laravel inicializada. Para arrancar la app, ejecutar `laravel new .` desde dentro de la carpeta, o `composer create-project laravel/laravel temp && mv temp/* .`.)

## Documentación

- `CLAUDE.md` — contexto para trabajar con IA en este repo (se carga siempre).
- `docs/README.md` — navegación de la documentación DDE.
- `docs/00-descubrir/` — qué problema resolvemos, supuestos, riesgos.
- `docs/01-disenar/adr/` — decisiones técnicas.
- `.claude/skills/` — skills activables por la IA según fase y tarea.

## Convenciones

- Branches: `feature/SANA-*` → `develop` → `main`.
- Commits: convención convencional con scope. Ver skill `commits-y-prs`.
- ADRs para toda decisión técnica relevante. Ver `docs/01-disenar/adr/README.md`.

## Tests

```bash
php artisan test
./vendor/bin/pint        # lint
```

Ver skill `testing-laravel` para patrones específicos.

## Documentación API

`php artisan l5-swagger:generate` → `/api/documentation` cuando el server esté corriendo.
