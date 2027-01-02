<?php

namespace App\Models;

use App\Notifications\DecisionNotification;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReviewReport extends Model
{
    protected $fillable = [
        'reason',
    ];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'resolved_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function close(User $actor, string $status, string $resolution, CarbonInterface $resolvedAt): void
    {
        $this->status = $status;
        $this->resolver()->associate($actor);
        $this->resolved_at = $resolvedAt;
        $this->resolution = trim($resolution);
        $this->save();
        $this->recordStatusChange();
        $reporter = $this->reporter;
        if ($reporter && ! $reporter->trashed()) {
            $result = match (true) {
                $status === 'resolved' => 'Đánh giá đã được gỡ.',
                $this->review()->whereNotNull('deleted_at')->exists() => 'Đánh giá đã được tác giả xóa.',
                default => 'Đánh giá được giữ lại.',
            };
            (new DecisionNotification('Kết quả báo cáo đánh giá', "Báo cáo #{$this->id} đã được xử lý. ".$result))->deliver($reporter);
        }
    }

    public function recordStatusChange(): void
    {
        $submitted = $this->status === 'pending';
        $action = $submitted ? 'review.reported' : 'review.report.'.$this->status;

        $this->auditLogs()->forceCreate([
            'actor_id' => $submitted ? $this->user_id : $this->resolved_by,
            'action' => $action,
            'idempotency_key' => $action.'.'.$this->getKey(),
            'review_id' => $this->review_id,
            'reason' => $submitted ? $this->reason : $this->resolution,
            'from_status' => $submitted ? null : 'pending',
            'to_status' => $this->status,
            'occurred_at' => $submitted ? $this->created_at : $this->resolved_at,
        ]);
    }

    public function review(): BelongsTo
    {
        return $this->belongsTo(Review::class, 'review_id', 'id')->withTrashed();
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id')->withTrashed();
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by', 'id')->withTrashed();
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'report_id', 'id');
    }
}
