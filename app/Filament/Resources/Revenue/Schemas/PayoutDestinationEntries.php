<?php

namespace App\Filament\Resources\Revenue\Schemas;

use App\Models\Payout;
use Filament\Infolists\Components\TextEntry;

class PayoutDestinationEntries
{
    /** @return list<TextEntry> */
    public static function make(): array
    {
        return [
            TextEntry::make('destination_wallet')->label('Ví demo nhận tiền')
                ->visible(fn (Payout $record): bool => $record->method === Payout::DEMO_WALLET)
                ->state(fn (Payout $record): ?string => $record->destination_snapshot['wallet_code'] ?? null),
            TextEntry::make('destination_bank')->label('Ngân hàng nhận')
                ->hidden(fn (Payout $record): bool => $record->method === Payout::DEMO_WALLET)
                ->state(fn (Payout $record): ?string => $record->destination_snapshot['bank_name'] ?? null)->placeholder('—'),
            TextEntry::make('destination_account')->label('Số tài khoản nhận')
                ->hidden(fn (Payout $record): bool => $record->method === Payout::DEMO_WALLET)
                ->state(fn (Payout $record): ?string => $record->destination_snapshot['account_number'] ?? null)->placeholder('—')->copyable(),
            TextEntry::make('destination_holder')->label('Chủ tài khoản nhận')
                ->hidden(fn (Payout $record): bool => $record->method === Payout::DEMO_WALLET)
                ->state(fn (Payout $record): ?string => $record->destination_snapshot['account_holder'] ?? null)->placeholder('—'),
        ];
    }
}
