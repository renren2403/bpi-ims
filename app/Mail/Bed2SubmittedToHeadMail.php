<?php
#Bed2SubmittedToHeadMail.php
namespace App\Mail;

use App\Models\Bed2Plan;
use App\Models\FundSource;
use App\Models\OperatingUnit;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class Bed2SubmittedToHeadMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * @var array<int, int>
     */
    public array $backoff = [10, 60, 300];

    public int $timeout = 30;

    /**
     * Create a new message instance.
     */
    public function __construct(
        public OperatingUnit $operatingUnit,
        public User $submittedBy,
        public int $year,
        public int $planCount,
        public float $totalAnnualTarget,
        public ?Bed2Plan $bed2Plan = null,
        public ?FundSource $fundSource = null,
    ) {
        $this->bed2Plan?->loadMissing(['pap', 'performanceIndicator', 'fundSource']);
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        $unitCode = $this->operatingUnit->code ?? 'OU';
        $subject = $this->bed2Plan !== null
            ? "[BPI-IPMS Action Required] BED-2 Target Plan Submitted for Review ({$unitCode} - FY {$this->year})"
            : "[BPI-IPMS Action Required] {$this->planCount} BED-2 Target Plans Submitted for Review ({$unitCode} - FY {$this->year})";

        return new Envelope(
            subject: $subject,
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        $pap = $this->bed2Plan?->pap;
        $indicator = $this->bed2Plan?->performanceIndicator;
        $effectiveFundSource = $this->fundSource ?? $this->bed2Plan?->fundSource;
        $fundSourceLabel = $effectiveFundSource
            ? "[{$effectiveFundSource->code}] {$effectiveFundSource->name}"
            : null;
        $papLabel = $pap
            ? trim(($pap->code ? "{$pap->code} — " : '').$pap->name)
            : null;

        $reviewUrl = match (true) {
            $this->bed2Plan !== null => route('bed2-plans.show', $this->bed2Plan),
            $effectiveFundSource !== null => route('head.reviews.show', [
                'year' => $this->year,
                'fund_source_id' => $effectiveFundSource->id,
            ]),
            default => route('head.reviews.index', ['year' => $this->year]),
        };

        return new Content(
            markdown: 'mail.bed2-submitted-to-head',
            with: [
                'unitLabel' => "{$this->operatingUnit->name} ({$this->operatingUnit->code})",
                'year' => $this->year,
                'fundSourceLabel' => $fundSourceLabel,
                'submittedByName' => $this->submittedBy->name,
                'submittedByEmail' => $this->submittedBy->email,
                'planCount' => $this->planCount,
                'totalAnnualTarget' => number_format($this->totalAnnualTarget, 2),
                'papLabel' => $papLabel,
                'indicatorCode' => $indicator?->code,
                'indicatorName' => $indicator?->name,
                'isSinglePlan' => $this->bed2Plan !== null,
                'reviewUrl' => $reviewUrl,
                'submittedAt' => now()->format('F j, Y g:i A'),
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
