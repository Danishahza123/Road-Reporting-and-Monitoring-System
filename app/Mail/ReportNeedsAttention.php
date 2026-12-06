<?php

namespace App\Mail;

use App\Models\Report;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ReportNeedsAttention extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Report $report,
        public User $recipient,
        public int $repostsCount
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Report #{$this->report->id} has {$this->repostsCount} confirmations - action needed",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.report-needs-attention',
        );
    }
}
