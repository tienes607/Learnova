<?php

namespace App\Services;

use App\Filament\Support\PaymentDisplayStatus;
use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderWorkbook
{
    /** @param Builder<Order> $orders */
    public function download(Builder $orders): StreamedResponse
    {
        Gate::authorize('viewAny', Order::class);
        abort_unless(auth()->user()->hasPermission('reports.export'), 403);
        $orders->with(['buyer:id,name,email', 'settledPayment', 'reconciliationPayment', 'latestPayment'])
            ->orderByDesc('orders.id');

        return response()->streamDownload(function () use ($orders): void {
            $writer = new Writer;
            $writer->openToFile('php://output');
            try {
                $sheet = $writer->getCurrentSheet()->setName('Đơn hàng');
                foreach ([40, 26, 36, 45, 18, 22, 28, 24, 24] as $index => $width) {
                    $sheet->setColumnWidth($width, $index + 1);
                }
                $writer->addRow(Row::fromValues([
                    'Mã đơn', 'Học viên', 'Email', 'Khóa học lúc mua', 'Số tiền (VND)',
                    'Trạng thái đơn', 'Thanh toán', 'Ngày tạo', 'Ngày thanh toán',
                ], (new Style)->setFontBold()->setFontColor('FFFFFF')->setBackgroundColor('164E63')));

                foreach ($orders->lazy(500) as $order) {
                    $writer->addRow(new Row([
                        new StringCell($order->order_number, new Style),
                        new StringCell($order->buyer?->name ?? 'Tài khoản đã xóa', new Style),
                        new StringCell($order->buyer?->email ?? '', new Style),
                        new StringCell($order->course_title, (new Style)->setShouldWrapText()),
                        Cell::fromValue((int) $order->amount, (new Style)->setFormat('#,##0')),
                        new StringCell($order->statusLabel(), new Style),
                        new StringCell(PaymentDisplayStatus::forOrder($order)?->getLabel() ?? 'Chưa có giao dịch', new Style),
                        new StringCell($order->created_at->format('d/m/Y H:i'), new Style),
                        new StringCell($order->paid_at?->format('d/m/Y H:i') ?? '', new Style),
                    ]));
                }
            } finally {
                $writer->close();
            }
        }, 'don-hang-'.now()->format('Y-m-d').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
