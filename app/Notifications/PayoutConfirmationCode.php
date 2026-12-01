<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PayoutConfirmationCode extends Notification
{
    public function __construct(public readonly string $payoutNumber, public readonly string $code) {}

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Mã xác nhận chi trả '.$this->payoutNumber)
            ->line('Mã xác nhận cho lệnh '.$this->payoutNumber.' là '.$this->code.'.')
            ->line('Mã có hiệu lực trong 10 phút.');
    }
}
