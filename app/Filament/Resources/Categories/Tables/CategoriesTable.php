<?php

namespace App\Filament\Resources\Categories\Tables;

use App\Models\Category;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class CategoriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Tên danh mục')
                    ->searchable()
                    ->sortable()
                    ->description(fn (Category $record): ?string => $record->description),

                TextColumn::make('slug')
                    ->label('Slug')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('parent.name')
                    ->label('Danh mục cha')
                    ->placeholder('(Gốc)')
                    ->sortable()
                    ->badge()
                    ->color('gray'),

                TextColumn::make('children_count')
                    ->label('Danh mục con')
                    ->counts('children')
                    ->sortable()
                    ->alignCenter(),

                TextColumn::make('courses_count')
                    ->label('Số khóa học')
                    ->counts('courses')
                    ->sortable()
                    ->alignCenter(),

                TextColumn::make('created_at')
                    ->label('Ngày tạo')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->actions([
                ActionGroup::make([
                    EditAction::make()->label('Sửa'),

                    DeleteAction::make()
                        ->label('Xóa')
                        ->before(function (Category $record, DeleteAction $action): void {
                            $courseCount = $record->courses()->count();

                            if ($courseCount > 0) {
                                Notification::make()
                                    ->title("Không thể xóa danh mục đang có {$courseCount} khóa học.")
                                    ->body('Vui lòng chuyển khóa học sang danh mục khác trước.')
                                    ->danger()
                                    ->send();

                                $action->cancel();

                                return;
                            }

                            $childrenCount = $record->children()->count();

                            if ($childrenCount > 0) {
                                $record->children()->update(['parent_id' => null]);
                            }
                        }),
                ])->icon('heroicon-m-ellipsis-vertical')->tooltip('Tùy chọn')->dropdownPlacement('bottom-end'),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->label('Xóa đã chọn')
                        ->before(function (Collection $records, DeleteBulkAction $action): void {
                            $blocked = $records->filter(fn (Category $c): bool => $c->courses()->count() > 0);

                            if ($blocked->isNotEmpty()) {
                                $names = $blocked->pluck('name')->join(', ');

                                Notification::make()
                                    ->title('Không thể xóa các danh mục đang có khóa học.')
                                    ->body("Danh mục có khóa học: {$names}. Vui lòng chuyển khóa học sang danh mục khác trước.")
                                    ->danger()
                                    ->send();

                                $action->cancel();

                                return;
                            }

                            foreach ($records as $record) {
                                if ($record->children()->count() > 0) {
                                    $record->children()->update(['parent_id' => null]);
                                }
                            }
                        }),
                ]),
            ])
            ->defaultSort('name');
    }
}
