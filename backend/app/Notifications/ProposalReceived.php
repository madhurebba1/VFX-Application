<?php

namespace App\Notifications;

use App\Models\Proposal;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ProposalReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Proposal $proposal)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database', \App\Notifications\Channels\ResilientMailChannel::class];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('New proposal on '.$this->proposal->project->title)
            ->line($this->proposal->user->name.' submitted a proposal for '.$this->proposal->role_title.'.');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'proposal_id' => $this->proposal->id,
            'project_id' => $this->proposal->project_id,
            'message' => 'A new proposal was submitted.',
        ];
    }
}
