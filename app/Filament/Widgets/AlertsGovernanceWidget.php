<?php

namespace App\Filament\Widgets;

use App\Filament\Support\DatabaseFailure;
use App\Filament\Support\FormatAdminDashboardAlerts;
use App\Models\AuditLog;
use App\Models\CourseSubmission;
use App\Models\ReviewReport;
use App\Services\AdminDashboardNavigationMetrics;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;
use PDOException;

class AlertsGovernanceWidget extends Widget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 7;

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    protected string $view = 'filament.widgets.alerts-governance-widget';

    protected FormatAdminDashboardAlerts $alertFormatter;

    public function boot(FormatAdminDashboardAlerts $alertFormatter): void
    {
        $this->alertFormatter = $alertFormatter;
    }

    /**
     * @return array{alerts: array<int, array{code: string, title: string, description: string, actionLabel: string, url: string, variant: string}>, loadError?: string}
     */
    protected function getViewData(): array
    {
        try {
            return ['alerts' => $this->loadAlerts()];
        } catch (PDOException $exception) {
            return ['alerts' => [], 'loadError' => DatabaseFailure::report($exception)];
        }
    }

    /** @return array<int, array{code: string, title: string, description: string, actionLabel: string, url: string, variant: string}> */
    private function loadAlerts(): array
    {
        $pendingSubmissions = CourseSubmission::query()
            ->where('status', 'pending')
            ->with(['course:id,title', 'submitter:id,name'])
            ->latest('submitted_at')
            ->limit(2)
            ->get();

        $pendingPayouts = app(AdminDashboardNavigationMetrics::class)->pendingPayouts()
            ->with('instructor:id,name')
            ->orderByDesc('amount')
            ->limit(2)
            ->get();

        $pendingReports = ReviewReport::query()
            ->where('status', 'pending')
            ->with(['review.enrollment.course:id,title'])
            ->latest('created_at')
            ->limit(2)
            ->get();

        $securityLogs = AuditLog::query()
            ->whereIn('action', ['auth.failed', 'security', 'admin.announcement'])
            ->latest('occurred_at')
            ->limit(1)
            ->get();

        return $this->alertFormatter->handle(
            $pendingSubmissions,
            $pendingPayouts,
            $pendingReports,
            $securityLogs,
        );
    }
}
