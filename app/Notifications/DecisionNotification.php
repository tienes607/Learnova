<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Throwable;

class DecisionNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $title, public string $message)
    {
        $this->afterCommit();
    }

    public function deliver(User $recipient): void
    {
        DB::afterCommit(function () use ($recipient): void {
            try {
                $recipient->notify($this);
            } catch (Throwable $exception) {
                // A synchronous queue failure must not invalidate a committed payment or delete its proof.
                report($exception);
            }
        });
    }

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)->subject($this->title)->line($this->message);
    }

    /** @return array{title: string, message: string} */
    public function toArray(User $notifiable): array
    {
        return ['title' => $this->title, 'message' => $this->message];
    }
}
