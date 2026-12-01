<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;

class MomoGateway
{
    public const ENVIRONMENT = 'sandbox';

    private const HOST = 'test-payment.momo.vn';

    public function merchantAccount(): string
    {
        return (string) config('services.momo.partner_code');
    }

    public function hasCredentials(): bool
    {
        return filled($this->merchantAccount())
            && mb_strlen($this->merchantAccount()) <= 50
            && filled(config('services.momo.access_key'))
            && filled(config('services.momo.secret_key'));
    }

    public function canCreatePayment(): bool
    {
        $url = parse_url($this->callbackBaseUrl());

        return $this->hasCredentials()
            && filter_var($this->callbackBaseUrl(), FILTER_VALIDATE_URL) !== false
            && ($url['scheme'] ?? null) === 'https'
            && isset($url['host'])
            && ! isset($url['user'])
            && ! isset($url['pass'])
            && ! isset($url['query'])
            && ! isset($url['fragment']);
    }

    public function createPayment(Order $order, Payment $payment): ?string
    {
        $payload = [
            'amount' => (int) $payment->amount,
            'extraData' => '',
            'ipnUrl' => $this->callbackBaseUrl().route('payments.momo.ipn', absolute: false),
            'orderId' => $payment->provider_order_id,
            'orderInfo' => 'Learnova order '.$order->getKey(),
            'partnerCode' => $payment->merchant_account,
            'redirectUrl' => $this->callbackBaseUrl().route('orders.payment.show', ['order' => $order->order_number], absolute: false),
            'requestId' => $payment->request_id,
            'requestType' => 'captureWallet',
        ];

        try {
            $response = Http::acceptJson()->connectTimeout(5)->timeout(30)->withoutRedirecting()
                ->post('https://'.self::HOST.'/v2/gateway/api/create', [
                    ...$payload,
                    'autoCapture' => true,
                    'lang' => 'vi',
                    'signature' => $this->sign($payload),
                ]);
        } catch (ConnectionException) {
            return null;
        }

        $result = $response->json();

        if (! $response->successful()
            || ! is_array($result)
            || ! in_array($result['resultCode'] ?? null, [0, '0'], true)
            || ($result['partnerCode'] ?? null) !== $payment->merchant_account
            || ($result['orderId'] ?? null) !== $payment->provider_order_id
            || ($result['requestId'] ?? null) !== $payment->request_id
            || ! in_array($result['amount'] ?? null, [$payload['amount'], (string) $payload['amount']], true)) {
            return null;
        }

        $payUrl = $result['payUrl'] ?? null;

        return $this->isHostedPaymentUrl($payUrl) ? $payUrl : null;
    }

    /** @param array<string, int|string> $payload */
    public function verifyNotification(array $payload): bool
    {
        return hash_equals($this->sign(Arr::except($payload, 'signature')), strtolower($payload['signature']));
    }

    public function isHostedPaymentUrl(mixed $payUrl): bool
    {
        if (! is_string($payUrl) || ! filter_var($payUrl, FILTER_VALIDATE_URL)) {
            return false;
        }

        $url = parse_url($payUrl);

        return ($url['scheme'] ?? null) === 'https'
            && ($url['host'] ?? null) === self::HOST
            && ($url['port'] ?? 443) === 443
            && ! isset($url['user'])
            && ! isset($url['pass']);
    }

    /** @param array<string, int|string> $fields */
    private function sign(array $fields): string
    {
        $fields['accessKey'] = (string) config('services.momo.access_key');
        ksort($fields, SORT_STRING);

        $data = implode('&', array_map(fn (string $key): string => $key.'='.$fields[$key], array_keys($fields)));

        return hash_hmac('sha256', $data, (string) config('services.momo.secret_key'));
    }

    private function callbackBaseUrl(): string
    {
        return rtrim((string) (config('services.momo.callback_base_url') ?: config('app.url')), '/');
    }
}
