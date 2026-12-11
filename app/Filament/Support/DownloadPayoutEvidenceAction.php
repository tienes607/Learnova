<?php

namespace App\Filament\Support;

use App\Models\Payout;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DownloadPayoutEvidenceAction
{
    public static function make(): Action
    {
        return Action::make('download_evidence')
            ->label('Tải ảnh biên nhận')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->authorize('downloadEvidence')
            ->visible(fn (Payout $record): bool => filled($record->evidence_key))
            ->action(function (Payout $record): StreamedResponse {
                $disk = Storage::disk('local');
                abort_unless($record->evidence_key && $disk->exists($record->evidence_key), 404);
                abort_unless(hash_file('sha256', $disk->path($record->evidence_key)) === $record->evidence_hash, 409, 'Biên nhận không khớp với bản đã lưu khi xác nhận chi trả.');

                return $disk->download($record->evidence_key);
            });
    }
}
