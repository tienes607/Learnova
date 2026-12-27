<?php

namespace App\Filament\Support;

use App\Models\Payout;
use App\Services\ReconcileVnpayPayments;
use App\Services\VnpayGateway;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

class CheckVnpayPayoutAction
{
    public static function make(): Action
    {
        return Action::make('check_vnpay')
            ->label('Kiểm tra kết quả với VNPAY')
            ->icon(Heroicon::OutlinedArrowPath)
            ->authorize('confirm')
            ->visible(fn (Payout $record, VnpayGateway $gateway): bool => $gateway->canQuery($record))
            ->action(function (Payout $record, ReconcileVnpayPayments $reconciliation): void {
                $reconciliation->check($record);
                $record->refresh();
                if ($record->isOpen()) {
                    Notification::make()->warning()->title('Chưa thể xác nhận chi trả. Số tiền vẫn được giữ.')
                        ->body('Bạn có thể kiểm tra lại sau một phút.')->send();
                } elseif ($record->status === 'succeeded') {
                    Notification::make()->success()->title('Đã xác nhận chi trả vào ví demo.')->send();
                } else {
                    Notification::make()->danger()->title('Giao dịch không thành công.')->send();
                }
            });
    }
}
