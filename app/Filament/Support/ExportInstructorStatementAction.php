<?php

namespace App\Filament\Support;

use App\Models\Payout;
use App\Models\User;
use App\Services\InstructorMonthlyStatement;
use App\Services\InstructorStatementWorkbook;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportInstructorStatementAction
{
    public static function make(?User $instructor = null): Action
    {
        $current = now(InstructorMonthlyStatement::TIMEZONE)->format('Y-m');
        $fields = [];
        if (! $instructor) {
            $fields[] = Select::make('instructor_id')->label('Giảng viên')->required()->rules(['integer', 'min:1'])->searchable()
                ->searchPrompt('Nhập tên giảng viên')
                ->getSearchResultsUsing(fn (string $search): array => self::instructors()
                    ->whereLike('name', '%'.$search.'%')->orderBy('name')->limit(50)->get(['id', 'name'])
                    ->mapWithKeys(fn (User $user): array => [$user->id => $user->name.' (#'.$user->id.')'])->all())
                ->getOptionLabelUsing(fn (mixed $value): ?string => is_numeric($value) ? self::instructors()->whereKey($value)->value('name') : null);
        }
        $fields[] = TextInput::make('month')->label('Tháng sao kê')->type('month')
            ->default($current)->extraInputAttributes(['max' => $current])
            ->required()->rules(['date_format:Y-m', 'before_or_equal:'.$current])
            ->validationMessages([
                'date_format' => 'Chọn tháng hợp lệ.',
                'before_or_equal' => 'Không thể xuất sao kê tháng tương lai.',
            ]);

        return Action::make('export_statement')
            ->label('Xuất sao kê tháng')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
            ->authorize(fn (): bool => $instructor ? Gate::allows('viewStatement', $instructor) : Gate::allows('viewAny', Payout::class))
            ->modalHeading('Sao kê doanh thu và chi trả')
            ->modalDescription('Bao gồm tất cả khóa học trong tháng theo giờ Việt Nam. Khoản đang giữ và tranh chấp được cập nhật tại lúc xuất.')
            ->modalSubmitActionLabel('Tải Excel (.xlsx)')
            ->schema($fields)
            ->action(function (array $data, InstructorStatementWorkbook $workbook) use ($instructor): ?StreamedResponse {
                $account = $instructor ?? self::instructors()->findOrFail($data['instructor_id']);
                try {
                    return $workbook->download($account, $data['month']);
                } catch (ValidationException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();

                    return null;
                }
            });
    }

    /** @return Builder<User> */
    private static function instructors(): Builder
    {
        Gate::authorize('viewAny', Payout::class);

        return User::query()->where('role', 'instructor');
    }
}
