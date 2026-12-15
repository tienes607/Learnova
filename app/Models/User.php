<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use Notifiable;
    use SoftDeletes;

    public const ROLE_STUDENT = 'student';

    public const ROLE_INSTRUCTOR = 'instructor';

    public const ROLE_ADMIN = 'admin';

    public const STATUS_ACTIVE = 'active';

    protected $fillable = [
        'name',
        'email',
        'password',
        'avatar',
        'phone',
        'bio',
        'experience',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'payout_contact_email',
        'payout_account',
        'pending_payout_account',
    ];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'payouts_blocked' => 'boolean',
            'payout_account' => 'encrypted:array',
            'pending_payout_account' => 'encrypted:array',
            'email_verified_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'password' => 'hashed',
        ];
    }

    protected function email(): Attribute
    {
        return Attribute::make(
            set: fn (string $value): string => mb_strtolower(trim($value)),
        );
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return match ($panel->getId()) {
            'admin' => $this->hasPermission('panel.admin'),
            'instructor' => $this->hasPermission('panel.instructor'),
            default => false,
        };
    }

    public function hasPermission(string $permission): bool
    {
        return $this->isActive() && DB::table('role_permissions')
            ->where('role', $this->role)
            ->where('permission', $permission)
            ->exists();
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isLocked(): bool
    {
        return $this->status === 'locked';
    }

    public function canEditCourses(): bool
    {
        return $this->hasPermission('courses.teach');
    }

    public function canReceivePayouts(): bool
    {
        return $this->hasPermission('payouts.receive') && ! $this->payouts_blocked;
    }

    public function taughtCourses(): HasMany
    {
        return $this->hasMany(Course::class, 'instructor_id', 'id');
    }

    /** @return HasManyThrough<Enrollment, Course, $this> */
    public function teachingEnrollments(): HasManyThrough
    {
        return $this->hasManyThrough(Enrollment::class, Course::class, 'instructor_id', 'course_id');
    }

    public function blockedCourses(): HasMany
    {
        return $this->hasMany(Course::class, 'blocked_by', 'id');
    }

    public function createdRevisions(): HasMany
    {
        return $this->hasMany(CourseRevision::class, 'created_by', 'id');
    }

    public function submittedCourseSubmissions(): HasMany
    {
        return $this->hasMany(CourseSubmission::class, 'submitted_by', 'id');
    }

    public function reviewedCourseSubmissions(): HasMany
    {
        return $this->hasMany(CourseSubmission::class, 'reviewed_by', 'id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'user_id', 'id');
    }

    public function soldOrders(): HasMany
    {
        return $this->hasMany(Order::class, 'instructor_id', 'id');
    }

    public function reconciledPayments(): HasMany
    {
        return $this->hasMany(Payment::class, 'reconciled_by', 'id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'user_id', 'id');
    }

    public function revokedGrants(): HasMany
    {
        return $this->hasMany(EnrollmentGrant::class, 'revoked_by', 'id');
    }

    public function reviewReports(): HasMany
    {
        return $this->hasMany(ReviewReport::class, 'user_id', 'id');
    }

    public function resolvedReviewReports(): HasMany
    {
        return $this->hasMany(ReviewReport::class, 'resolved_by', 'id');
    }

    public function approvedRevenuePolicies(): HasMany
    {
        return $this->hasMany(RevenuePolicy::class, 'approved_by', 'id');
    }

    public function revenueAllocations(): HasMany
    {
        return $this->hasMany(RevenueAllocation::class, 'instructor_id', 'id');
    }

    public function approvedAdjustments(): HasMany
    {
        return $this->hasMany(FinancialAdjustment::class, 'approved_by', 'id');
    }

    public function demoWallet(): HasOne
    {
        return $this->hasOne(DemoWallet::class, 'instructor_id');
    }

    public function hasPayoutDestination(): bool
    {
        return $this->payout_account !== null || (! app()->isProduction() && $this->demoWallet !== null);
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(Payout::class, 'instructor_id', 'id');
    }

    public function createdPayouts(): HasMany
    {
        return $this->hasMany(Payout::class, 'created_by', 'id');
    }

    public function confirmedPayouts(): HasMany
    {
        return $this->hasMany(Payout::class, 'confirmed_by', 'id');
    }

    public function performedAuditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'actor_id', 'id');
    }

    public function subjectAuditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'subject_user_id', 'id');
    }
}
