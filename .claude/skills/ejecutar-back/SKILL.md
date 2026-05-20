---
name: ejecutar-back
description: Activar durante implementación de código en el backend Laravel. Cuando el usuario pide crear endpoints, modelos, servicios, migraciones, jobs, comandos artisan, o modificar código existente del backend. También cuando dice "implementá", "codeá", "agregá la ruta", "creá el modelo", "fixeá el bug", o cualquier tarea concreta sobre archivos PHP. NO usar para diseño previo ni para discusiones de arquitectura.
---

# Skill: Ejecutar Backend (DDE Fase 3)

Trabajás en la fase **Ejecutar** del proyecto SANA. Acá se codea contra lo diseñado. El objetivo es minimizar el contexto a lo estrictamente necesario para la tarea — todo lo demás es ruido.

## Qué leer

Cargar **solo lo siguiente**, en orden, y solo lo que aplique a la tarea:

1. `CLAUDE.md` raíz — siempre.
2. **ADR(s) relevantes** a la tarea — leer en `docs/01-disenar/adr/`. Si la tarea afecta auth, leé el ADR de auth, no todos.
3. **Flujo de la feature** que estás tocando — `docs/01-disenar/flujos/<feature>.md`.
4. **Sección del data-model** relevante — solo las entidades involucradas.
5. **Código del módulo afectado** — controller, service, modelo, request, tests. No otros módulos.
6. **Skills especializadas** según la tarea: `auth-sanctum-spatie` si tocás auth, `testing-laravel` si vas a escribir tests, etc.

## Qué NO leer

- `docs/00-descubrir/` — el descubrimiento ya pasó por el diseño. Si necesitás volver al brief, parate: probablemente falta un ADR.
- Otros módulos del código no relacionados con la tarea.
- Migraciones viejas que no afectan la tarea actual.
- ADRs no relacionados con el módulo tocado.

## Procedimiento

**1. Confirmar que existe diseño previo.**

Antes de escribir una línea, verificá:
- ¿La feature está en `docs/01-disenar/flujos/`? Si no, **frená y volvé a fase Diseñar**.
- ¿Las entidades están en `data-model.md`? Si no, modelalas primero.
- ¿Hay un ADR para las decisiones técnicas que vas a tomar? Si la decisión es "rutina" no hace falta; si es "es la primera vez que hacemos algo así en este repo", sí.

Codear sin diseño previo es deuda garantizada.

**2. Seguir las convenciones del repo.**

- **Controllers** en `app/Http/Controllers/Api/<BoundedContext>/`. Skinny: validación con FormRequest, delegación al service.
- **Services** en `app/Services/<BoundedContext>/<Entity>Service.php`. La lógica de negocio vive acá, no en controllers ni modelos.
- **Models** en `app/Models/`. Eloquent. Las relaciones y scopes acá; nada de lógica de negocio compleja.
- **Requests** en `app/Http/Requests/<Action><Entity>Request.php`. Toda validación de entrada.
- **Resources** en `app/Http/Resources/<Entity>Resource.php`. Toda forma de salida JSON.
- **Migraciones** con `php artisan make:migration` siempre. Nombre descriptivo (`create_manifests_table`, `add_status_to_manifests`).

**3. Patrón estándar de un endpoint.**

```
Request → Controller (validación + auth + extracción de input)
       → Service (lógica de negocio, transacciones, side effects)
       → Resource (forma de salida)
       → Response
```

Auth en la ruta (middleware `auth:sanctum` + `permission:...`), nunca en el service.

**4. Tests cuando importa.**

No todos los métodos necesitan tests, pero sí:
- Endpoints que cambian estado del sistema.
- Lógica de negocio en services (especialmente reglas de transición de estado).
- Validaciones custom.
- Bugfixes (test que reproduce el bug, después el fix).

Detalle en skill `testing-laravel`.

**5. Auditoría y soft-delete.**

Entidades sensibles (manifiesto, certificado, transacción) usan `owen-it/laravel-auditing`. Soft-delete por default en entidades de dominio; hard-delete solo en tablas pivot o auxiliares.

## Acciones típicas

| Pedido del usuario | Output esperado |
|---|---|
| "Creá el endpoint para listar manifiestos" | Migration (si falta) + Model + Service + Controller + Request + Resource + ruta + test feature |
| "Agregá un campo `weight` a Manifest" | Migration nueva + actualizar Model + actualizar Resource + actualizar Request + test |
| "Fixeá este bug en el cálculo de fecha" | Test que reproduce el bug → fix → verificar test verde |
| "Agregá el permiso `manifest.approve`" | Seeder de Spatie + uso en ruta + composable en front (separado) |

## Convenciones específicas

**Multi-tenant.** Todo modelo de dominio tiene `operator_id` y un global scope que filtra por el operador activo (resuelto en el middleware `ResolveOperator`). Detalle en `auth-sanctum-spatie`.

**Códigos de error.** Respuestas de error siempre con `code` (slug, ej. `manifest.invalid_state`) y `message` (humano). El front consume el `code` para lógica, el `message` para UI.

**Transacciones.** Toda operación que toca más de una tabla va en `DB::transaction()`. Sin excepción.

**Jobs.** Operaciones que pueden esperar (envío de mails, generación de PDFs, exportaciones) van a la cola con `dispatch()`. Driver `database` por simplicidad en MVP.

## Qué evitar

- Eloquent en controllers — siempre via service.
- Lógica de auth dentro de services — auth se resuelve en la ruta / middleware.
- `findOrFail` sin manejar la 404 — usar `Model::find()` y devolver respuesta apropiada.
- Mass-assignment sin `$fillable` definido en el modelo.
- Hardcodear strings de permisos en código — usar constantes en `app/Auth/Permissions.php`.
- Migraciones que renombran o droppean columnas sin un ADR — afecta downtime de deploy.

## Tono y formato

Sin emojis. Comentarios en código solo cuando explican el *por qué*, nunca el *qué*. Nombres de variables y métodos en inglés; comentarios y mensajes de error en español si son user-facing.

Si la tarea es ambigua, preguntar antes de codear. Una pregunta clara ahorra una hora de refactor.
