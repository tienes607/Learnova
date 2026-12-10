<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

class PlaceholderSectionController extends Controller
{
    /** @var array<string, array{title: string, heading: string, activeNav: string, description: string, actionLabel?: string, actionRoute?: string}> */
    private const SECTIONS = [
        'dashboard' => [
            'title' => 'Tổng quan',
            'heading' => 'Tổng quan',
            'activeNav' => 'dashboard',
            'description' => 'Phần tổng quan giảng dạy hiện chưa có nội dung.',
        ],
        'courses' => [
            'title' => 'Khóa học của tôi',
            'heading' => 'Khóa học của tôi',
            'activeNav' => 'courses',
            'description' => 'Danh sách khóa học hiện chưa có nội dung. Bạn có thể tạo bản nháp khóa học mới ngay bây giờ.',
            'actionLabel' => 'Tạo khóa học mới',
            'actionRoute' => 'instructor.courses.create',
        ],
        'students' => [
            'title' => 'Học viên',
            'heading' => 'Học viên',
            'activeNav' => 'students',
            'description' => 'Phần quản lý học viên hiện chưa có nội dung.',
        ],
        'reviews' => [
            'title' => 'Đánh giá',
            'heading' => 'Đánh giá',
            'activeNav' => 'reviews',
            'description' => 'Phần quản lý đánh giá hiện chưa có nội dung.',
        ],
        'revenue' => [
            'title' => 'Báo cáo doanh thu',
            'heading' => 'Báo cáo doanh thu',
            'activeNav' => 'revenue',
            'description' => 'Phần báo cáo doanh thu hiện chưa có nội dung.',
        ],
        'payouts' => [
            'title' => 'Số dư & chi trả',
            'heading' => 'Số dư & chi trả',
            'activeNav' => 'payouts',
            'description' => 'Phần số dư & chi trả hiện chưa có nội dung.',
        ],
        'profile' => [
            'title' => 'Cài đặt tài khoản',
            'heading' => 'Cài đặt tài khoản',
            'activeNav' => 'profile',
            'description' => 'Phần cài đặt tài khoản hiện chưa có nội dung.',
        ],
    ];

    public function __invoke(string $section): View
    {
        abort_unless(isset(self::SECTIONS[$section]), 404);

        $config = self::SECTIONS[$section];

        return view('instructor.placeholder', [
            'title' => $config['title'],
            'heading' => $config['heading'],
            'activeNav' => $config['activeNav'],
            'description' => $config['description'],
            'actionLabel' => $config['actionLabel'] ?? null,
            'actionRoute' => $config['actionRoute'] ?? null,
        ]);
    }
}
