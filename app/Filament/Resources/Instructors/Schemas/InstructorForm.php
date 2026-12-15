<?php

namespace App\Filament\Resources\Instructors\Schemas;

use App\Models\User;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class InstructorForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Thông tin tài khoản')
                ->description('Thông tin đăng nhập và phân quyền của giảng viên.')
                ->columns(2)
                ->schema([
                    TextInput::make('name')
                        ->label('Họ và tên')
                        ->required()
                        ->maxLength(255)
                        ->columnSpan(1),

                    TextInput::make('email')
                        ->label('Email')
                        ->email()
                        ->required()
                        ->maxLength(255)
                        ->unique(ignoreRecord: true)
                        ->columnSpan(1),

                    TextInput::make('password')
                        ->label('Mật khẩu')
                        ->password()
                        ->revealable()
                        ->minLength(8)
                        ->dehydrateStateUsing(fn (string $state): string => bcrypt($state))
                        ->dehydrated(fn (?string $state): bool => filled($state))
                        ->required(fn (string $operation): bool => $operation === 'create')
                        ->helperText('Để trống nếu không muốn thay đổi mật khẩu.')
                        ->columnSpan(1),

                    TextInput::make('phone')
                        ->label('Số điện thoại')
                        ->tel()
                        ->maxLength(32)
                        ->placeholder('0912 345 678')
                        ->columnSpan(1),

                    Select::make('role')
                        ->label('Vai trò')
                        ->options([
                            'instructor' => 'Giảng viên',
                            'student' => 'Học viên',
                            'admin' => 'Quản trị viên',
                        ])
                        ->default('instructor')
                        ->disabled(fn (?User $record): bool => $record !== null && $record->id === auth()->id())
                        ->dehydrated()
                        ->required()
                        ->helperText('Thay đổi vai trò có hiệu lực ở lần đăng nhập tiếp theo.')
                        ->columnSpan(1),

                    Select::make('status')
                        ->label('Trạng thái')
                        ->options([
                            'active' => 'Hoạt động',
                            'locked' => 'Bị khóa',
                        ])
                        ->default('active')
                        ->required()
                        ->columnSpan(1),
                ]),

            Section::make('Hồ sơ giảng viên')
                ->description('Thông tin hiển thị công khai trên hồ sơ giảng viên.')
                ->collapsed()
                ->schema([
                    FileUpload::make('avatar')
                        ->label('Ảnh đại diện')
                        ->image()
                        ->avatar()
                        ->imageEditor()
                        ->directory('avatars')
                        ->maxSize(2048)
                        ->helperText('Tối đa 2MB. Định dạng: JPG, PNG, GIF.'),

                    Textarea::make('experience')
                        ->label('Kinh nghiệm giảng dạy / Chuyên môn')
                        ->rows(4)
                        ->maxLength(2000)
                        ->placeholder('Mô tả kinh nghiệm, lĩnh vực chuyên môn...'),

                    Textarea::make('bio')
                        ->label('Giới thiệu bản thân')
                        ->rows(4)
                        ->maxLength(1000)
                        ->placeholder('Mô tả ngắn về bản thân...'),
                ]),
        ]);
    }
}
