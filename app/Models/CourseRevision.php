<?php

namespace App\Models;

use Database\Factories\CourseRevisionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CourseRevision extends Model
{
    /** @use HasFactory<CourseRevisionFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected $hidden = [
        'content_snapshot',
    ];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'version_no' => 'integer',
            'source_edit_version' => 'integer',
            'content_snapshot' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function scopeGrantedTo(Builder $query, User $viewer): Builder
    {
        return $query->whereHas('course', fn (Builder $courses): Builder => $courses
            ->whereNull('blocked_at')->whereIn('status', ['published', 'unpublished']))
            ->whereHas('grants', fn (Builder $grants): Builder => $grants->whereNull('revoked_at')
                ->whereHas('enrollment', fn (Builder $enrollments): Builder => $enrollments
                    ->where('user_id', $viewer->id)->whereColumn('course_id', 'course_revisions.course_id')));
    }

    public function canPreview(User $viewer): bool
    {
        return $viewer->hasPermission('panel.admin') && $this->course && $viewer->can('view', $this->course)
            && $this->submission()->where('course_id', $this->course_id)->whereIn('status', ['pending', 'approved'])->exists();
    }

    public function publishedCourse(): HasOne
    {
        return $this->hasOne(Course::class, 'published_revision_id', 'id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_id', 'id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id', 'id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }

    public function submission(): HasOne
    {
        return $this->hasOne(CourseSubmission::class, 'revision_id', 'id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'purchased_revision_id', 'id');
    }

    public function grants(): HasMany
    {
        return $this->hasMany(EnrollmentGrant::class, 'granted_revision_id', 'id');
    }

    public function lastSeenProgress(): HasMany
    {
        return $this->hasMany(LessonProgress::class, 'last_revision_id', 'id');
    }

    public function completedProgress(): HasMany
    {
        return $this->hasMany(LessonProgress::class, 'completed_revision_id', 'id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'revision_id', 'id');
    }
}
