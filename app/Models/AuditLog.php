<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected $hidden = [
        'before_data',
        'after_data',
        'evidence_key',
    ];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'before_data' => 'array',
            'after_data' => 'array',
            'occurred_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id', 'id');
    }

    public function subjectUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_user_id', 'id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id', 'id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_id', 'id');
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(CourseRevision::class, 'revision_id', 'id');
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(CourseSubmission::class, 'submission_id', 'id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id', 'id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id', 'id');
    }

    public function notification(): BelongsTo
    {
        return $this->belongsTo(PaymentNotification::class, 'notification_id', 'id');
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class, 'enrollment_id', 'id');
    }

    public function grant(): BelongsTo
    {
        return $this->belongsTo(EnrollmentGrant::class, 'grant_id', 'id');
    }

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class, 'lesson_id', 'id');
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(Review::class, 'review_id', 'id');
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(ReviewReport::class, 'report_id', 'id');
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(RevenuePolicy::class, 'policy_id', 'id');
    }

    public function allocation(): BelongsTo
    {
        return $this->belongsTo(RevenueAllocation::class, 'allocation_id', 'id');
    }

    public function adjustment(): BelongsTo
    {
        return $this->belongsTo(FinancialAdjustment::class, 'adjustment_id', 'id');
    }

    public function payout(): BelongsTo
    {
        return $this->belongsTo(Payout::class, 'payout_id', 'id');
    }
}
