<?php

use App\Models\User;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;

it('renders the instructor shell with learnova theme, landmarks, skip link, and slot content', function () {
    $instructor = User::factory()->make([
        'name' => 'Trần Văn Hùng',
        'email_verified_at' => now(),
    ]);

    $html = view('layouts.instructor', [
        'title' => 'Thông tin khóa học',
        'heading' => 'Tạo khóa học mới',
        'activeNav' => 'courses',
        'user' => $instructor,
        'slot' => new HtmlString('<p>Nội dung biểu mẫu khóa học</p>'),
    ])->render();

    expect($html)
        ->toContain('data-theme="learnova"')
        ->toContain('<title>Thông tin khóa học — Learnova</title>')
        ->toContain('plus-jakarta-sans')
        ->toContain('href="#main-content"')
        ->toContain('id="main-content"')
        ->toContain('aria-label="Điều hướng giảng viên"')
        ->toContain('Tạo khóa học mới')
        ->toContain('Nội dung biểu mẫu khóa học')
        ->toContain('Trần Văn Hùng')
        ->toContain('Giảng viên · Đã xác thực')
        ->toContain('TH')
        ->not->toContain('Nguyễn Minh Anh')
        ->not->toContain('Dữ liệu minh họa')
        ->not->toContain('fluxAppearance');
});

it('renders sticky desktop sidebar positioning and real named links without fake hashes', function () {
    $html = view('layouts.instructor', [
        'heading' => 'Khóa học',
        'activeNav' => 'courses',
        'slot' => new HtmlString('<div>Body</div>'),
    ])->render();

    expect($html)
        ->toContain('lg:sticky')
        ->toContain('lg:top-0')
        ->toContain('lg:h-screen')
        ->toContain('href="'.route('home').'"')
        ->toContain('href="'.route('instructor.dashboard').'"')
        ->toContain('href="'.route('instructor.courses.index').'"')
        ->toContain('href="'.route('instructor.students.index').'"')
        ->toContain('href="'.route('instructor.reviews.index').'"')
        ->toContain('href="'.route('instructor.revenue.index').'"')
        ->toContain('href="'.route('instructor.payouts.index').'"')
        ->toContain('href="'.route('instructor.profile.edit').'"')
        ->toContain('aria-current="page"')
        ->not->toContain('href="#"');
});

it('renders breadcrumbs with named route links only when routes exist', function () {
    $html = Blade::render('<x-navigation.breadcrumbs :items="$items" />', [
        'items' => [
            ['label' => 'Trang chủ', 'route' => 'home'],
            ['label' => 'Khóa học của tôi', 'route' => 'instructor.courses.index'],
            ['label' => 'Chưa đăng ký', 'route' => 'instructor.unregistered.placeholder'],
            ['label' => 'Thông tin khóa học'],
        ],
    ]);

    expect($html)
        ->toContain('aria-label="Đường dẫn"')
        ->toContain('href="'.route('home').'"')
        ->toContain('href="'.route('instructor.courses.index').'"')
        ->toContain('Chưa đăng ký')
        ->toContain('aria-current="page"')
        ->toContain('Thông tin khóa học')
        ->not->toContain('href="#"');
});

it('escapes untrusted user names and headings in the instructor shell', function () {
    $instructor = User::factory()->make([
        'name' => '<script>alert(1)</script>',
        'email_verified_at' => null,
    ]);

    $html = view('layouts.instructor', [
        'heading' => '<img src=x onerror=alert(1)>',
        'user' => $instructor,
        'slot' => new HtmlString('<p>Safe</p>'),
    ])->render();

    expect($html)
        ->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')
        ->toContain('&lt;img src=x onerror=alert(1)&gt;')
        ->not->toContain('<script>alert(1)</script>')
        ->not->toContain('<img src=x onerror=alert(1)>');
});

it('keeps only the current page of the header breadcrumbs on small screens', function () {
    $items = [['label' => 'Không gian giảng viên'], ['label' => 'Tài khoản']];

    expect(Blade::render('<x-navigation.breadcrumbs :items="$items" compact />', ['items' => $items]))
        ->toMatch('/<li class="hidden shrink-0 sm:block">\s*<span[^>]*>\s*Không gian giảng viên/u')
        ->toMatch('/<li class="min-w-0">\s*<span\s+aria-current="page"[^>]*>\s*Tài khoản/u')
        ->and(Blade::render('<x-navigation.breadcrumbs :items="$items" />', ['items' => $items]))
        ->not->toContain('sm:block');
});
