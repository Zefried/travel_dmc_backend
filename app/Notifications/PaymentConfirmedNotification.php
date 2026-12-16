<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class PaymentConfirmedNotification extends Notification
{
    use Queueable;

    public function __construct(protected array $data)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'message' => $this->data['message'],
            'booking_reference' => $this->data['booking_reference'],
            'paid_amount' => $this->data['paid_amount'],
            'remaining_amount' => $this->data['remaining_amount'],
            'agent_name' => $this->data['agent_name'] ?? null,
            'link' => $this->data['link'],
        ];
    }
}
