<?php

namespace App\Filament\Resources\Categories\Schemas;

use App\Models\Category;
use App\Services\ManageCategories;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class CategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('Tên danh mục')
                ->required()
                ->maxLength(255)
                ->unique(ignoreRecord: true)
                ->live(onBlur: true)
                ->afterStateUpdated(function (string $operation, ?string $state, callable $set): void {
                    if ($operation === 'create' && $state !== null) {
                        $set('slug', Str::slug($state));
                    }
                }),

            TextInput::make('slug')
                ->label('Slug')
                ->required()
                ->maxLength(255)
                ->unique(table: 'categories', column: 'slug', ignoreRecord: true)
                ->helperText('Tự động tạo từ tên. Chỉ chứa chữ thường, số và dấu gạch ngang.')
                ->rules(['regex:/^[a-z0-9\-]+$/']),

            Select::make('parent_id')
                ->label('Danh mục cha')
                ->options(fn (?Category $record, ManageCategories $categories): array => $categories->parentOptions($record))
                ->searchable()
                ->nullable()
                ->placeholder('Không có (danh mục gốc)')
                ->helperText('Chọn danh mục cha nếu đây là danh mục con.'),

            Textarea::make('description')
                ->label('Mô tả')
                ->rows(3)
                ->maxLength(1000),
        ]);
    }
}
