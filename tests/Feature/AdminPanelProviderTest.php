<?php

use App\Filament\Resources\Users\Pages\ListUsers;

test('a forbidden action tells the admin to check permissions', function (): void {
    $page = new ListUsers;

    expect($page->getErrorNotifications()[403])->toMatchArray([
        'title' => 'Bạn không có quyền thực hiện thao tác này.',
        'body' => 'Vui lòng tải lại trang để cập nhật quyền truy cập.',
    ]);
});

test('admin pages tell users to verify the result before retrying an interrupted request', function (string|int $status, string $title): void {
    $page = new ListUsers;

    $notifications = $page->getErrorNotifications();

    expect($notifications[$status])->toMatchArray([
        'title' => $title,
        'body' => 'Kiểm tra kết nối mạng và tải lại trang để xem kết quả trước khi thử lại.',
        'isHidden' => false,
        'isDisabled' => false,
    ]);
})->with([
    'no response' => ['', 'Không thể xác nhận kết quả thao tác.'],
    'request timeout' => [408, 'Yêu cầu quá thời gian phản hồi.'],
    'gateway timeout' => [504, 'Yêu cầu quá thời gian phản hồi.'],
]);
