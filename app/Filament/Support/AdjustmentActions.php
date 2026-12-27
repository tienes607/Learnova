<?php

namespace App\Filament\Support;

use App\Models\FinancialAdjustment;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\RevenueAllocation;
use App\Services\AdjustRevenue;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdjustmentActions
{
    public static function make(string $kind): Action
    {
        $label = match ($kind) {
            'manual' => 'Điều chỉnh doanh thu',
            'gateway_fee_confirmation' => 'Xác nhận phí cổng',
            'reversal' => 'Đảo điều chỉnh',
        };
        $fields = match ($kind) {
            'manual' => [
                TextInput::make('instructor_delta')->label('Thay đổi phần giảng viên')->default(0)->required()->suffix('₫')->regex('/^-?[0-9]{1,17}$/D'),
                TextInput::make('platform_delta')->label('Thay đổi phần nền tảng')->default(0)->required()->suffix('₫')->regex('/^-?[0-9]{1,17}$/D'),
            ],
            'gateway_fee_confirmation' => [
                TextInput::make('gateway_fee_delta')->label('Phí cổng thực tế, kể cả 0 đồng')->required()->suffix('₫')->regex('/^[0-9]{1,17}$/D'),
            ],
            'reversal' => [],
        };

        return Action::make($kind)->label($label)->color('warning')
            ->authorize(fn (): bool => Gate::allows('create', Payout::class))
            ->visible(function (RevenueAllocation|FinancialAdjustment $record) use ($kind): bool {
                if ($record instanceof FinancialAdjustment) {
                    return $record->kind !== 'reversal' && ! $record->reversal_exists && $record->effective_at->lte(now())
                        && $record->allocation->payment->environment === Payment::revenueEnvironment();
                }

                return $record->payment->environment === Payment::revenueEnvironment()
                    && ($kind !== 'gateway_fee_confirmation' || ($record->gateway_fee_amount === null && ! $record->fee_confirmed));
            })
            ->modalDescription(match ($kind) {
                'manual' => 'Nhập số âm để giảm, số dương để tăng. Tổng hai phần là thay đổi doanh thu. Có hiệu lực ngay, không chuyển tiền hoặc thu hồi quyền học.',
                'gateway_fee_confirmation' => 'Xác nhận phí thực tế cho giao dịch chưa có phí. Khoản này do nền tảng chịu.',
                'reversal' => 'Ghi một bút toán đối dấu toàn bộ khoản gốc, có hiệu lực ngay. Không thể đảo lần hai.',
            })->modalSubmitActionLabel($label)
            ->schema([
                Hidden::make('request_key')->default(fn (): string => (string) Str::uuid())->required(),
                ...$fields,
                Textarea::make('reason')->label('Lý do')->required()->trim()->maxLength(1000),
                FileUpload::make('evidence')->label('Chứng từ (ảnh hoặc PDF, tối đa 5 MB)')
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                    ->maxSize(5120)->storeFiles(false)->required(),
            ])
            ->action(function (Action $action, RevenueAllocation|FinancialAdjustment $record, array $data, AdjustRevenue $service) use ($kind): void {
                try {
                    $service->record(auth()->user(), $record, $kind, $data);
                    Notification::make()->success()->title('Đã ghi nhận điều chỉnh.')->send();
                } catch (DomainException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();
                    $action->halt();
                }
            })->after(function (Component $livewire): void {
                $livewire->dispatch('revenue-adjusted');
            });
    }

    public static function download(): Action
    {
        return Action::make('downloadAdjustment')->label('Tải chứng từ')
            ->authorize(fn (): bool => Gate::allows('create', Payout::class))
            ->visible(fn (FinancialAdjustment $record): bool => $record->allocation->payment->environment === Payment::revenueEnvironment())
            ->action(function (FinancialAdjustment $record): StreamedResponse {
                Gate::authorize('create', Payout::class);
                $disk = Storage::disk('local');
                $path = $record->evidence_key;
                abort_unless($record->allocation->payment->environment === Payment::revenueEnvironment()
                    && str_starts_with($path, 'adjustment-evidence/') && $disk->exists($path), 404);
                abort_unless(hash_file('sha256', $disk->path($path)) === $record->evidence_hash, 409);

                return $disk->download($path);
            });
    }
}
