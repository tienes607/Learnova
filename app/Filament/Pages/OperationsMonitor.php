<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Courses\CourseResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Revenue\PayoutResource;
use App\Filament\Resources\ReviewReports\ReviewReportResource;
use App\Filament\Support\ReconciliationCases;
use App\Models\Course;
use App\Models\CourseSubmission;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\ReviewReport;
use App\Services\InstructorRevenueSummary;
use App\Services\OperationsReport;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class OperationsMonitor extends Page
{
    protected string $view = 'filament.pages.operations-monitor';

    protected static ?string $title = 'Theo dõi vận hành';

    protected static string|UnitEnum|null $navigationGroup = 'Thống kê & Báo cáo';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSignal;

    protected static ?int $navigationSort = 8;

    private const HEADINGS = [
        'courses' => 'Khóa chờ duyệt',
        'reports' => 'Báo cáo vi phạm',
        'payouts' => 'Lệnh chi đang mở',
        'failures' => 'Thất bại liên tiếp',
        'duplicate' => 'Thanh toán trùng',
        'quality' => 'Chất lượng khóa học',
    ];

    public static function canAccess(): bool
    {
        return auth()->user()?->hasPermission('reports.view') ?? false;
    }

    protected function getViewData(): array
    {
        abort_unless(self::canAccess(), 403);
        $report = app(OperationsReport::class);
        $pending = $report->pending();
        $queries = [];
        if (CourseResource::canViewAny()) {
            $queries['courses'] = $pending['courses'];
        }
        if (ReviewReportResource::canViewAny()) {
            $queries['reports'] = $pending['reports'];
        }
        if (PayoutResource::canViewAny()) {
            $queries['payouts'] = $pending['payouts'];
        }
        if (OrderResource::canViewAny()) {
            $queries['failures'] = $report->repeatedFailures();
            $queries['duplicate'] = ReconciliationCases::queries()['duplicate']->with('order')->oldest('id');
        }
        if (isset($queries['courses'], $queries['reports'])) {
            $queries['quality'] = $report->quality();
        }

        $key = request()->query('queue', array_key_first($queries));
        abort_if($queries && (! is_string($key) || ! isset($queries[$key])), 403);
        $hours = request()->integer('hours', 24);
        $hours = in_array($hours, [12, 24, 48, 72], true) ? $hours : 24;
        $late = request()->boolean('late');
        $deadline = now()->subHours($hours);
        $tabs = [];
        foreach ($queries as $type => $query) {
            $count = (clone $query)->count();
            $overdue = null;
            if (isset($pending[$type])) {
                $column = $type === 'courses' ? 'submitted_at' : 'created_at';
                $waiting = (clone $query)->where($column, '<=', $deadline);
                $overdue = $waiting->count();
                if ($late) {
                    $queries[$type] = $waiting;
                }
            }
            $tabs[$type] = [
                'label' => self::HEADINGS[$type], 'count' => $count, 'overdue' => $overdue,
                'url' => static::getUrl(['queue' => $type, 'hours' => $hours]),
            ];
        }

        $rows = $queries ? $queries[$key]->simplePaginate(12)->withQueryString()
            ->through(fn (Model $record): array => $this->row($record, $hours)) : null;
        $sales = isset($queries['failures']) ? $report->salesComparison() : null;
        if ($sales) {
            $money = app(InstructorRevenueSummary::class);
            $sales['current'] = $money->formatAmount($sales['current']);
            $sales['previous'] = $money->formatAmount($sales['previous']);
        }

        return [
            'tabs' => $tabs, 'key' => $key, 'rows' => $rows, 'hours' => $hours, 'late' => $late,
            'sales' => $sales, 'environment' => Payment::usesSandbox() ? 'Thử nghiệm' : 'Thực tế',
        ];
    }

    /** @return array{title: string, detail: string, url: string, badge: string, warning: bool} */
    private function row(Model $record, int $hours): array
    {
        if ($record instanceof Course) {
            $details = [];
            if ($record->recent_rating !== null && $record->previous_rating - $record->recent_rating >= 1) {
                $details[] = sprintf('Điểm giảm từ %.1f xuống %.1f sao', $record->previous_rating, $record->recent_rating);
            }
            if ($record->pending_reports >= 3) {
                $details[] = $record->pending_reports.' báo cáo chờ xử lý';
            }
            if ($record->learners >= 5 && $record->completion_rate < 30) {
                $details[] = sprintf('%.1f%% hoàn thành trong %d học viên', $record->completion_rate, $record->learners);
            }

            return ['title' => $record->title, 'detail' => implode(' · ', $details), 'badge' => 'Cần xem xét',
                'warning' => true, 'url' => CourseResource::getUrl('view', ['record' => $record])];
        }
        if ($record instanceof Order || $record instanceof Payment) {
            $order = $record instanceof Order ? $record : $record->order;

            return ['title' => $order->order_number, 'detail' => $order->course_title, 'warning' => true,
                'badge' => $record instanceof Order ? $record->failures.' lần thất bại' : 'Cần đối soát',
                'url' => OrderResource::getUrl('view', ['record' => $order])];
        }

        $since = $record instanceof CourseSubmission ? $record->submitted_at : $record->created_at;
        [$title, $detail, $url] = match (true) {
            $record instanceof CourseSubmission => [$record->revision->title, 'Gửi duyệt', CourseResource::getUrl('view', ['record' => $record->course_id])],
            $record instanceof ReviewReport => ['Báo cáo #'.$record->id, $record->review->enrollment->course?->title ?? 'Đánh giá',
                ReviewReportResource::getUrl('view', ['record' => $record])],
            $record instanceof Payout => [$record->payout_number, Payout::STATUS_LABELS[$record->status]
                .(auth()->user()->can('takeOver', $record) ? ' · Cần người tiếp nhận' : ''), PayoutResource::getUrl('view', ['record' => $record])],
        };
        $warning = $since->lte(now()->subHours($hours));
        $badge = ($warning ? 'Quá hạn · ' : '').$since->locale('vi')->diffForHumans();
        $detail .= ' · '.$since->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i');

        return compact('title', 'detail', 'url', 'badge', 'warning');
    }
}
