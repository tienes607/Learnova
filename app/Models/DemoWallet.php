<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class DemoWallet extends Model
{
    public const PLATFORM = 'LEARNOVA-DEMO';

    protected $primaryKey = 'code';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    public function balance(): string
    {
        $transfers = Payout::query()->where('environment', 'sandbox')->where('status', 'succeeded');

        if ($this->instructor_id !== null) {
            return (string) $transfers->where('instructor_id', $this->instructor_id)
                ->whereIn('method', [Payout::DEMO_WALLET, Payout::VNPAY_SANDBOX])->sum('amount');
        }

        $receipts = Payment::query()->verifiedSettlement()
            ->where('environment', 'sandbox')->where('provider', 'vnpay')->select('amount');
        $movements = $receipts->toBase()->unionAll($transfers->where('method', Payout::DEMO_WALLET)->selectRaw('-amount AS amount')->toBase());

        return (string) DB::query()->fromSub($movements, 'movements')->sum('amount');
    }
}
