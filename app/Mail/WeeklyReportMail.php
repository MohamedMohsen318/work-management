<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** A plain HTML view, not markdown: employee names are user input and must never turn into links. */
class WeeklyReportMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** @param array<string, mixed> $summary see WeeklySummary::build() */
    public function __construct(public readonly string $recipientName, public readonly array $summary) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('weekly_report.subject', ['app' => config('app.name'), 'from' => $this->summary['from'], 'to' => $this->summary['to']]));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.weekly-report');
    }
}
