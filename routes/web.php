<?php

use App\Http\Controllers\OrderPaymentController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
})->name('home');

Route::get('/orders/{order:order_number}/payment', [OrderPaymentController::class, 'show'])
    ->can('viewPayment', 'order')->name('orders.payment.show');
Route::post('/orders/{order:order_number}/payments/momo', [OrderPaymentController::class, 'store'])
    ->can('viewPayment', 'order')->name('orders.payment.momo');
Route::post('/payments/momo/ipn', [OrderPaymentController::class, 'receiveNotification'])
    ->name('payments.momo.ipn');
