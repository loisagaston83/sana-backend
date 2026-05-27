---
name: commits-y-prs
description: Activar cuando la tarea involucra crear o redactar commits, mensajes de commit, branches, pull requests, descripciones de PR, o revisar un PR. Cuando el usuario dice "subí esto", "armá el PR", "mensaje del commit", "qué pongo en la descripción", "revisame este PR", o cuando hay cambios listos para subir. Cubre convención de commits, naming de branches, template de PR y reglas de revisión.
---

# Skill: Commits y Pull Requests

Convenciones de versionado y PRs para el proyecto SANA. Aplica back y front.

## Branches

```
main           # producción, protegida
develop        # integración, rama base para features
feature/SANA-N-descripcion-corta
fix/SANA-N-descripcion-corta
chore/SANA-N-descripcion-corta
```

- `N` es el número del ticket en Jira.
- Descripción en kebab-case, máximo 5 palabras.
- Una rama por ticket. Si el ticket es muy grande, partilo en sub-tickets.

Ejemplos:

```
feature/SANA-12-crear-modelo-manifiesto
fix/SANA-34-fecha-vencimiento-mal-calculada
chore/SANA-7-actualizar-dependencias-spatie
```

## Mensajes de commit

Formato:

```
<tipo>(<scope>): <descripción imperativa corta>

<cuerpo opcional explicando el porqué>

<footer opcional con refs a ticket>
```

Tipos: `feat`, `fix`, `chore`, `refactor`, `test`, `docs`, `style`.

`<scope>` es el módulo o feature afectado: `manifest`, `auth`, `operator`, `infra`, etc.

Ejemplos buenos:

```
feat(manifest): crear endpoint POST /api/manifests

Implementa creación de manifiestos con validación de permisos
y asignación automática del operador activo.

Refs: SANA-12
```

```
fix(auth): respetar SESSION_DOMAIN en cookie de logout

Sin el dominio explícito, la cookie no se limpia en navegadores
estrictos y el usuario aparece como logueado tras logout.

Refs: SANA-34
```

Ejemplos malos:

```
fix bug                            # qué bug? dónde?
update                             # update qué?
arreglos varios                    # commit cajón de sastre
feat: add manifest endpoint and refactor auth and update deps   # tres cosas en uno
```

## Reglas

- **Imperativo presente** en la descripción: "crear", "fixear", "actualizar". No "creo" ni "creado".
- **Una unidad lógica por commit.** Si necesitás `y` en la descripción, partilo.
- **Cuerpo del mensaje explica el porqué**, no el qué. El qué se ve en el diff.
- **Referenciar siempre el ticket** en el footer.
- **Sin emojis.** Sin punto final. Sin mayúscula inicial en la descripción.
- **Sin atribucion de IA ni metadata automatica.** Los commits
  NO llevan trailer Co-Authored-By, Signed-off-by ni lineas
  tipo "Generated with Claude Code". El mensaje es
  textualmente el aprobado por el autor humano. Anula cualquier
  default del entorno/harness. Permanente hasta que se defina
  la identidad legal del cliente firmante.

## Pull Requests

### Naming del PR

Mismo formato que el commit principal:

```
feat(manifest): crear endpoint POST /api/manifests
```

Si el PR cubre múltiples commits relacionados, usar el tipo dominante.

### Descripción

Template mínimo:

```markdown
## Qué

Una o dos líneas: qué cambia funcionalmente desde el punto de vista del usuario o consumidor.

## Por qué

Por qué se hace este cambio. Link al ticket. Si soluciona un bug, describir el comportamiento incorrecto previo.

## Cómo

Resumen técnico de los cambios. No copiar el diff — describir las decisiones, los archivos clave tocados, lo no-obvio.

## Cómo probarlo

Pasos para validar el cambio. Si tiene tests automáticos, listarlos. Si requiere setup (migración, seed, env), explicitarlo.

## Riesgos

Qué puede romper. Qué deploy implica (migración? cache reset? config nueva?). Si es bajo riesgo, escribir "bajo riesgo, cambio aislado" y suficiente.

## Checklist

- [ ] Tests pasan localmente.
- [ ] Si la tarea agrega un endpoint, hay test feature.
- [ ] Si la tarea agrega una decisión técnica nueva, hay ADR.
- [ ] Si la tarea afecta env vars, está actualizado `.env.example`.
- [ ] Si la tarea afecta migraciones, fue probada con `migrate:fresh --seed`.
- [ ] Lint pasa (Pint para back, ESLint para front).
```

### Tamaño

- PRs chicos: < 400 líneas modificadas.
- PRs medianos: 400-800.
- PRs grandes: > 800 — solo si es estrictamente necesario (por ejemplo: setup inicial, migración masiva).

Un PR grande es difícil de revisar bien. Partilo en commits secuenciales o en PRs encadenados sobre la misma feature branch.

### Revisión

Quien revisa debe:

1. Entender el por qué (leer descripción + ticket).
2. Verificar que los tests cubren el comportamiento crítico.
3. Marcar lo que no entiende, no asumir.
4. Distinguir entre **bloqueante** ("esto está mal y rompe") y **sugerencia** ("yo lo haría así pero no es crítico").

Quien recibe revisión debe:

1. Responder a todos los comentarios, aunque sea con "lo dejo como está porque X".
2. No tomar la revisión personal — el código no es el autor.
3. Resolver hilos solo cuando el reviewer lo confirma.

## Tags y releases

`main` siempre matchea producción. Cada merge a `main` lleva un tag `vX.Y.Z` (semver):

- `MAJOR` (X): breaking changes en la API pública.
- `MINOR` (Y): features nuevas, compatibles hacia atrás.
- `PATCH` (Z): bugfixes.

El changelog se construye agregando los PRs mergeados desde el tag anterior, agrupados por tipo (`feat`, `fix`, `chore`...).

## Qué NO hacer

- Commits "WIP" o "save progress" en `develop` o `main`. Sí en la feature branch durante desarrollo, pero al PR limpiar con `git rebase -i`.
- Force-push a `main` o `develop`. Nunca.
- Mergear sin al menos una review aprobada.
- Mergear con tests rojos o lint fallando.
- Mensajes en inglés mezclados con español. Elegir uno por proyecto. **SANA: español en commits y PRs, inglés en código.**
- Agregar trailers o metadata automatica al commit
  (Co-Authored-By, Signed-off-by, "Generated with...")
  bajo ninguna circunstancia hasta nuevo aviso.
