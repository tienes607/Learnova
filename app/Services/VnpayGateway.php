<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;

class VnpayGateway
{
    public const ENVIRONMENT = 'sandbox';

    private const PAYMENT_URL = 'https://sandbox.vnpaytest.vn/paymentv2/vpcpay.html';

    private const PREVIOUS_PAYMENT_URL = 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html';

    public function merchantAccount(): string
    {
        return (string) config('services.vnpay.tmn_code');
    }

    public function hasCredentials(): bool
    {
        return preg_match('/\A[A-Za-z0-9]{8}\z/', $this->merchantAccount()) === 1
            && filled(config('services.vnpay.hash_secret'));
    }

    public function canCreatePayment(): bool
    {
        $base = $this->callbackBaseUrl();
        $url = parse_url($base);

        return $this->hasCredentials() && filter_var($base, FILTER_VALIDATE_URL) !== false
            && ($url['scheme'] ?? null) === 'https' && isset($url['host'])
            && ! isset($url['user']) && ! isset($url['pass']) && ! isset($url['query']) && ! isset($url['fragment']);
    }

    public function createPayment(Order $order, Payment $payment, string $ipAddress): string
    {
        $fields = [
            'vnp_Version' => '2.1.0',
            'vnp_Command' => 'pay',
            'vnp_TmnCode' => $payment->merchant_account,
            'vnp_Amount' => (string) ((int) $payment->amount * 100),
            'vnp_CurrCode' => 'VND',
            'vnp_TxnRef' => $payment->provider_order_id,
            'vnp_OrderInfo' => 'Thanh toan don hang '.$order->getKey(),
            'vnp_OrderType' => 'other',
            'vnp_Locale' => 'vn',
            'vnp_ReturnUrl' => $this->callbackBaseUrl().route('orders.payment.show', $order->order_number, absolute: false),
            'vnp_IpAddr' => $ipAddress,
            'vnp_CreateDate' => now('Asia/Ho_Chi_Minh')->format('YmdHis'),
            'vnp_ExpireDate' => $order->expires_at->setTimezone('Asia/Ho_Chi_Minh')->format('YmdHis'),
        ];

        $query = $this->canonicalQuery($fields);

        return self::PAYMENT_URL.'?'.$query.'&vnp_SecureHash='.$this->signature($query);
    }

    /** @param array<string, string> $fields */
    public function verifyNotification(array $fields): bool
    {
        $signature = $fields['vnp_SecureHash'];
        unset($fields['vnp_SecureHash'], $fields['vnp_SecureHashType']);

        return hash_equals($this->signature($this->canonicalQuery($fields)), strtolower($signature));
    }

    public function isHostedPaymentUrl(string $url): bool
    {
        return str_starts_with($url, self::PAYMENT_URL.'?')
            || str_starts_with($url, self::PREVIOUS_PAYMENT_URL.'?');
    }

    /** @param array<string, string> $fields */
    private function canonicalQuery(array $fields): string
    {
        ksort($fields, SORT_STRING);

        return http_build_query($fields, '', '&', PHP_QUERY_RFC1738);
    }

    private function signature(string $query): string
    {
        return hash_hmac('sha512', $query, (string) config('services.vnpay.hash_secret'));
    }

    private function callbackBaseUrl(): string
    {
        return rtrim((string) (config('services.vnpay.callback_base_url') ?: config('app.url')), '/');
    }
}
