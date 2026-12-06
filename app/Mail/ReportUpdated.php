<?php

namespace App\Mail;

use App\Models\Report;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ReportUpdated extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Report $report,
        public User $recipient,
        public string $summary,
        public bool $isReposter = false
    ) {
    }

    public function envelope(): Envelope
    {
        if ($this->report->status === 'resolved') {
            return new Envelope(
                subject: 'Fixed: road report #'.$this->report->id.' has been resolved',
            );
        }

        return new Envelope(
            subject: 'Update on your road report #'.$this->report->id,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.report-updated',
        );
    }
}
