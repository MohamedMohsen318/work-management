<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tech\Tickets;

use App\Http\Controllers\Controller;
use App\Services\Tech\Tickets\TicketShareService;
use Carbon\Carbon;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\App;

/** The page a client opens from a shared link. No login: the token is the key. */
class PublicTicketController extends Controller
{
    public function __invoke(string $token, TicketShareService $shares): Response
    {
        $ticket = $shares->findActive($token);

        // Unknown, malformed, revoked, expired and deleted all look the same on purpose.
        abort_if($ticket === null, 404);

        $locale = $shares->localeFor($ticket);
        App::setLocale($locale);
        Carbon::setLocale($locale);

        return response()
            ->view('public.ticket', ['ticket' => $shares->publicView($ticket)])
            ->withHeaders([
                'X-Robots-Tag' => 'noindex, nofollow, noarchive',
                'Cache-Control' => 'no-store, private',
                'Referrer-Policy' => 'no-referrer',
            ]);
    }
}
