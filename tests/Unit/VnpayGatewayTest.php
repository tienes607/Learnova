<?php

use App\Services\VnpayGateway;

test('checkout resumes only URLs from the VNPAY sandbox payment endpoints', function (string $url, bool $accepted): void {
    expect((new VnpayGateway)->isHostedPaymentUrl($url))->toBe($accepted);
})->with([
    'sandbox checkout' => ['https://sandbox.vnpaytest.vn/paymentv2/vpcpay.html?vnp_Amount=500000', true],
    'previous sandbox checkout' => ['https://sandbox.vnpayment.vn/paymentv2/vpcpay.html?vnp_Amount=500000', true],
    'unencrypted' => ['http://sandbox.vnpaytest.vn/paymentv2/vpcpay.html?q=1', false],
    'other host' => ['https://example.test/paymentv2/vpcpay.html?q=1', false],
    'user information' => ['https://user@sandbox.vnpaytest.vn/paymentv2/vpcpay.html?q=1', false],
    'custom port' => ['https://sandbox.vnpaytest.vn:444/paymentv2/vpcpay.html?q=1', false],
    'another path' => ['https://sandbox.vnpaytest.vn/pay?q=1', false],
    'empty URL' => ['', false],
]);
