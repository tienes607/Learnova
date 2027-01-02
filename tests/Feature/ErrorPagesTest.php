<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

test('error pages are shown in Vietnamese without querying the database', function (int $status, string $title): void {
    config(['app.debug' => false]);
    Route::get('/_test/error', fn () => abort($status));
    DB::enableQueryLog();

    $this->get('/_test/error')->assertStatus($status)->assertSee($title)->assertSee('Về trang chủ');

    expect(DB::getQueryLog())->toBe([]);
})->with([
    [401, 'Bạn cần đăng nhập'],
    [403, 'Bạn không có quyền truy cập'],
    [404, 'Không tìm thấy trang'],
    [419, 'Phiên làm việc đã hết hạn'],
    [429, 'Bạn thao tác quá nhanh'],
    [500, 'Hệ thống đang gặp sự cố'],
    [503, 'Tạm thời chưa phục vụ được'],
]);

test('a forbidden page shows the specific Vietnamese reason and escapes it', function (): void {
    Route::get('/_test/error', fn () => abort(403, 'Khóa học <b>đang bị khóa</b>.'));

    $this->get('/_test/error')->assertForbidden()->assertSee('Khóa học <b>đang bị khóa</b>.');
});

test('an unexpected failure does not expose its message', function (): void {
    config(['app.debug' => false]);
    Route::get('/_test/error', fn () => throw new RuntimeException('secret-connection-string'));

    $this->get('/_test/error')->assertStatus(500)->assertSee('Hệ thống đang gặp sự cố')->assertDontSee('secret-connection-string');
});
