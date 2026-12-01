<?php

namespace App\Mail;

use App\Models\Bed2Plan;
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
    ) {
        $this->bed2Plan?->loadMissing(['pap', 'performanceIndicator']);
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
        $papLabel = $pap
            ? trim(($pap->code ? "{$pap->code} — " : '').$pap->name)
            : null;

        return new Content(
            markdown: 'mail.bed2-submitted-to-head',
            with: [
                'unitLabel' => "{$this->operatingUnit->name} ({$this->operatingUnit->code})",
                'year' => $this->year,
                'submittedByName' => $this->submittedBy->name,
                'submittedByEmail' => $this->submittedBy->email,
                'planCount' => $this->planCount,
                'totalAnnualTarget' => number_format($this->totalAnnualTarget, 2),
                'papLabel' => $papLabel,
                'indicatorCode' => $indicator?->code,
                'indicatorName' => $indicator?->name,
                'isSinglePlan' => $this->bed2Plan !== null,
                'reviewUrl' => $this->bed2Plan
                    ? route('bed2-plans.show', $this->bed2Plan)
                    : route('head.reviews.index', ['year' => $this->year]),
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
