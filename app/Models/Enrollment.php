<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Enrollment extends Model
{
    protected $guarded = ['*'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'enrolled_at' => 'immutable_datetime',
            'started_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @param Builder<Enrollment> $query */
    public function scopeEnrolledBetween(Builder $query, DateTimeInterface $start, DateTimeInterface $end): Builder
    {
        return $query->whereBetween('enrollments.enrolled_at', [
            $start->format($this->getDateFormat()),
            $end->format($this->getDateFormat()),
        ]);
    }

    public function markStarted(): void
    {
        if ($this->started_at === null) {
            $this->newQuery()->whereKey($this)->whereNull('started_at')->update([
                'started_at' => now()->format($this->getDateFormat()),
            ]);
        }
    }

    public function learner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_id', 'id');
    }

    public function grant(): HasOne
    {
        return $this->hasOne(EnrollmentGrant::class, 'enrollment_id', 'id');
    }

    public function progress(): HasMany
    {
        return $this->hasMany(LessonProgress::class, 'enrollment_id', 'id');
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class, 'enrollment_id', 'id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'enrollment_id', 'id');
    }
}
