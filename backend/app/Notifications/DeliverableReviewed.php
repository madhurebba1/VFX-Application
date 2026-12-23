<?php

namespace App\Notifications;

use App\Models\Deliverable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DeliverableReviewed extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Deliverable $deliverable)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database', \App\Notifications\Channels\ResilientMailChannel::class];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your delivery was reviewed')
            ->line($this->deliverable->title.' is now '.$this->deliverable->status->value.'.');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'deliverable_id' => $this->deliverable->id,
            'status' => $this->deliverable->status->value,
            'message' => 'Your delivery was reviewed.',
        ];
    }
}
