<?php

namespace App\Filament\Resources\Categories\Tables;

use App\Models\Category;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CategoriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->sortable(),

                TextColumn::make('name')
                    ->label('Tên danh mục')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('slug')
                    ->label('Slug')
                    ->searchable(),

                TextColumn::make('parent.name')
                    ->label('Danh mục cha')
                    ->placeholder('(Gốc)')
                    ->sortable(),

                TextColumn::make('courses_count')
                    ->label('Số khóa học')
                    ->counts('courses')
                    ->sortable(),

                TextColumn::make('children_count')
                    ->label('Danh mục con')
                    ->counts('children')
                    ->sortable(),

                TextColumn::make('created_at')
                    ->label('Ngày tạo')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->actions([
                EditAction::make()->label('Sửa'),

                DeleteAction::make()
                    ->label('Xóa')
                    ->before(function (Category $record, DeleteAction $action): void {
                        $courseCount = $record->courses()->count();
                        if ($courseCount > 0) {
                            Notification::make()
                                ->title("Không thể xóa danh mục đang có {$courseCount} khóa học. Vui lòng chuyển khóa học sang danh mục khác trước.")
                                ->danger()
                                ->send();
                            $action->cancel();
                        }
                    }),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->label('Xóa đã chọn'),
                ]),
            ])
            ->defaultSort('name');
    }
}
