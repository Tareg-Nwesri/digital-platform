<?php

namespace App\Domain\Communication\Notifications;

use App\Domain\Communication\Models\Announcement;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * E-mails an announcement to its audience when the author ticks
 * "also send by e-mail", in each recipient's language (FR-COM-09).
 */
class AnnouncementPublishedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Announcement $announcement) {}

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
            ->subject(__('communication.mail.subject', ['title' => $this->announcement->localized('title')]))
            ->line(__('communication.mail.intro', ['audience' => $this->announcement->audienceLabel()]))
            ->line(Str::limit((string) $this->announcement->localized('body'), 1000))
            ->action(__('communication.mail.action'), route('announcements.index'));
    }
}
