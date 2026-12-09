<?php
#WorkflowAlertMail.php
namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class WorkflowAlertMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * @var array<int, int>
     */
    public array $backoff = [10, 60, 300];

    public int $timeout = 30;

    /**
     * Create a new queued workflow alert message.
     *
     * @param  array<string, string>  $details
     */
    public function __construct(
        public string $subjectLine,
        public string $heading,
        public string $intro,
        public array $details,
        public string $closingText,
        public string $actionLabel,
        public string $actionUrl,
        public string $eventKey = 'workflow.alert',
    ) {
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->subjectLine,
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            markdown: 'mail.workflow-alert',
            with: [
                'heading' => $this->heading,
                'intro' => $this->intro,
                'details' => $this->details,
                'closingText' => $this->closingText,
                'actionLabel' => $this->actionLabel,
                'actionUrl' => $this->actionUrl,
            ],
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
