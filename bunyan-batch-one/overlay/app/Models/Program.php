<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Program extends Model
{
    protected $table = 'programs';

    // Use only validated, authorized data; never pass request()->all().
    protected $fillable = [
        'type',
        'slug',
        'title',
        'short_description',
        'full_content',
        'cover_image_path',
        'is_published_on_catalog',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'is_published_on_catalog' => 'boolean',
            'created_by' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function runs(): HasMany
    {
        return $this->hasMany(ProgramRun::class, 'program_id');
    }
}
