# Documentación SANA

Esta carpeta sigue la metodología **DDE — Descubrir / Diseñar / Ejecutar**. Cada fase tiene su carpeta y su rol en el flujo de trabajo.

## Estructura

```
docs/
├── 00-descubrir/   # Qué problema resolvemos. Por qué.
├── 01-disenar/     # Cómo lo resolvemos. Decisiones técnicas.
└── 02-ejecutar/    # Cómo se operan los entregables ya construidos.
```

## Reglas de uso

- **Cada fase es input de la siguiente.** Diseñar no contradice Descubrir; Ejecutar no contradice Diseñar.
- **Si descubrís algo nuevo durante Diseñar o Ejecutar**, volvés y actualizás `00-descubrir/`. No lo dejes solo en tu cabeza ni en un Slack.
- **Los archivos versionados son los que importan.** Discusiones en Slack o Jira son input, no fuente de verdad.

## Por dónde empezar

Si llegás nuevo al proyecto, leer en este orden:

1. `00-descubrir/brief.md` — qué es SANA en una página.
2. `00-descubrir/glosario.md` — vocabulario.
3. `00-descubrir/supuestos.md` — qué estamos asumiendo (y por qué).
4. `00-descubrir/preguntas-abiertas.md` — qué falta saber.
5. `01-disenar/adr/README.md` — índice de decisiones técnicas.

Después depende de qué vayas a hacer:

- **Trabajar en negocio / producto:** ver `00-descubrir/` completo.
- **Trabajar en arquitectura / modelo de datos:** ver `01-disenar/adr/` y `01-disenar/data-model.md`.
- **Trabajar en código:** ver el ADR + flujo de la feature en `01-disenar/flujos/`.
- **Operar producción:** ver `02-ejecutar/runbook.md` y `02-ejecutar/deploy.md`.

## Skills relacionadas

Las skills en `.claude/skills/` orquestan el uso de estos docs para la IA:

- `descubrir` carga `00-descubrir/`.
- `disenar` carga `00-descubrir/` (parcial) + `01-disenar/`.
- `ejecutar-back` / `ejecutar-front` carga ADRs específicos + flujos + código.

Esto evita que la IA cargue toda la documentación cada vez que se pide una tarea pequeña.
