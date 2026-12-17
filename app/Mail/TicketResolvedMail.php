<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * The one mail a customer gets when their ticket is resolved (phase 7, paper 4.4.3): the company name, the ticket
 * reference, the result in one line and the customer-visible summary, and nothing else.
 *
 * It is a plain HTML view and not a markdown one on purpose, the same choice WeeklyReportMail made: the summary and
 * the company name are text somebody typed, and markdown would turn a name into a link. There is no staff name, no
 * internal comment, no workflow owner, no team and no internal link in it, because the view only receives the four
 * facts the constructor names.
 *
 * The language is the locale the job sets on the mail (the application's locale at the moment of the resolution), and
 * both templates exist: ticket-resolved-ar and ticket-resolved-en.
 */
class TicketResolvedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $companyName,
        public readonly string $reference,
        public readonly string $result,
        public readonly string $summary,
        public readonly string $language,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.ticket_resolved.subject', [
            'reference' => $this->reference,
            'app' => config('app.name'),
        ]));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.ticket-resolved-'.$this->templateLocale());
    }

    /** Only the two templates that exist; anything that is not Arabic gets English. */
    private function templateLocale(): string
    {
        return $this->language === 'ar' ? 'ar' : 'en';
    }
}
