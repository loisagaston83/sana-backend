# Flujos por feature

Un archivo por feature, con el flujo punta a punta: casos de uso, pasos, endpoints, estados, reglas de negocio.

## Convención de nombres

`<feature-kebab>.md`. Ejemplos:

- `manifest-creacion.md`
- `manifest-aprobacion.md`
- `usuarios-onboarding.md`

## Estructura sugerida

```markdown
# Flujo: <nombre>

## Contexto
Por qué existe este flujo. Link al ADR relevante si aplica.

## Actores
Quién dispara el flujo, quién participa, quién consume el resultado.

## Pasos
1. Usuario hace X
2. Sistema valida Y
3. ...

## Endpoints involucrados
| Método | Path | Permiso | Notas |
|---|---|---|---|

## Estados y transiciones
Si la feature involucra workflow, diagrama o lista.

## Reglas de negocio
Invariantes, validaciones críticas, side effects.

## Casos especiales / errores
Qué pasa si X falla. Cómo se manifiesta al usuario.
```

A medida que se diseñen features, agregar archivos acá.
