<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Support\Permisos;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Un usuario es administrador de su propia cuenta (id_cuenta = null) o colaborador de la cuenta de otro (id_cuenta = id del admin).
 */
class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'apellido_paterno',
        'apellido_materno',
        'password',
        'estado',
        'telefono',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'token_invitacion',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'invitacion_expira' => 'datetime',
    ];

    public function rol(): BelongsTo
    {
        return $this->belongsTo(Rol::class, 'id_rol');
    }

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_cuenta');
    }

    // Dispositivos asignados a un colaborador (el admin no usa esta relación: ve todos los de su cuenta).
    // Dispositivos de los que es dueño (admin de cuenta).
    public function dispositivos(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Dispositivos::class, 'id_usuario');
    }

    // Colaboradores de su cuenta (si es admin).
    public function colaboradores(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(User::class, 'id_cuenta');
    }

    // Agentes de IA asignados a su cuenta (si es admin).
    public function agentes(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(AgenteCuenta::class, 'id_cuenta');
    }

    public function dispositivosAsignados(): BelongsToMany
    {
        return $this->belongsToMany(Dispositivos::class, 'dispositivo_usuario', 'id_usuario', 'id_dispositivo')->withTimestamps();
    }

    public function esAdmin(): bool
    {
        return $this->id_cuenta === null;
    }

    // Dueño de la plataforma: ve el panel /super (uso general, canales, WABA). También es admin de su propia cuenta.
    public function esSuperAdmin(): bool
    {
        return (bool) $this->es_super_admin;
    }

    // El super admin se crea con un correo provisional: en su primer ingreso registra el real para recibir el OTP.
    public const DOMINIO_PROVISIONAL = '@superadmin.local';

    public function necesitaCorreo(): bool
    {
        return str_ends_with((string) $this->email, self::DOMINIO_PROVISIONAL);
    }

    // Id del administrador de la cuenta a la que pertenece (el propio, si es admin).
    public function cuentaId(): int
    {
        return $this->id_cuenta ?? $this->id;
    }

    public function activo(): bool
    {
        return ($this->estado ?? 'A') === 'A';
    }

    public function invitacionPendiente(): bool
    {
        return $this->token_invitacion !== null;
    }

    public function tienePermiso(string $permiso): bool
    {
        if ($this->esAdmin() || in_array($permiso, Permisos::BASE, true)) {
            return true;
        }
        // El coordinador de entrada ve la cola y deriva casos aunque su área no lo tenga.
        if (in_array($permiso, Permisos::COORDINADOR, true) && $this->esCoordinador()) {
            return true;
        }

        return in_array($permiso, $this->rol?->permisos ?? [], true);
    }

    /** @return string[] */
    public function permisos(): array
    {
        if ($this->esAdmin()) {
            return [...Permisos::BASE, ...Permisos::claves()];
        }
        $propios = $this->rol?->permisos ?? [];
        if ($this->esCoordinador()) {
            $propios = [...$propios, ...Permisos::COORDINADOR];
        }

        return [...Permisos::BASE, ...array_values(array_intersect(Permisos::claves(), $propios))];
    }

    private ?bool $coordinador = null;

    /** Coordinador de entrada de su cuenta (crm_ajustes.id_coordinador): recibe los casos nuevos y los deriva. */
    public function esCoordinador(): bool
    {
        return $this->coordinador ??= \App\Models\CrmAjuste::where('id_cuenta', $this->cuentaId())->where('id_coordinador', $this->id)->exists();
    }

    /**
     * Dispositivos que puede usar: el admin, todos los de su cuenta; un colaborador, solo los asignados.
     */
    public function dispositivosPermitidos(): Builder
    {
        if ($this->esAdmin()) {
            return Dispositivos::where('id_usuario', $this->id);
        }

        return Dispositivos::where('id_usuario', $this->id_cuenta)
            ->whereIn('id', $this->dispositivosAsignados()->select('dispositivos.id'));
    }

    // Usuarios de la cuenta (admin + colaboradores).
    public function scopeDeCuenta(Builder $query, int $cuentaId): Builder
    {
        return $query->where(fn ($q) => $q->where('id', $cuentaId)->orWhere('id_cuenta', $cuentaId));
    }

    public function nombreCompleto(): string
    {
        return trim($this->name.' '.($this->apellido_paterno ?? ''));
    }
}
