<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Payout;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class VnpayGateway
{
    public const ENVIRONMENT = 'sandbox';

    private const TIMEZONE = 'Asia/Ho_Chi_Minh';

    private const PAYMENT_URL = 'https://sandbox.vnpaytest.vn/paymentv2/vpcpay.html';

    private const PREVIOUS_PAYMENT_URL = 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html';

    private const QUERY_URL = 'https://sandbox.vnpayment.vn/merchant_webapi/api/transaction';

    private const QUERY_RESPONSE_FIELDS = [
        'vnp_ResponseId', 'vnp_Command', 'vnp_ResponseCode', 'vnp_Message', 'vnp_TmnCode',
        'vnp_TxnRef', 'vnp_Amount', 'vnp_BankCode', 'vnp_PayDate', 'vnp_TransactionNo',
        'vnp_TransactionType', 'vnp_TransactionStatus', 'vnp_OrderInfo', 'vnp_PromotionCode', 'vnp_PromotionAmount',
    ];

    public function merchantAccount(): string
    {
        return trim((string) config('services.vnpay.tmn_code'));
    }

    public function hasCredentials(): bool
    {
        return $this->credentialErrors() === [];
    }

    /** @return list<string> */
    private function credentialErrors(): array
    {
        if (! Payment::usesSandbox()) {
            return ['VNPAY Sandbox đang tắt.'];
        }

        $errors = [];
        $merchant = $this->merchantAccount();
        if ($merchant === '') {
            $errors[] = config('services.vnpay.tmn_code') === null
                ? 'Chưa cấu hình VNPAY_TMN_CODE.'
                : 'VNPAY_TMN_CODE đang trống.';
        } elseif (! preg_match('/\A[A-Za-z0-9]{8}\z/', $merchant)) {
            $errors[] = 'VNPAY_TMN_CODE phải gồm đúng 8 ký tự chữ hoặc số.';
        }

        $secret = config('services.vnpay.hash_secret');
        if (! is_string($secret) || blank($secret)) {
            $errors[] = 'Chưa cấu hình VNPAY_HASH_SECRET.';
        }

        return $errors;
    }

    public function canCreatePayment(): bool
    {
        return $this->checkoutConfigurationError() === null;
    }

    public function checkoutConfigurationError(): ?string
    {
        $errors = $this->credentialErrors();
        $base = $this->callbackBaseUrl();
        $url = parse_url($base);

        if (! filter_var($base, FILTER_VALIDATE_URL) || ($url['scheme'] ?? null) !== 'https' || ! isset($url['host'])) {
            $errors[] = 'Hãy đặt VNPAY_CALLBACK_BASE_URL thành địa chỉ HTTPS công khai của ứng dụng.';
        } elseif (isset($url['user']) || isset($url['pass']) || isset($url['query']) || isset($url['fragment'])) {
            $errors[] = 'VNPAY_CALLBACK_BASE_URL không được chứa thông tin đăng nhập, chuỗi truy vấn hoặc dấu #.';
        }

        return $errors === [] ? null : implode(' ', $errors);
    }

    public function ipnUrl(): ?string
    {
        return $this->canCreatePayment() ? $this->callbackBaseUrl().route('payments.vnpay.ipn', absolute: false) : null;
    }

    public function createPayment(Order $order, Payment $payment, string $ipAddress): string
    {
        return $this->checkoutUrl($payment->merchant_account, $payment->amount, $payment->provider_order_id,
            'Thanh toan don hang '.$order->getKey(), route('orders.payment.show', $order->order_number, absolute: false),
            $ipAddress, $order->expires_at);
    }

    public function createPayoutPayment(Payout $payout, string $ipAddress): string
    {
        return $this->checkoutUrl($payout->channel_account, $payout->amount, $payout->vnpayReference(),
            'Chi tra demo giang vien '.$payout->getKey(), route('filament.admin.resources.revenue.payouts.view', $payout, absolute: false),
            $ipAddress, $payout->approved_at->addHour());
    }

    public static function supportsAmount(string $amount): bool
    {
        return $amount >= 5_000 && $amount <= 1_000_000_000;
    }

    private function checkoutUrl(string $merchant, string $amount, string $reference, string $description, string $returnPath, string $ipAddress, CarbonInterface $expiresAt): string
    {
        $fields = [
            'vnp_Version' => '2.1.0',
            'vnp_Command' => 'pay',
            'vnp_TmnCode' => $merchant,
            'vnp_Amount' => (string) ((int) $amount * 100),
            'vnp_CurrCode' => 'VND',
            'vnp_TxnRef' => $reference,
            'vnp_OrderInfo' => $description,
            'vnp_OrderType' => 'other',
            'vnp_Locale' => 'vn',
            'vnp_ReturnUrl' => $this->callbackBaseUrl().$returnPath,
            'vnp_IpAddr' => $ipAddress,
            'vnp_CreateDate' => now(self::TIMEZONE)->format('YmdHis'),
            'vnp_ExpireDate' => $expiresAt->setTimezone(self::TIMEZONE)->format('YmdHis'),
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

    public function canQuery(Payment|Payout $transaction): bool
    {
        if (! $this->hasCredentials() || $transaction->environment !== self::ENVIRONMENT) {
            return false;
        }

        if ($transaction instanceof Payout) {
            return $transaction->method === Payout::VNPAY_SANDBOX && $transaction->approved_at !== null
                && in_array($transaction->status, ['processing', 'unknown'], true)
                && $transaction->channel_account === $this->merchantAccount()
                && $this->isHostedPaymentUrl((string) $transaction->vnpay_checkout_url);
        }

        return $transaction->provider === 'vnpay' && $transaction->merchant_account === $this->merchantAccount()
            && in_array($transaction->status, ['pending', 'processing', 'unknown'], true)
            && $transaction->reconciliation_status !== 'resolved' && $this->isHostedPaymentUrl((string) $transaction->pay_url);
    }

    /** @return array<string, string>|null */
    public function queryPayment(Payment|Payout $transaction): ?array
    {
        if (! $this->canQuery($transaction)) {
            return null;
        }

        $url = $transaction instanceof Payout ? $transaction->vnpay_checkout_url : $transaction->pay_url;
        $reference = $transaction instanceof Payout ? $transaction->vnpayReference() : $transaction->provider_order_id;
        parse_str((string) parse_url($url, PHP_URL_QUERY), $checkout);
        $transactionDate = $checkout['vnp_CreateDate'] ?? null;
        if (! is_string($transactionDate) || $this->paymentDate($transactionDate) === null
            || ($checkout['vnp_TxnRef'] ?? null) !== $reference || ($checkout['vnp_TmnCode'] ?? null) !== $this->merchantAccount()) {
            return null;
        }

        $fields = [
            'vnp_RequestId' => (string) Str::ulid(),
            'vnp_Version' => '2.1.0',
            'vnp_Command' => 'querydr',
            'vnp_TmnCode' => $this->merchantAccount(),
            'vnp_TxnRef' => $reference,
            'vnp_TransactionDate' => $transactionDate,
            'vnp_CreateDate' => now(self::TIMEZONE)->format('YmdHis'),
            'vnp_IpAddr' => (string) config('services.vnpay.query_ip_address'),
            'vnp_OrderInfo' => 'Tra cuu giao dich '.$reference,
        ];
        $fields['vnp_SecureHash'] = $this->signature(implode('|', $fields));

        try {
            $response = Http::acceptJson()->withoutRedirecting()->connectTimeout(2)->timeout(4)->post(self::QUERY_URL, $fields);
        } catch (ConnectionException) {
            return null;
        }

        $payload = $response->successful() ? $response->json() : null;
        if (! is_array($payload)) {
            return null;
        }

        $result = [];
        foreach ([...self::QUERY_RESPONSE_FIELDS, 'vnp_SecureHash'] as $field) {
            $value = $payload[$field] ?? '';
            if ((! is_string($value) && ! is_int($value)) || strlen((string) $value) > 1024 || str_contains((string) $value, '|')) {
                return null;
            }

            $result[$field] = (string) $value;
        }

        return $result;
    }

    /** @param array<string, string> $fields */
    public function verifyQueryResponse(array $fields): bool
    {
        $values = array_map(fn (string $field): string => $fields[$field] ?? '', self::QUERY_RESPONSE_FIELDS);

        return hash_equals($this->signature(implode('|', $values)), strtolower($fields['vnp_SecureHash'] ?? ''));
    }

    /** @param array<string, string> $fields */
    public function deliveryKey(array $fields): string
    {
        ksort($fields, SORT_STRING);

        return hash('sha256', json_encode($fields, JSON_THROW_ON_ERROR));
    }

    public function paymentDate(?string $value): ?CarbonImmutable
    {
        if ($value === null || ! preg_match('/\A[1-9][0-9]{13}\z/', $value)) {
            return null;
        }

        $paidAt = CarbonImmutable::createFromFormat('!YmdHis', $value, self::TIMEZONE);

        return $paidAt?->format('YmdHis') === $value ? $paidAt->utc() : null;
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
        $callback = trim((string) config('services.vnpay.callback_base_url'));
        $appUrl = trim((string) config('app.url'));
        $domain = trim((string) config('services.vnpay.railway_public_domain'));
        if (filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            && ($callback === $domain || ($callback === '' && ! str_starts_with($appUrl, 'https://')))) {
            return 'https://'.$domain;
        }

        return rtrim($callback !== '' ? $callback : $appUrl, '/');
    }
}
