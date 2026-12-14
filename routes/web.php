<?php

use App\Http\Controllers\CourseRevisionController;
use App\Http\Controllers\Instructor\CourseController;
use App\Http\Controllers\Instructor\PlaceholderSectionController;
use App\Http\Controllers\LessonCompletionController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OrderPaymentController;
use App\Http\Controllers\PurchaseHistoryController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\ReviewReportController;
use App\Http\Controllers\Student\CatalogController;
use App\Http\Middleware\EnsureCourseInstructor;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\HtmlString;

Route::get('/', [CatalogController::class, 'home'])->name('home');
Route::get('/courses', [CatalogController::class, 'index'])->name('catalog.index');
Route::get('/courses/{course:slug}/thumbnail', [CatalogController::class, 'thumbnail'])->name('catalog.courses.thumbnail');
Route::get('/courses/{course:slug}', [CatalogController::class, 'show'])->withTrashed()->name('catalog.courses.show');
Route::post('/courses/{course:slug}/orders', [OrderController::class, 'store'])->withTrashed()->name('orders.store');
Route::post('/learn/{course}/lessons/{lesson}/complete', LessonCompletionController::class)
    ->middleware('auth')->scopeBindings()->name('courses.lessons.complete');

Route::middleware('auth')->controller(CourseRevisionController::class)->group(function (): void {
    Route::get('/learn/{course}', 'learn')->name('courses.learn');
    Route::get('/revisions/{revision}/preview', 'preview')->name('revisions.preview');
    Route::get('/revisions/{revision}/assets/{asset}', 'asset')->whereNumber('asset')->name('revisions.asset');
});

Route::post('/reviews/{review}/reports', [ReviewReportController::class, 'store'])
    ->middleware('auth')->name('reviews.reports.store');
Route::delete('/reviews/{review}', [ReviewController::class, 'destroy'])
    ->middleware('auth')->name('reviews.destroy');

Route::get('/orders', [PurchaseHistoryController::class, 'index'])
    ->can('viewPurchaseHistory', Order::class)->name('orders.index');
Route::get('/orders/{order:order_number}/payment', [OrderPaymentController::class, 'show'])
    ->can('viewPayment', 'order')->name('orders.payment.show');
Route::post('/orders/{order:order_number}/payments/vnpay', [OrderPaymentController::class, 'store'])
    ->can('viewPayment', 'order')->name('orders.payment.vnpay');
Route::get('/payments/vnpay/ipn', [OrderPaymentController::class, 'receiveNotification'])
    ->name('payments.vnpay.ipn');

Route::prefix('instructor')->name('instructor.')
    ->middleware(EnsureCourseInstructor::class)
    ->group(function (): void {
        Route::get('dashboard', PlaceholderSectionController::class)
            ->defaults('section', 'dashboard')
            ->name('dashboard');
        Route::resource('courses', CourseController::class)->only(['index', 'create', 'store', 'edit', 'update']);
        Route::get('courses/{course}/curriculum', [CourseController::class, 'curriculum'])
            ->name('courses.curriculum');
        Route::get('courses/{course}/sections/{section}/lessons/create', [CourseController::class, 'createLesson'])
            ->name('courses.lessons.create');
        Route::get('courses/{course}/lessons/{lesson}/edit', [CourseController::class, 'editLesson'])
            ->name('courses.lessons.edit');
        Route::get('courses/{course}/lessons/{lesson}/preview', [CourseController::class, 'previewLesson'])
            ->name('courses.lessons.preview');
        Route::get('courses/{course}/lessons/{lesson}/assets/{asset}', [CourseController::class, 'lessonAsset'])
            ->name('courses.lessons.assets.show');
        Route::get('courses/{course}/thumbnail', [CourseController::class, 'thumbnail'])
            ->name('courses.thumbnail');
        Route::get('students', PlaceholderSectionController::class)
            ->defaults('section', 'students')
            ->name('students.index');
        Route::get('reviews', PlaceholderSectionController::class)
            ->defaults('section', 'reviews')
            ->name('reviews.index');
        Route::get('revenue', PlaceholderSectionController::class)
            ->defaults('section', 'revenue')
            ->name('revenue.index');
        Route::get('payouts', PlaceholderSectionController::class)
            ->defaults('section', 'payouts')
            ->name('payouts.index');
        Route::get('profile', PlaceholderSectionController::class)
            ->defaults('section', 'profile')
            ->name('profile.edit');
    });

if (app()->isLocal()) {
    Route::get('/_preview/instructor-shell', function () {
        $previewUser = new User([
            'name' => 'Giảng viên Learnova',
        ]);
        $previewUser->email_verified_at = now();

        return view('layouts.instructor', [
            'title' => 'Xem trước Shell Giảng viên',
            'heading' => 'Khung giao diện Giảng viên (Task 0.3)',
            'activeNav' => 'courses',
            'user' => $previewUser,
            'slot' => new HtmlString(
                '<section class="rounded-panel border border-line bg-surface p-6">'
                .'<h2 class="font-heading text-heading-3 text-ink">Vùng nội dung chính</h2>'
                .'<p class="mt-2 text-body text-muted">Đây là khung xem trước ở môi trường local cho Task 0.3 (Shell Instructor). Các biểu mẫu và màn hình nghiệp vụ sẽ được gắn vào vùng này ở các task tiếp theo.</p>'
                .'</section>'
            ),
        ]);
    })->name('preview.instructor-shell');
}

require __DIR__.'/auth.php';
