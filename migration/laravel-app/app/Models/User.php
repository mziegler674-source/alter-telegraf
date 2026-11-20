<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Verwaltungskonto (Quelle: public.user). Einziges Anmeldekonto der
 * Anwendung; hotel.hotelUser wird in der Quelle nicht verwendet.
 *
 * Rollen: admin, employee. Eine unbekannte Rolle gilt als nicht berechtigt.
 *
 * password_hash und role sind NICHT massenzuweisbar. Beides wird nur ueber
 * "php artisan admin:create" gesetzt.
 */
class User extends Authenticatable
{
    use HasFactory;

    public const ROLE_ADMIN = 'admin';

    public const ROLE_EMPLOYEE = 'employee';

    /** Rollen, die es im System gibt (lib/admin-api.ts: ROLES). */
    public const ROLES = [self::ROLE_ADMIN, self::ROLE_EMPLOYEE];

    public const UPDATED_AT = null;

    protected $fillable = ['email'];

    protected $hidden = ['password_hash'];

    /** Die Quelle kennt kein "angemeldet bleiben". */
    protected $rememberTokenName = '';

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
        ];
    }

    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true) && in_array($this->role, self::ROLES, true);
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(self::ROLE_ADMIN);
    }
}
