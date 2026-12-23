<?php

namespace App\Notifications;

use App\Models\OrganizationInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrganizationInvitationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public OrganizationInvitation $invitation)
    {
    }

    public function via(object $notifiable): array
    {
        return $notifiable instanceof \App\Models\User
            ? ['database', \App\Notifications\Channels\ResilientMailChannel::class]
            : [\App\Notifications\Channels\ResilientMailChannel::class];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = rtrim((string) config('app.frontend_url'), '/')
            .'/login?invitation='.$this->invitation->token;

        return (new MailMessage)
            ->subject('Join '.$this->invitation->organization->name.' on RebbaStudio')
            ->line('You have been invited as '.$this->invitation->role->value.'.')
            ->action('Open RebbaStudio', $url);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'organization_id' => $this->invitation->organization_id,
            'message' => 'You were invited to an organization.',
        ];
    }
}
