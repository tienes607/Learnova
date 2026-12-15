<?php

namespace App\Filament\Support;

use App\Models\AuditLog;
use App\Models\CourseSubmission;
use App\Models\Payout;
use App\Models\ReviewReport;
use Illuminate\Database\Eloquent\Collection;

class FormatAdminDashboardAlerts
{
    /**
     * @param  Collection<int, CourseSubmission>  $pendingSubmissions
     * @param  Collection<int, Payout>  $pendingPayouts
     * @param  Collection<int, ReviewReport>  $pendingReports
     * @param  Collection<int, AuditLog>  $securityLogs
     * @return array<int, array{code: string, title: string, description: string, actionLabel: string, url: string, variant: string}>
     */
    public function handle(
        Collection $pendingSubmissions,
        Collection $pendingPayouts,
        Collection $pendingReports,
        Collection $securityLogs,
    ): array {
        $alerts = [];

        foreach ($pendingSubmissions as $submission) {
            $alerts[] = [
                'code' => '#CR-'.str_pad((string) $submission->id, 4, '0', STR_PAD_LEFT),
                'title' => $submission->course?->title ?? 'Khóa học chờ duyệt',
                'description' => 'Chờ phê duyệt xuất bản • Giảng viên: '.($submission->submitter?->name ?? 'N/A'),
                'actionLabel' => 'Xem duyệt',
                'url' => route('filament.admin.resources.courses.view', ['record' => $submission->course_id]),
                'variant' => 'info',
            ];
        }

        foreach ($pendingPayouts as $payout) {
            $alerts[] = [
                'code' => '#PAY-'.str_pad((string) $payout->id, 4, '0', STR_PAD_LEFT),
                'title' => 'Lệnh chi trả thù lao '.number_format((float) $payout->amount, 0, ',', '.').' đ',
                'description' => ($payout->status === 'requested' ? 'Yêu cầu chi trả giảng viên ' : 'Cần đối soát, không chuyển lại cho ')
                    .($payout->instructor?->name ?? 'N/A').' ('.$payout->payout_number.')',
                'actionLabel' => 'Kiểm tra',
                'url' => route('filament.admin.resources.revenue.payouts.view', ['record' => $payout->id]),
                'variant' => 'neutral',
            ];
        }

        foreach ($pendingReports as $report) {
            $courseTitle = $report->review?->enrollment?->course?->title;
            $alerts[] = [
                'code' => '#REP-'.str_pad((string) $report->id, 4, '0', STR_PAD_LEFT),
                'title' => $courseTitle ? 'Vi phạm đánh giá: '.$courseTitle : 'Phản ánh vi phạm nội dung đánh giá',
                'description' => $report->reason,
                'actionLabel' => 'Xử lý',
                'url' => route('filament.admin.resources.review-reports.view', ['record' => $report->id]),
                'variant' => 'danger',
            ];
        }

        foreach ($securityLogs as $securityLog) {
            $alerts[] = [
                'code' => '#SEC-'.str_pad((string) $securityLog->id, 3, '0', STR_PAD_LEFT),
                'title' => $securityLog->action,
                'description' => $securityLog->reason ?? 'Sự kiện kiểm toán hệ thống',
                'actionLabel' => 'Kiểm tra',
                'url' => route('filament.admin.pages.system-audit-log'),
                'variant' => 'neutral',
            ];
        }

        return array_slice($alerts, 0, 4);
    }
}
