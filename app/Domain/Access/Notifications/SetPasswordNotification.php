<?php

namespace App\Domain\Access\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Welcomes someone whose account a department admin created and links to
 * the password reset page so they choose their own password (LLD 02 §6a).
 * Sent synchronously, like invitations, so nobody waits for the cron queue.
 */
class SetPasswordNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $token,
        public readonly string $departmentName,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('access.set_password.subject', ['name' => $this->departmentName]))
            ->greeting(__('access.set_password.greeting'))
            ->line(__('access.set_password.intro', ['name' => $this->departmentName]))
            ->action(__('access.set_password.action'), route('password.reset', [
                'token' => $this->token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ]))
            ->line(__('access.set_password.expires', ['minutes' => config('auth.passwords.users.expire')]));
    }
}
