<?php

namespace App\Auth;

/**
 * Catálogo de nombres de rol (espejo de RoleSeeder). Fuente única para las reglas que
 * dependen de la identidad del rol — en particular la lista blanca de roles asignables
 * por el Administrativo (ADR-0028). Los nombres son etiquetas: la autorización sigue
 * siendo por permiso, nunca por rol (constitución / ADR-0002).
 */
final class Roles
{
    const ADMINISTRATIVO = 'Administrativo';

    const RECOLECTOR = 'Recolector';

    const OPERADOR = 'Operador';

    const GERENCIA = 'Gerencia';

    const GENERADOR = 'Generador';

    const SUPER_ADMIN = 'super-admin';

    /**
     * Roles que un Administrativo puede asignar a usuarios de su operador (ADR-0028).
     * Excluye Administrativo (lo otorga super-admin/seed) y super-admin (global/técnico,
     * ADR-0019/0020). Al sumar un rol nuevo al catálogo hay que decidir si entra acá.
     *
     * @var list<string>
     */
    const ASSIGNABLE_BY_ADMIN = [
        self::RECOLECTOR,
        self::OPERADOR,
        self::GERENCIA,
        self::GENERADOR,
    ];
}
