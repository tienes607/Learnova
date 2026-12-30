<?php

namespace App\Http\Controllers;

use App\Filament\Support\ReportDateRange;
use App\Http\Requests\ExportDashboardReportRequest;
use App\Models\Category;
use App\Services\AdminDashboardMetrics;
use Illuminate\Http\Response;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminDashboardReportController extends Controller
{
    public function __invoke(ExportDashboardReportRequest $request, AdminDashboardMetrics $metrics, string $format): Response|StreamedResponse
    {
        $filters = $request->validated();
        $summary = $metrics->summary($filters);
        $generatedAt = now();
        $metadata = [
            'Thời điểm xuất' => $generatedAt->format('d/m/Y H:i T'),
            'Từ ngày' => $request->date('startDate')?->format('d/m/Y') ?? 'Không giới hạn',
            'Đến ngày' => $request->date('endDate')?->format('d/m/Y') ?? 'Không giới hạn',
            'Trạng thái đơn hàng' => AdminDashboardMetrics::ORDER_STATUSES[$filters['orderStatus'] ?? ''] ?? 'Tất cả',
            'Danh mục khóa học' => $request->filled('categoryId')
                ? Category::query()->findOrFail($filters['categoryId'])->name
                : 'Tất cả',
        ];
        $enrollmentLabel = match (true) {
            ReportDateRange::isAllTime($filters) => 'Lượt ghi danh toàn thời gian',
            $request->filled('startDate') || $request->filled('endDate') => 'Lượt ghi danh trong kỳ',
            default => 'Lượt ghi danh trong tháng '.$generatedAt->format('m/Y'),
        };
        $rows = [
            ['Tổng tiền thanh toán xác minh', $summary['verifiedRevenue'], 'VND'],
            ['Hoàn tiền và điều chỉnh', $summary['adjustments'], 'VND'],
            [$enrollmentLabel, $summary['newEnrollments'], 'lượt'],
            ['Học viên ghi danh không trùng', $summary['enrolledStudents'], 'học viên'],
            ['Tổng học viên toàn hệ thống', $summary['students'], 'học viên'],
            ['Tổng số khóa học', $summary['courses'], 'khóa học'],
            ['Khóa học đang mở bán', $summary['publishedCourses'], 'khóa học'],
            ['Khóa học nháp / lưu trữ', $summary['draftAndArchived'], 'khóa học'],
            ['Báo cáo vi phạm chờ xử lý', $summary['pendingReports'], 'báo cáo'],
            ['Điểm đánh giá trung bình', $summary['averageRating'], 'sao'],
            ['Tổng lượt đánh giá', $summary['reviews'], 'lượt'],
        ];

        if ($format === 'print') {
            return response()->view('filament.pages.dashboard-report', compact('metadata', 'rows'))
                ->header('Cache-Control', 'private, no-store');
        }

        return response()->streamDownload(function () use ($metadata, $rows): void {
            $options = new Options;
            $options->setColumnWidth(42, 1);
            $options->setColumnWidth(32, 2);
            $options->setColumnWidth(16, 3);
            $writer = new Writer($options);
            $writer->openToFile('php://output');
            try {
                $writer->getCurrentSheet()->setName('Tổng quan');
                $heading = (new Style)->setFontBold()->setFontColor('FFFFFF')->setBackgroundColor('264659');
                $writer->addRow(Row::fromValues(['Báo cáo tổng hợp dashboard'], $heading));
                foreach ($metadata as $label => $value) {
                    $writer->addRow(new Row([new StringCell($label, null), new StringCell($value, null)]));
                }
                $writer->addRow(Row::fromValues(['Chỉ số', 'Giá trị', 'Đơn vị'], $heading));
                foreach ($rows as $row) {
                    $writer->addRow(Row::fromValues($row));
                }
            } finally {
                $writer->close();
            }
        }, 'bao-cao-tong-hop-'.$generatedAt->format('Ymd-His').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
