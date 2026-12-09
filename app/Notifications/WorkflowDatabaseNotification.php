<?php
#WorkflowDatabaseNotification.php
namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class WorkflowDatabaseNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $eventKey,
        public string $title,
        public string $body,
        public string $actionUrl,
        public string $actionLabel = 'Open',
        public string $tone = 'sky',
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * Get the array representation of the notification stored in the database.
     *
     * @return array<string, string>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'event_key' => $this->eventKey,
            'title' => $this->title,
            'body' => $this->body,
            'action_url' => $this->actionUrl,
            'action_label' => $this->actionLabel,
            'tone' => $this->tone,
        ];
    }

    /**
     * Map workflow event keys into UI color tones.
     */
    public static function toneForEvent(string $eventKey): string
    {
        $lower = strtolower($eventKey);

        if (str_contains($lower, 'return') || str_contains($lower, 'reject') || str_contains($lower, 'declin')) {
            return 'rose';
        }
        if (str_contains($lower, 'approv') || str_contains($lower, 'evaluat')) {
            return 'emerald';
        }
        if (str_contains($lower, 'remind') || str_contains($lower, 'unlock')) {
            return 'amber';
        }
        if (str_contains($lower, 'endors') || str_contains($lower, 'submit')) {
            return 'indigo';
        }

        return 'sky';
    }
}
