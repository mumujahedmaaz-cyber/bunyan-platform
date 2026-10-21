<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    protected $table = 'users';

    protected $hidden = ['password', 'remember_token'];

    // Use only validated, authorized data; never pass request()->all().
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'telegram_chat_id',
        'is_active',
        'deactivated_at',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'telegram_chat_id' => 'integer',
            'is_active' => 'boolean',
            'deactivated_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'password' => 'hashed',
        ];
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    /**
     * @param  string|array<int, string>  $roles
     */
    public function hasRole(string|array $roles): bool
    {
        if (is_array($roles)) {
            return in_array($this->role, $roles, true);
        }

        return $this->role === $roles;
    }

    public function programs(): HasMany
    {
        return $this->hasMany(Program::class, 'created_by');
    }

    public function formVersions(): HasMany
    {
        return $this->hasMany(ProgramFormVersion::class, 'created_by');
    }

    public function reviewedApplications(): HasMany
    {
        return $this->hasMany(Application::class, 'reviewed_by');
    }

    public function attendanceConfirmedApplications(): HasMany
    {
        return $this->hasMany(Application::class, 'attendance_confirmed_by');
    }

    public function revokedTokens(): HasMany
    {
        return $this->hasMany(AccessToken::class, 'revoked_by');
    }
}
