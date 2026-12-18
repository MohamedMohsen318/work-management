<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Mail\TicketResolvedMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendTicketResolvedMail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(
        public readonly string $to,
        public readonly string $companyName,
        public readonly string $reference,
        public readonly string $result,
        public readonly string $summary,
        public readonly string $locale,
    ) {}

    public function handle(): void
    {
        Mail::to($this->to)->locale($this->locale)->send(new TicketResolvedMail(
            companyName: $this->companyName,
            reference: $this->reference,
            result: $this->result,
            summary: $this->summary,
            language: $this->locale,
        ));

        Log::channel('domain')->info('Ticket resolution mail sent', [
            'ticket' => $this->reference,
            'locale' => $this->locale,
        ]);
    }
}
