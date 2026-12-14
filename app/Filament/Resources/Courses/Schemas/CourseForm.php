<?php

namespace App\Filament\Resources\Courses\Schemas;

use App\Models\Category;
use App\Models\Course;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CourseForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Thông tin cơ bản')
                ->description('Các thay đổi trên khóa học đang xuất bản sẽ hiển thị ngay. Nội dung bài học vẫn giữ theo phiên bản đã duyệt.')
                ->columns(2)
                ->schema([
                    TextInput::make('title')
                        ->label('Tên khóa học')
                        ->required()
                        ->maxLength(255)
                        ->columnSpan(1),

                    TextInput::make('slug')
                        ->label('Slug')
                        ->required()
                        ->maxLength(255)
                        ->unique(ignoreRecord: true)
                        ->columnSpan(1),

                    Select::make('instructor_id')
                        ->label('Giảng viên')
                        ->relationship('instructor', 'name')
                        ->disabled()
                        ->dehydrated(false)
                        ->columnSpan(1),

                    Select::make('category_id')
                        ->label('Danh mục')
                        ->options(fn (): array => Category::query()->orderBy('name')->pluck('name', 'id')->all())
                        ->searchable()
                        ->preload()
                        ->required()
                        ->columnSpan(1),

                    Select::make('level')
                        ->label('Cấp độ')
                        ->options([
                            'beginner' => 'Cơ bản',
                            'intermediate' => 'Trung cấp',
                            'advanced' => 'Nâng cao',
                        ])
                        ->required()
                        ->columnSpan(1),

                    Select::make('status')
                        ->label('Trạng thái khóa học')
                        ->options([
                            'draft' => 'Nháp',
                            'published' => 'Đã xuất bản',
                            'unpublished' => 'Đã gỡ',
                        ])
                        ->disabled()
                        ->dehydrated(false)
                        ->helperText('Thay đổi trạng thái qua các nút Duyệt, Từ chối, Xuất bản hoặc Gỡ xuất bản.')
                        ->columnSpan(1),
                ]),

            Section::make('Học phí & Ảnh bìa')
                ->columns(2)
                ->schema([
                    TextInput::make('price')
                        ->label('Giá niêm yết (VNĐ)')
                        ->numeric()
                        ->integer()
                        ->minValue(0)
                        ->maxValue(99_999_999_999_999_999)
                        ->prefix('₫')
                        ->helperText('Giá thực trả khi xuất bản phải bằng 0 hoặc từ 5.000 đến 1.000.000.000 đồng.')
                        ->required()
                        ->validationMessages([
                            'min' => 'Giá khóa học không được nhỏ hơn 0.',
                            'integer' => 'Giá khóa học phải là số nguyên (VNĐ).',
                        ])
                        ->columnSpan(1),

                    TextInput::make('sale_price')
                        ->label('Giá khuyến mãi (VNĐ)')
                        ->numeric()
                        ->integer()
                        ->minValue(1)
                        ->lt('price')
                        ->nullable()
                        ->prefix('₫')
                        ->helperText('Để trống nếu không giảm giá. Phải lớn hơn 0 và nhỏ hơn giá niêm yết.')
                        ->validationMessages([
                            'min' => 'Giá khuyến mãi phải lớn hơn 0.',
                            'lt' => 'Giá khuyến mãi phải nhỏ hơn giá niêm yết.',
                            'integer' => 'Giá khuyến mãi phải là số nguyên (VNĐ).',
                        ])
                        ->columnSpan(1),

                    TextInput::make('currency')
                        ->label('Đơn vị tiền tệ')
                        ->default('VND')
                        ->disabled()
                        ->dehydrated(false)
                        ->columnSpan(1),

                    FileUpload::make('thumbnail')
                        ->label('Ảnh bìa khóa học')
                        ->image()
                        ->disk(config('course-basic.thumbnail_disk'))
                        ->visibility('private')
                        ->fetchFileInformation(false)
                        ->preventFilePathTampering(allowFilePathUsing: fn (Course $record, string $file): bool => $record->publishedRevision()->value('thumbnail') === $file)
                        ->storeFiles(false)
                        ->maxSize(2048)
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                        ->nullable()
                        ->helperText('Tối đa 2MB. Định dạng hỗ trợ: JPG, PNG, WEBP.')
                        ->columnSpan(1),
                ]),

            Section::make('Nội dung mô tả')
                ->description('Admin có quyền chỉnh sửa mô tả nếu phát hiện vi phạm bản quyền hoặc nội dung không phù hợp.')
                ->columns(2)
                ->schema([
                    Textarea::make('short_description')
                        ->label('Mô tả ngắn')
                        ->rows(3)
                        ->maxLength(500)
                        ->columnSpanFull(),

                    Textarea::make('description')
                        ->label('Mô tả chi tiết')
                        ->rows(6)
                        ->columnSpanFull(),

                    Textarea::make('objectives')
                        ->label('Mục tiêu học tập')
                        ->rows(4)
                        ->columnSpan(1),

                    Textarea::make('prerequisites')
                        ->label('Yêu cầu đầu vào')
                        ->rows(4)
                        ->columnSpan(1),
                ]),
        ]);
    }
}
