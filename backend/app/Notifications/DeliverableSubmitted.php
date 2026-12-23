<?php

namespace App\Notifications;

use App\Models\Deliverable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DeliverableSubmitted extends Notification implements ShouldQueue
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
            ->subject('A deliverable was submitted')
            ->line($this->deliverable->title.' is ready for review.');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'deliverable_id' => $this->deliverable->id,
            'assignment_id' => $this->deliverable->assignment_id,
            'message' => 'A deliverable was submitted.',
        ];
    }
}
