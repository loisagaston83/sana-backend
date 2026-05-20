# ADR-0010: Base de datos local en MariaDB compatible con MySQL 8

- **Estado:** Aceptada
- **Fecha:** 2026-05-20
- **Decisores:** Tech Lead (Gastón Loisa)

## Contexto

La constitución Art. I declara que el motor de base de datos del proyecto
es MySQL 8. El entorno local de desarrollo del dev está montado sobre
WampServer, que provee MariaDB 11.3.2 en el puerto 3307 (no el 3306
default de MySQL).

MariaDB se origina como fork de MySQL y mantiene compatibilidad de wire
protocol y SQL al ~99% para usos típicos de Laravel (Eloquent, query
builder, migrations). Pedirle al dev que reemplace MariaDB por MySQL 8 en
su entorno local implica reinstalar stack sin beneficio funcional para el
MVP.

## Decisión

Aceptar MariaDB 11.3+ como motor de base de datos en desarrollo local.
Usar `DB_CONNECTION=mysql` (no `mariadb`) en el `.env.example`,
manteniendo el driver MySQL legacy de Laravel por compatibilidad amplia y
porque funciona transparentemente contra MariaDB.

El motor de base de datos de producción no se define en este ADR —
depende de la decisión de hosting que está pendiente de P2 del Artículo 9
(cliente firmante del contrato) y de un futuro ADR específico de
infraestructura.

## Consecuencias

Positivas:

- El entorno local del dev funciona out-of-the-box con la instalación
  estándar de WampServer en Windows (que provee MariaDB por default).
- `DB_CONNECTION=mysql` funciona transparentemente contra MariaDB 11.3+,
  sin requerir cambios de código entre dev local y futuro entorno de
  producción.
- Migraciones de Laravel, Eloquent, query builder y schema builder operan
  idénticamente.

Riesgos a vigilar:

- Funciones JSON específicas: MariaDB implementa `JSON_VALUE`,
  `JSON_EXTRACT` con diferencias sutiles respecto de MySQL 8. Cualquier
  query que use JSON functions debe testearse contra ambos motores antes
  de mergear.
- Motor de storage por default: MariaDB puede usar Aria en algunas
  versiones; MySQL usa InnoDB. Para SANA debe forzarse InnoDB
  explícitamente en las migraciones
  (`DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ENGINE=InnoDB`).
- Comportamiento de `ON DUPLICATE KEY UPDATE`: puede diferir en edge
  cases. Si SANA usa upserts en algún punto, testear explícitamente.
- `SEQUENCE` objects: MariaDB los soporta como tipo de schema; MySQL no.
  No usarlos en migraciones.

Acciones:

- Cuando exista CI/CD (pendiente), configurar el pipeline para correr
  tests contra MySQL 8 además de MariaDB local. Esto detecta divergencias
  tempranas.
- En `docs/02-ejecutar/runbook.md` documentar el setup de WampServer +
  MariaDB local: instalación, configuración de puerto 3307, creación
  de la DB sana, usuario y permisos. Esta acción tiene como deadline
  el cierre de SANA-1 (primer flujo que requiere DB funcional).

## Referencias

- ADR-0001 (stack tecnológico)
- CLAUDE.md líneas 102-109 (variables de entorno esenciales)
- Sesión de trabajo Gastón + Claude, 2026-05-20
