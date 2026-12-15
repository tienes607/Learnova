<?php

namespace App\Filament\Resources\Categories\Tables;

use App\Models\Category;
use App\Services\ManageCategories;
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

                    self::deleteAction(),
                ])->icon('heroicon-m-ellipsis-vertical')->tooltip('Tùy chọn')->dropdownPlacement('bottom-end'),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->label('Xóa đã chọn')
                        ->using(function (Collection $records, DeleteBulkAction $action, ManageCategories $categories): void {
                            if (! $categories->delete($records->modelKeys())) {
                                self::notifyDeletionBlocked();
                                $action->cancel();
                            }
                        }),
                ]),
            ])
            ->defaultSort('name');
    }

    public static function deleteAction(): DeleteAction
    {
        return DeleteAction::make()
            ->label('Xóa')
            ->using(function (Category $record, DeleteAction $action, ManageCategories $categories): bool {
                if (! $categories->delete([$record->getKey()])) {
                    self::notifyDeletionBlocked();
                    $action->cancel();
                }

                return true;
            });
    }

    private static function notifyDeletionBlocked(): void
    {
        Notification::make()
            ->title('Không thể xóa danh mục còn khóa học hoặc dữ liệu lịch sử.')
            ->danger()
            ->send();
    }
}
