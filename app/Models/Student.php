<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Student extends Model
{
    protected $table = 'students';

    // Use only validated, authorized data; never pass request()->all().
    protected $fillable = [
        'user_id',
        'full_name',
        'email_normalized',
        'email',
        'email_verified_at',
        'phone',
        'telegram_chat_id',
        'telegram_username_cached',
        'telegram_linked_at',
        'github_url',
        'linkedin_url',
        'is_bot_blocked',
    ];


    protected static function booted(): void
    {
        static::saving(function (self $student): void {
            if (is_string($student->email)) {
                $student->email = trim($student->email);
                $student->email_normalized = mb_strtolower($student->email);
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'email_verified_at' => 'immutable_datetime',
            'telegram_chat_id' => 'integer',
            'telegram_linked_at' => 'immutable_datetime',
            'is_bot_blocked' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class, 'student_id');
    }

    public function accessTokens(): HasMany
    {
        return $this->hasMany(AccessToken::class, 'student_id');
    }
}
