<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Auth\Permissions;
use App\Models\Concerns\HasUuid;
use App\Notifications\PasswordResetNotification;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\Permission\PermissionRegistrar;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements Auditable
{
    /**
     * Rol GLOBAL que concede todos los permisos (Ciclo 2, decisión B). team_id =
     * null en la tabla roles; la verificación es team-independiente (ver
     * isGlobalSuperAdmin()). El Gate::before de AppServiceProvider lo consume.
     */
    private const SUPER_ADMIN_ROLE = 'super-admin';

    use AuditableTrait;

    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    use HasRoles;
    use HasUuid;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'locked_until' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Tag de scope del audit trail. User es entidad global (ADR-0017): su tag
     * es su PROPIO id, no un operator_id (no tiene; pertenece a N operadores).
     * Método de clase: gana sobre el generateTags() del trait de owen-it sin
     * necesidad de insteadof.
     */
    public function generateTags(): array
    {
        return [(string) $this->id];
    }

    /**
     * ¿El usuario tiene el rol GLOBAL super-admin? Consulta team-independiente:
     * se desactiva temporalmente el scoping por team de Spatie (mismo patrón que
     * el propio paquete usa internamente) para que el match por nombre del rol no
     * dependa del team context activo ni del team_id del pivot de asignación.
     */
    public function isGlobalSuperAdmin(): bool
    {
        $registrar = app(PermissionRegistrar::class);
        $teamsEnabled = $registrar->teams;
        $registrar->teams = false;

        try {
            return $this->roles()
                ->where('name', self::SUPER_ADMIN_ROLE)
                ->exists();
        } finally {
            $registrar->teams = $teamsEnabled;
        }
    }

    /**
     * Nombres de permisos EFECTIVOS del usuario. Super-admin global: el catálogo
     * completo (no tiene permisos asignados; concede todo vía Gate::before). Resto:
     * los permisos del team activo (ya scopeado por el middleware resolve.operator).
     */
    public function effectivePermissionNames(): array
    {
        if ($this->isGlobalSuperAdmin()) {
            return Permissions::all();
        }

        return $this->getAllPermissions()->pluck('name')->all();
    }

    /**
     * Nombres de roles EFECTIVOS del usuario. Super-admin global: ['super-admin']
     * (su rol es team-independiente). Resto: los roles del team activo.
     */
    public function effectiveRoleNames(): array
    {
        if ($this->isGlobalSuperAdmin()) {
            return ['super-admin'];
        }

        return $this->getRoleNames()->all();
    }

    /**
     * Operadores a los que el usuario pertenece con membresía ACTIVA (ADR-0017 D2).
     * Para todas (activas + revocadas) usar allOperators().
     */
    public function operators(): BelongsToMany
    {
        return $this->belongsToMany(Operator::class, 'operator_user')
            ->withPivot('status', 'joined_at')
            ->withTimestamps()
            ->wherePivot('status', 'active');
    }

    /**
     * Todas las membresías del usuario (activas + revocadas), sin filtrar por status.
     */
    public function allOperators(): BelongsToMany
    {
        return $this->belongsToMany(Operator::class, 'operator_user')
            ->withPivot('status', 'joined_at')
            ->withTimestamps();
    }

    /**
     * Generadores que este usuario representa en el portal (SANA-9). Vacío salvo para
     * usuarios con rol Generador. El global scope de Generator aísla por operador activo,
     * así que en request context devuelve solo los generadores del operador en curso.
     */
    public function generators(): BelongsToMany
    {
        return $this->belongsToMany(Generator::class, 'generator_user')->withTimestamps();
    }

    /**
     * Tokens de activación de cuenta (1:N, data-model NC-7). Single-use y
     * renovables: el user acumula tokens históricos (el actual + los invalidados).
     */
    public function activationTokens(): HasMany
    {
        return $this->hasMany(UserActivationToken::class);
    }

    /**
     * Override del broker de password: dispara la notification PROPIA del proyecto
     * (link al SPA) en vez del default `ResetPassword` de Laravel (T04-C).
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new PasswordResetNotification($token));
    }
}
