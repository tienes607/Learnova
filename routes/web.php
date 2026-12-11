<?php

use App\Http\Controllers\OrderPaymentController;
use App\Http\Controllers\PurchaseHistoryController;
use App\Models\Order;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
})->name('home');

Route::get('/orders', [PurchaseHistoryController::class, 'index'])
    ->can('viewPurchaseHistory', Order::class)->name('orders.index');
Route::get('/orders/{order:order_number}/payment', [OrderPaymentController::class, 'show'])
    ->can('viewPayment', 'order')->name('orders.payment.show');
Route::post('/orders/{order:order_number}/payments/vnpay', [OrderPaymentController::class, 'store'])
    ->can('viewPayment', 'order')->name('orders.payment.vnpay');
Route::get('/payments/vnpay/ipn', [OrderPaymentController::class, 'receiveNotification'])
    ->name('payments.vnpay.ipn');

require __DIR__.'/auth.php';
