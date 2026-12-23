<?php

namespace App\Notifications;

use App\Models\Assignment;
use App\Models\Proposal;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ProposalAccepted extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Proposal $proposal, public Assignment $assignment)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database', \App\Notifications\Channels\ResilientMailChannel::class];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your proposal was accepted')
            ->line('Your proposal for '.$this->proposal->project->title.' is now an active assignment.');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'proposal_id' => $this->proposal->id,
            'assignment_id' => $this->assignment->id,
            'message' => 'Your proposal was accepted.',
        ];
    }
}
