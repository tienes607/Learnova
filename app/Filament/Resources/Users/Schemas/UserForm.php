<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Models\User;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Thông tin tài khoản')
                ->description('Thông tin đăng nhập và phân quyền của học viên.')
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
                            'student' => 'Học viên',
                            'instructor' => 'Giảng viên',
                            'admin' => 'Quản trị viên',
                        ])
                        ->default('student')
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
                        ->required()
                        ->columnSpan(1),
                ]),

            Section::make('Hồ sơ cá nhân')
                ->description('Thông tin hiển thị công khai trên hồ sơ học viên.')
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

                    Textarea::make('bio')
                        ->label('Giới thiệu bản thân')
                        ->rows(4)
                        ->maxLength(1000)
                        ->placeholder('Mô tả ngắn về bản thân...'),
                ]),
        ]);
    }
}
