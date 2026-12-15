<?php

namespace App\Models;

use Database\Factories\CourseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Course extends Model
{
    /** @use HasFactory<CourseFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = [
        'instructor_id',
        'category_id',
        'title',
        'slug',
        'short_description',
        'description',
        'objectives',
        'prerequisites',
        'level',
        'price',
        'sale_price',
        'currency',
        'thumbnail',
    ];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'sale_price' => 'decimal:2',
            'content_version' => 'integer',
            'published_at' => 'immutable_datetime',
            'blocked_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    protected function effectivePrice(): Attribute
    {
        return Attribute::make(
            get: fn (): string => $this->sale_price ?? $this->price,
        );
    }

    public function isPubliclyAvailable(): bool
    {
        return ! $this->trashed()
            && $this->status === 'published'
            && $this->published_revision_id !== null
            && $this->blocked_at === null;
    }

    public function isFree(): bool
    {
        return (int) $this->effective_price === 0
            && (int) $this->price === 0
            && $this->sale_price === null;
    }

    public static function formatVnd(?string $amount): string
    {
        if ($amount === null) {
            return '';
        }

        $integerPart = explode('.', trim($amount))[0];

        if ($integerPart === '' || $integerPart === '0') {
            return 'Miễn phí';
        }

        $formatted = (string) preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $integerPart);

        return $formatted.' ₫';
    }

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id', 'id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id', 'id');
    }

    public function blockedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_by', 'id');
    }

    public function publishedRevision(): BelongsTo
    {
        return $this->belongsTo(CourseRevision::class, 'published_revision_id', 'id');
    }

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class, 'course_id', 'id');
    }

    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class, 'course_id', 'id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(CourseRevision::class, 'course_id', 'id');
    }

    /**
     * @return HasMany<CourseSubmission, $this>
     */
    public function submissions(): HasMany
    {
        return $this->hasMany(CourseSubmission::class, 'course_id', 'id');
    }

    /**
     * @return HasOne<CourseSubmission, $this>
     */
    public function latestSubmission(): HasOne
    {
        return $this->hasOne(CourseSubmission::class, 'course_id', 'id')
            ->ofMany(['id' => 'max'], static function (Builder $query): void {
                $query->whereHas('course', fn (Builder $course): Builder => $course
                    ->whereColumn('courses.instructor_id', 'course_submissions.submitted_by'));
            });
    }

    /**
     * @return HasOne<CourseSubmission, $this>
     */
    public function pendingSubmission(): HasOne
    {
        return $this->hasOne(CourseSubmission::class, 'course_id', 'id')
            ->ofMany(['id' => 'max'], function ($query): void {
                $query->where('status', 'pending');
            });
    }

    public function hasPendingSubmission(): bool
    {
        if ($this->relationLoaded('pendingSubmission')) {
            return $this->pendingSubmission !== null;
        }

        return $this->submissions()->where('status', 'pending')->exists();
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'course_id', 'id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'course_id', 'id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'course_id', 'id');
    }
}
