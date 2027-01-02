<?php

use App\Http\Controllers\CourseRevisionController;
use App\Http\Controllers\FreeEnrollmentController;
use App\Http\Controllers\Instructor\CourseController;
use App\Http\Controllers\Instructor\InstructorDashboardController;
use App\Http\Controllers\Instructor\InstructorReportController;
use App\Http\Controllers\Instructor\PayoutAccountController;
use App\Http\Controllers\Instructor\RevenueHistoryController;
use App\Http\Controllers\LessonCompletionController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OrderPaymentController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PurchaseHistoryController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\ReviewReportController;
use App\Http\Controllers\Student\CatalogController;
use App\Http\Controllers\Student\LearningController;
use App\Http\Middleware\EnsureCourseInstructor;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\HtmlString;

Route::get('/', [CatalogController::class, 'home'])->name('home');
Route::get('/courses', [CatalogController::class, 'index'])->name('catalog.index');
Route::get('/courses/{course:slug}/thumbnail', [CatalogController::class, 'thumbnail'])->name('catalog.courses.thumbnail');
Route::get('/courses/{course:slug}/instructor-avatar', [CatalogController::class, 'instructorAvatar'])->name('catalog.courses.instructor-avatar');
Route::get('/courses/{course:slug}', [CatalogController::class, 'show'])->withTrashed()->name('catalog.courses.show');
Route::post('/courses/{course:slug}/orders', [OrderController::class, 'store'])->withTrashed()->name('orders.store');
Route::post('/courses/{course:slug}/enroll-free', [FreeEnrollmentController::class, 'store'])->withTrashed()->name('courses.enroll-free');
Route::post('/revisions/courses/{course}/lessons/{lesson}/complete', LessonCompletionController::class)
    ->middleware('auth')->scopeBindings()->name('courses.lessons.complete');

Route::middleware('auth')->controller(CourseRevisionController::class)->group(function (): void {
    Route::get('/revisions/courses/{course}/learn', 'learn')->name('courses.learn');
    Route::get('/revisions/{revision}/preview', 'preview')->name('revisions.preview');
    Route::get('/revisions/{revision}/assets/{asset}', 'asset')->whereNumber('asset')->name('revisions.asset');
});

Route::post('/reviews/{review}/reports', [ReviewReportController::class, 'store'])
    ->middleware('auth')->name('reviews.reports.store');
Route::post('/courses/{course:slug}/reviews', [ReviewController::class, 'store'])
    ->middleware('auth')->name('reviews.store');
Route::put('/reviews/{review}', [ReviewController::class, 'update'])
    ->middleware('auth')->name('reviews.update');
Route::delete('/reviews/{review}', [ReviewController::class, 'destroy'])
    ->middleware('auth')->name('reviews.destroy');

Route::middleware('auth')->group(function (): void {
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markRead'])
        ->whereUuid('notification')->name('notifications.read');

    Route::get('/my-courses', [LearningController::class, 'index'])->name('learning.index');
    Route::get('/learn/{course:slug}/thumbnail', [LearningController::class, 'thumbnail'])->name('learning.courses.thumbnail');
    Route::get('/learn/{course:slug}', [LearningController::class, 'show'])->name('learning.show');
    Route::get('/learn/{course:slug}/lessons/{lessonId}', [LearningController::class, 'showLesson'])
        ->whereNumber('lessonId')
        ->name('learning.lessons.show');
    Route::post('/learn/{course:slug}/lessons/{lessonId}/media-url', [LearningController::class, 'mediaUrl'])
        ->whereNumber('lessonId')
        ->middleware('throttle:60,1')
        ->name('learning.lessons.media-url');
    Route::get('/learn/{course:slug}/lessons/{lessonId}/stream/{assetId}', [LearningController::class, 'streamLocalAsset'])
        ->whereNumber('lessonId')
        ->whereNumber('assetId')
        ->middleware('signed')
        ->name('learning.lessons.stream');
    Route::get('/learn/{course:slug}/lessons/{lessonId}/documents/{assetId}', [LearningController::class, 'downloadDocument'])
        ->whereNumber('lessonId')
        ->whereNumber('assetId')
        ->name('learning.lessons.documents.show');
    Route::post('/learn/{course:slug}/lessons/{lessonId}/progress', [LearningController::class, 'saveProgress'])
        ->whereNumber('lessonId')
        ->middleware('throttle:120,1')
        ->name('learning.lessons.progress');
    Route::post('/learn/{course:slug}/lessons/{lessonId}/complete', [LearningController::class, 'completeLesson'])
        ->whereNumber('lessonId')
        ->middleware('throttle:60,1')
        ->name('learning.lessons.complete');
});

Route::middleware('auth')->controller(ProfileController::class)->group(function (): void {
    Route::get('/profile', 'edit')->name('profile.edit');
    Route::put('/profile', 'update')->name('profile.update');
    Route::put('/profile/password', 'updatePassword')->name('profile.password.update');
    Route::get('/profile/avatar', 'avatar')->name('profile.avatar');
});

Route::get('/orders', [PurchaseHistoryController::class, 'index'])
    ->can('viewPurchaseHistory', Order::class)->name('orders.index');
Route::get('/orders/{order:order_number}/payment', [OrderPaymentController::class, 'show'])
    ->can('viewPayment', 'order')->name('orders.payment.show');
Route::post('/orders/{order:order_number}/payments/vnpay', [OrderPaymentController::class, 'store'])
    ->can('viewPayment', 'order')->name('orders.payment.vnpay');
Route::post('/orders/{order:order_number}/payments/vnpay/check', [OrderPaymentController::class, 'check'])
    ->can('viewPayment', 'order')->name('orders.payment.check');
Route::get('/payments/vnpay/ipn', [OrderPaymentController::class, 'receiveNotification'])
    ->name('payments.vnpay.ipn');

Route::prefix('instructor')->name('instructor.')
    ->middleware(EnsureCourseInstructor::class)
    ->group(function (): void {
        Route::get('dashboard', InstructorDashboardController::class)->name('dashboard');
        Route::resource('courses', CourseController::class)->only(['index', 'create', 'store', 'edit', 'update']);
        Route::get('courses/statistics', [InstructorReportController::class, 'courseStats'])
            ->name('courses.statistics');
        Route::get('courses/{course}/rating', [InstructorReportController::class, 'courseRating'])
            ->name('courses.rating');
        Route::get('courses/{course}/curriculum', [CourseController::class, 'curriculum'])
            ->name('courses.curriculum');
        Route::get('courses/{course}/publication', [CourseController::class, 'publication'])
            ->name('courses.publication');
        Route::post('courses/{course}/submit', [CourseController::class, 'submitForReview'])
            ->name('courses.submit');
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
        Route::get('students', [InstructorReportController::class, 'students'])->name('students.index');
        Route::get('reviews', [InstructorReportController::class, 'reviews'])
            ->name('reviews.index');
        Route::get('revenue', [InstructorReportController::class, 'revenue'])
            ->name('revenue.index');
        Route::get('payouts', [RevenueHistoryController::class, 'index'])
            ->name('payouts.index');
        Route::get('payouts/{payout}/evidence', [RevenueHistoryController::class, 'downloadEvidence'])
            ->name('payouts.evidence.download');
        Route::put('payout-account', [PayoutAccountController::class, 'update'])
            ->name('payout-account.update');
        Route::post('demo-wallet', [PayoutAccountController::class, 'activateDemoWallet'])
            ->name('demo-wallet.activate');
        Route::get('profile', [ProfileController::class, 'editInstructor'])->name('profile.edit');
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
