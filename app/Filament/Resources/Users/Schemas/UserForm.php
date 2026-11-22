<?php

namespace App\Filament\Resources\Users\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('Họ và tên')
                ->required()
                ->maxLength(255),

            TextInput::make('email')
                ->label('Email')
                ->email()
                ->required()
                ->maxLength(255),

            TextInput::make('password')
                ->label('Mật khẩu')
                ->password()
                ->revealable()
                ->minLength(8)
                ->dehydrateStateUsing(fn (string $state): string => bcrypt($state))
                ->dehydrated(fn (?string $state): bool => filled($state))
                ->required(fn (string $operation): bool => $operation === 'create'),

            Select::make('role')
                ->label('Vai trò')
                ->options([
                    'student' => 'Học viên',
                    'instructor' => 'Giảng viên',
                    'admin' => 'Quản trị viên',
                ])
                ->required(),

            Select::make('status')
                ->label('Trạng thái')
                ->options([
                    'active' => 'Hoạt động',
                    'locked' => 'Bị khóa',
                ])
                ->required(),
        ]);
    }
}
