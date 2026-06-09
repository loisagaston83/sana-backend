<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Fallo de dominio al asignar un rol (ADR-0028). Transporta el `errorCode` y el status
 * HTTP; el Handler (bootstrap/app.php) lo traduce al envelope { code, message }.
 */
class RoleAssignmentException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        public readonly int $status,
        string $message,
    ) {
        parent::__construct($message);
    }

    /** Rol fuera de la lista blanca (Administrativo, super-admin o inexistente). */
    public static function notAssignable(string $role): self
    {
        return new self('role_not_assignable', 422, "El rol '{$role}' no puede asignarse desde este módulo.");
    }

    /** Un usuario no puede cambiar su propio rol (anti-auto-modificación). */
    public static function selfModification(): self
    {
        return new self('cannot_modify_self', 422, 'No podés cambiar tu propio rol.');
    }

    /** El usuario objetivo no es miembro activo del operador activo. */
    public static function targetNotInOperator(): self
    {
        return new self('operator_access_denied', 403, 'El usuario no pertenece al operador activo.');
    }
}
