<?php

namespace App\Filament\Resources\Categories\Schemas;

use App\Models\Category;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class CategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('Tên danh mục')
                ->required()
                ->maxLength(255),

            TextInput::make('slug')
                ->label('Slug')
                ->required()
                ->maxLength(255)
                ->unique(ignoreRecord: true),

            Select::make('parent_id')
                ->label('Danh mục cha')
                ->options(fn (?Category $record) => Category::when(
                    $record,
                    fn ($q) => $q->where('id', '!=', $record->id)
                )->whereNull('parent_id')->pluck('name', 'id'))
                ->searchable()
                ->nullable()
                ->placeholder('Không có (danh mục gốc)'),

            Textarea::make('description')
                ->label('Mô tả')
                ->rows(3),
        ]);
    }
}
