<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;

    protected $table = 'users';

    protected $hidden = ['password', 'remember_token'];

    protected $fillable = [
        'name',
        'email',
        'email_normalized',
        'password',
        'role',
        'staff_responsibilities',
        'telegram_chat_id',
        'is_active',
        'deactivated_at',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $user): void {
            if (is_string($user->email)) {
                $user->email = trim($user->email);
                $user->email_normalized = mb_strtolower($user->email);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'staff_responsibilities' => 'array',
            'telegram_chat_id' => 'integer',
            'is_active' => 'boolean',
            'deactivated_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'password' => 'hashed',
        ];
    }

    public function isAdmin(): bool
    {
        return in_array($this->role, ['admin', 'super_admin'], true);
    }

    public function isStaff(): bool
    {
        return $this->isAdmin() || $this->role === 'staff';
    }

    public function hasStaffResponsibility(string $responsibility): bool
    {
        return $this->role === 'staff' && in_array($responsibility, $this->staff_responsibilities ?? [], true);
    }

    public function mentoredRuns(): BelongsToMany
    {
        return $this->belongsToMany(ProgramRun::class, 'mentor_program_run');
    }

    public function canMentorRun(int $runId): bool
    {
        return $this->hasStaffResponsibility('mentor') && $this->mentoredRuns()->whereKey($runId)->exists();
    }

    public function isSuperAdmin(): bool
    {
        return $this->isAdmin();
    }

    public function isStudent(): bool
    {
        return $this->role === 'student';
    }

    /**
     * @param  string|array<int, string>  $roles
     */
    public function hasRole(string|array $roles): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        if (is_array($roles)) {
            return in_array($this->role, $roles, true);
        }

        return $this->role === $roles;
    }

    public function student(): HasOne
    {
        return $this->hasOne(Student::class, 'user_id');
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
