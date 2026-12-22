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
            ->subject(($inviter ? "{$inviter} invited you" : "You're invited")." to join {$company} on WatNexus")
            ->greeting($this->invitation->name ? "Hi {$this->invitation->name}, you're invited" : "You're invited to {$company}")
            ->line(($inviter ? "**{$inviter}** has" : 'You have been').
                " invited you to join **{$company}** on WatNexus as **{$role}**, so you can answer customers on WhatsApp together from one shared inbox.")
            ->action('Accept invitation', route('team.invitations.show', $this->token))
            ->line('The invitation is valid until '.$this->invitation->expires_at->format('j F Y').'. Not expecting it? You can safely ignore this email.');
    }
}
