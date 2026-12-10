<?php

namespace App\Notifications;

use App\Models\TeamInvitation;
use App\Services\Team\TeamService;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TeamInvitationNotification extends Notification
{
    public function __construct(public TeamInvitation $invitation, public string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $company = $this->invitation->company->name;
        $inviter = $this->invitation->inviter?->name;
        $role = TeamService::ROLES[$this->invitation->role] ?? 'Agent';

        return (new MailMessage)
            ->subject("You're invited to join {$company} on ".config('app.name'))
            ->greeting($this->invitation->name ? "Hi {$this->invitation->name}," : 'Hi,')
            ->line(($inviter ? "{$inviter} has" : 'You have been').
                " invited you to join **{$company}** on ".config('app.name')." as **{$role}**, to reply to customers on WhatsApp together.")
            ->action('Accept invitation', route('team.invitations.show', $this->token))
            ->line('This invitation expires on '.$this->invitation->expires_at->format('j M Y').'. If you weren\'t expecting it, you can ignore this email.');
    }
}
