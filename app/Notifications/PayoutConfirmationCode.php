<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PayoutConfirmationCode extends Notification
{
    public function __construct(public readonly string $payoutNumber, public readonly string $code, public readonly bool $forCancellation = false) {}

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        if ($this->forCancellation) {
            return (new MailMessage)
                ->subject('Mã hủy lệnh chi trả '.$this->payoutNumber)
                ->line('Mã hủy lệnh '.$this->payoutNumber.' là '.$this->code.'. Mã có hiệu lực trong 10 phút.')
                ->line('Hủy lệnh sẽ giải phóng số dư. Chỉ dùng mã này khi đã đối soát và chắc chắn ngân hàng không chuyển tiền.');
        }

        return (new MailMessage)
            ->subject('Mã xác nhận chi trả '.$this->payoutNumber)
            ->line('Mã xác nhận cho lệnh '.$this->payoutNumber.' là '.$this->code.'.')
            ->line('Mã có hiệu lực trong 10 phút.');
    }
}
