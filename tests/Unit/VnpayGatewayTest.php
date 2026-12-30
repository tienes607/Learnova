<?php

use App\Services\VnpayGateway;
use Tests\TestCase;

uses(TestCase::class);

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

test('production checkout resumes only the configured VNPAY payment endpoint', function (): void {
    $this->app->detectEnvironment(fn (): string => 'production');
    $endpoint = 'https://pay.vnpay.vn/paymentv2/vpcpay.html';
    config([
        'services.vnpay.allow_sandbox_in_production' => false,
        'services.vnpay.production.payment_url' => $endpoint,
    ]);

    $gateway = new VnpayGateway;
    expect($gateway->isHostedPaymentUrl($endpoint.'?vnp_Amount=500000'))->toBeTrue()
        ->and($gateway->isHostedPaymentUrl('https://sandbox.vnpaytest.vn/paymentv2/vpcpay.html?vnp_Amount=500000'))->toBeFalse()
        ->and($gateway->isHostedPaymentUrl($endpoint.'/other?vnp_Amount=500000'))->toBeFalse();
});
