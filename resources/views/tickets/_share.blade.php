@php
    $shares = app(\App\Services\TicketShareService::class);
    $hasLink = $ticket->share_token !== null;
    $active = $hasLink && $shares->isActive($ticket);
    $url = $hasLink ? route('public-ticket', ['token' => $ticket->share_token]) : null;
    $languageName = $hasLink ? (config('app.available_locales')[$ticket->share_locale] ?? $ticket->share_locale) : null;
@endphp
<section class="card text-sm space-y-3" data-share-card>
    <h2 class="card-title">{{ __('share.card.title') }}</h2>
    <p class="text-xs text-gray-500">{{ __('share.card.hint') }}</p>

    @if ($hasLink)
        @unless ($active)
            <p class="text-xs text-red-600" data-share-expired>{{ __('share.card.expired') }}</p>
        @endunless

        <div x-data="{ copied: false }" class="space-y-2">
            <input x-ref="link" readonly value="{{ $url }}" dir="ltr" class="input text-xs" data-share-url @focus="$el.select()">
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" class="btn-outline text-xs py-1"
                        @click="$refs.link.select(); (navigator.clipboard ? navigator.clipboard.writeText($refs.link.value) : Promise.resolve(document.execCommand('copy'))).then(() => { copied = true; setTimeout(() => copied = false, 2000) })">
                    <span x-show="! copied">{{ __('share.card.copy') }}</span>
                    <span x-show="copied" x-cloak>{{ __('share.card.copied') }}</span>
                </button>
                @if ($active)
                    <a href="{{ $url }}" target="_blank" rel="noopener noreferrer" class="btn-outline text-xs py-1">{{ __('share.card.open') }}</a>
                @endif
            </div>
        </div>

        <p class="text-xs text-gray-500">
            {{ $ticket->share_expires_at ? __('share.card.valid_until', ['date' => $ticket->share_expires_at->translatedFormat('M j, Y')]) : __('share.card.no_expiry') }}
            {{ __('share.card.language_note', ['language' => $languageName]) }}
        </p>
    @else
        <p class="text-xs text-gray-500">{{ __('share.card.not_shared') }}</p>
    @endif

    <form method="POST" action="{{ route('tickets.share', $ticket) }}" class="space-y-2" novalidate>
        @csrf
        <x-field name="expires_at" :label="__('share.card.expires_label')">
            <input type="date" id="expires_at" name="expires_at" value="{{ old('expires_at', $ticket->share_expires_at?->format('Y-m-d')) }}" min="{{ now()->toDateString() }}" class="input @error('expires_at') input-error @enderror">
        </x-field>
        <button class="btn-primary text-xs py-1.5">{{ $hasLink ? __('share.card.regenerate') : __('share.card.create') }}</button>
        @if ($hasLink)
            <p class="text-xs text-gray-500">{{ __('share.card.regenerate_hint') }}</p>
        @endif
    </form>

    @if ($hasLink)
        <form method="POST" action="{{ route('tickets.unshare', $ticket) }}" @submit="if (! confirm(@js(__('share.card.revoke_confirm')))) $event.preventDefault()">
            @csrf
            @method('DELETE')
            <button class="btn-outline text-xs py-1.5 text-red-600">{{ __('share.card.revoke') }}</button>
        </form>
    @endif
</section>
