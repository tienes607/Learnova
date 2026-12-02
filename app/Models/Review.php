<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

class Review extends Model
{
    use SoftDeletes;

    /**
     * Moderation removal must update `status` and `deleted_at` together.
     */
    public function delete(): ?bool
    {
        throw new LogicException('Review deletion requires the approved moderation lifecycle.');
    }

    public function removeForViolation(): void
    {
        static::query()->whereKey($this->getKey())->update([
            'status' => 'deleted',
            'deleted_at' => now(),
        ]);
        $this->refresh();
    }

    public function restore(): bool
    {
        throw new LogicException('Review restoration requires the approved moderation lifecycle.');
    }

    public function forceDelete(): ?bool
    {
        throw new LogicException('Review history must be retained.');
    }

    protected $fillable = [
        'rating',
        'comment',
    ];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'deleted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('status'), 'published');
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class, 'enrollment_id', 'id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(ReviewReport::class, 'review_id', 'id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'review_id', 'id');
    }
}
