<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActiveBuddyMembership extends Model
{
    protected $table = 'active_buddy_memberships';

    protected $primaryKey = 'enrollment_id';

    public $incrementing = false;

    protected $keyType = 'int';

    public const UPDATED_AT = null;

    protected $fillable = [
        'enrollment_id',
        'program_run_id',
        'buddy_pair_id',
        'member_slot',
    ];

    protected function casts(): array
    {
        return [
            'enrollment_id' => 'integer',
            'program_run_id' => 'integer',
            'buddy_pair_id' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(BootcampEnrollment::class, 'enrollment_id');
    }

    public function programRun(): BelongsTo
    {
        return $this->belongsTo(ProgramRun::class, 'program_run_id');
    }

    public function buddyPair(): BelongsTo
    {
        return $this->belongsTo(BuddyPair::class, 'buddy_pair_id');
    }
}
