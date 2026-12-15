<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class CreateLearnovaUser extends Command
{
    protected $signature = 'learnova:create-user
        {email : Email đăng nhập}
        {name : Họ và tên}
        {--role=student : admin, instructor hoặc student}';

    protected $description = 'Tạo tài khoản production với mật khẩu nhập ẩn, không ghi đè tài khoản hiện có';

    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Hãy chạy trong terminal tương tác để nhập mật khẩu ẩn.');

            return self::FAILURE;
        }

        $data = [
            'email' => mb_strtolower(trim($this->argument('email'))),
            'name' => trim($this->argument('name')),
            'role' => $this->option('role'),
        ];
        $validator = Validator::make($data, [
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'name' => ['required', 'string', 'max:255'],
            'role' => ['required', Rule::in([User::ROLE_ADMIN, User::ROLE_INSTRUCTOR, User::ROLE_STUDENT])],
        ]);
        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        $password = $this->secret('Mật khẩu', fallback: false);
        $confirmation = $this->secret('Nhập lại mật khẩu', fallback: false);
        $validator = Validator::make([
            'password' => $password,
            'password_confirmation' => $confirmation,
        ], [
            'password' => ['required', 'string', 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols()],
        ]);
        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        try {
            $user = new User([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $password,
            ]);
            $user->forceFill(['role' => $data['role'], 'status' => User::STATUS_ACTIVE])->saveOrFail();
        } catch (UniqueConstraintViolationException) {
            $this->error('Email đã tồn tại. Không thay đổi tài khoản hiện có.');

            return self::FAILURE;
        }

        $this->info("Đã tạo tài khoản {$user->email} với role {$user->role}.");

        return self::SUCCESS;
    }
}
