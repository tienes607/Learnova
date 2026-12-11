<?php

namespace App;

use Illuminate\Http\JsonResponse;

enum VnpayAcknowledgement: string
{
    case Confirmed = '00';
    case OrderNotFound = '01';
    case AlreadyConfirmed = '02';
    case InvalidAmount = '04';
    case InvalidSignature = '97';
    case InvalidRequest = '99';

    public function response(): JsonResponse
    {
        $message = match ($this) {
            self::Confirmed => 'Confirm Success',
            self::OrderNotFound => 'Order not found',
            self::AlreadyConfirmed => 'Order already confirmed',
            self::InvalidAmount => 'Invalid amount',
            self::InvalidSignature => 'Invalid signature',
            self::InvalidRequest => 'Invalid request',
        };

        return response()->json(['RspCode' => $this->value, 'Message' => $message])
            ->header('Cache-Control', 'no-store');
    }
}
