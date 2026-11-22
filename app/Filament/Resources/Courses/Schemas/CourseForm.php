<?php

namespace App\Filament\Resources\Courses\Schemas;

use App\Models\Category;
use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class CourseForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')
                ->label('Tên khóa học')
                ->required()
                ->maxLength(255),

            TextInput::make('slug')
                ->label('Slug')
                ->required()
                ->maxLength(255)
                ->unique(ignoreRecord: true),

            Select::make('instructor_id')
                ->label('Giảng viên')
                ->options(fn () => User::where('role', 'instructor')
                    ->pluck('name', 'id'))
                ->searchable()
                ->required(),

            Select::make('category_id')
                ->label('Danh mục')
                ->options(fn () => Category::pluck('name', 'id'))
                ->searchable()
                ->required(),

            Select::make('level')
                ->label('Cấp độ')
                ->options([
                    'beginner' => 'Cơ bản',
                    'intermediate' => 'Trung cấp',
                    'advanced' => 'Nâng cao',
                ])
                ->required(),

            TextInput::make('price')
                ->label('Giá (VNĐ)')
                ->numeric()
                ->prefix('₫')
                ->required(),

            Select::make('currency')
                ->label('Đơn vị tiền tệ')
                ->options(['VND' => 'VND', 'USD' => 'USD'])
                ->default('VND')
                ->required(),

            Select::make('status')
                ->label('Trạng thái')
                ->options([
                    'draft' => 'Nháp',
                    'pending' => 'Chờ duyệt',
                    'approved' => 'Đã duyệt',
                    'published' => 'Đã xuất bản',
                    'unpublished' => 'Đã gỡ',
                    'rejected' => 'Từ chối',
                ])
                ->required(),

            Textarea::make('short_description')
                ->label('Mô tả ngắn')
                ->rows(3)
                ->maxLength(500),

            Textarea::make('description')
                ->label('Mô tả chi tiết')
                ->rows(6),

            Textarea::make('objectives')
                ->label('Mục tiêu học tập')
                ->rows(3),

            Textarea::make('prerequisites')
                ->label('Yêu cầu đầu vào')
                ->rows(3),
        ]);
    }
}
