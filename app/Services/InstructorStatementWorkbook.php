<?php

namespace App\Services;

use App\Models\User;
use Brick\Math\BigInteger;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InstructorStatementWorkbook
{
    public function __construct(private readonly InstructorMonthlyStatement $statements) {}

    public function download(User $instructor, string $month): StreamedResponse
    {
        $report = $this->statements->generate($instructor, $month);

        return response()->streamDownload(function () use ($report): void {
            $writer = new Writer;
            $writer->openToFile('php://output');
            try {
                $this->write($writer, $report);
            } finally {
                $writer->close();
            }
        }, "sao-ke-{$instructor->id}-{$month}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** @param array<string, mixed> $report */
    private function write(Writer $writer, array $report): void
    {
        $heading = (new Style)->setFontBold()->setFontColor('FFFFFF')->setBackgroundColor('164E63');
        $total = (new Style)->setFontBold()->setBackgroundColor('CCFBF1');
        $summary = $writer->getCurrentSheet()->setName('Tổng hợp');
        $summary->setColumnWidth(39, 1);
        $summary->setColumnWidth(40, 2);
        $summary->setColumnWidth(74, 3);
        $writer->addRow(Row::fromValues(['LEARNOVA · SAO KÊ GIẢNG VIÊN', $report['month'], 'Đơn vị VND · Giờ Việt Nam'], $heading));
        $this->row($writer, ['Giảng viên', $report['instructor'], $report['environment'] === 'sandbox' ? 'Dữ liệu thử nghiệm' : 'Dữ liệu thực tế']);
        $this->row($writer, ['Tính đến', $report['until'], 'Tất cả khóa học của giảng viên']);
        $writer->addRow(Row::fromValues(['Biến động trong kỳ', 'Số tiền', 'Căn cứ'], $heading));
        $this->row($writer, ['Số dư đầu kỳ', $report['opening'], 'Số dư còn lại trước đầu tháng']);
        $this->row($writer, ['Doanh thu được chia', $report['earnings'], 'Theo ngày ghi nhận phân bổ']);
        $this->row($writer, ['Điều chỉnh', $report['adjustments'], 'Theo ngày hiệu lực, kể cả giao dịch các tháng trước']);
        $this->row($writer, ['Đã chi trả', $report['paid'], 'Chỉ tính lệnh thành công theo ngày chi']);
        $this->row($writer, ['Số dư cuối kỳ', $report['closing'], 'Đầu kỳ + được chia + điều chỉnh − đã chi trả'], $total);
        $this->row($writer, ['Phí cổng của các giao dịch trong kỳ', $report['fees'], 'Đã tính theo chính sách, không trừ thêm vào số dư']);
        $writer->addRow(Row::fromValues(['Đang giữ tại lúc xuất', $report['generated'], 'Các khoản này có thể thay đổi sau cuối kỳ'], $heading));
        $this->row($writer, ['Giữ cho lệnh chi trả', $report['reserved'], 'Gồm lệnh chờ chi, đang xử lý và đang đối soát']);
        $this->row($writer, ['Đang tranh chấp', $report['disputed'], 'Chỉ tính phần còn lại ngoài các khoản đã chi và đã giữ cho lệnh']);
        $this->row($writer, ['Chưa đến hạn chi', $report['waiting'], 'Không tính lại phần đang tranh chấp hoặc đã giữ cho lệnh']);

        $courses = [];
        foreach ($report['courses'] as $id => $course) {
            $courses[] = [(string) $id, $course['title'], $course['sales'], $course['gross'], $course['fees'],
                $course['earned'], $course['adjusted'], $course['earned']->plus($course['adjusted'])];
        }

        $this->sheet($writer, 'Theo khóa học', [
            'Mã khóa học' => 17, 'Khóa học' => 44, 'Giao dịch' => 14, 'Thanh toán' => 21, 'Phí cổng' => 21,
            'Được chia' => 21, 'Điều chỉnh' => 20, 'Sau điều chỉnh' => 22,
        ], $courses, $heading);
        $this->sheet($writer, 'Giao dịch', [
            'Ghi nhận' => 24, 'Mã đơn' => 35, 'Mã giao dịch' => 27, 'Khóa học' => 42,
            'Thanh toán' => 21, 'Phí cổng' => 21, 'Được chia' => 21, 'Đủ hạn từ' => 24,
        ], $report['sales'], $heading);
        $this->sheet($writer, 'Điều chỉnh', [
            'Hiệu lực' => 24, 'Mã đơn' => 35, 'Khóa học' => 42, 'Loại' => 22, 'Phần giảng viên' => 22,
            'Thay đổi phí cổng' => 22, 'Lý do' => 60,
        ], $report['changes'], $heading);
        $this->sheet($writer, 'Đã chi trả', [
            'Thời điểm chi' => 24, 'Mã lệnh' => 38, 'Phương thức' => 32, 'Tham chiếu' => 35, 'Số tiền' => 22,
        ], $report['payouts'], $heading);
        $this->sheet($writer, 'Đang giữ lúc xuất', [
            'Bắt đầu' => 24, 'Mã lệnh hoặc mã đơn' => 38, 'Trạng thái' => 28, 'Số tiền giữ' => 22,
        ], $report['holds'], $heading);
    }

    /**
     * @param  array<string, int>  $columns
     * @param  list<array>  $rows
     */
    private function sheet(Writer $writer, string $title, array $columns, array $rows, Style $heading): void
    {
        $sheet = $writer->addNewSheetAndMakeItCurrent()->setName($title);
        $sheet->setSheetView((new SheetView)->setFreezeRow(2));
        foreach (array_values($columns) as $index => $width) {
            $sheet->setColumnWidth($width, $index + 1);
        }
        $writer->addRow(Row::fromValues(array_keys($columns), $heading));
        if ($rows === []) {
            $writer->addRow(Row::fromValues(['Không có dữ liệu']));
        }
        foreach ($rows as $row) {
            $this->row($writer, $row);
        }
    }

    /** @param list<int|string|BigInteger|null> $values */
    private function row(Writer $writer, array $values, ?Style $style = null): void
    {
        $cells = [];
        foreach ($values as $value) {
            $cellStyle = $style ? clone $style : new Style;
            if ($value instanceof BigInteger && strlen((string) $value->abs()) <= 15) {
                $cells[] = Cell::fromValue($value->toInt(), $cellStyle->setFormat('#,##0;[Red]-#,##0;0'));
            } elseif (is_int($value)) {
                $cells[] = Cell::fromValue($value, $cellStyle);
            } else {
                $cells[] = new StringCell((string) ($value ?? 'Chưa xác định'), $cellStyle->setShouldWrapText());
            }
        }
        $writer->addRow(new Row($cells));
    }
}
