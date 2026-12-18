@php
    $shares = app(\App\Services\Tech\Tickets\TicketShareService::class);
    $hasLink = $ticket->share_token_hash !== null;
    $active = $hasLink && $shares->isActive($ticket);
    $shown = session('share_link');
    $needsReissue = ! $hasLink && $shares->needsReissue($ticket);
    $languageName = $hasLink ? (config('app.available_locales')[$ticket->share_locale] ?? $ticket->share_locale) : null;
    $canChooseNoExpiry = (bool) auth()->user()?->can('shareWithoutExpiry', $ticket);
@endphp
<section class="card text-sm space-y-3" data-share-card>
    <h2 class="card-title">{{ __('share.card.title') }}</h2>
    <p class="text-xs text-gray-500">{{ __('share.card.hint') }}</p>

    @if ($shown)
        <div class="space-y-2 rounded-lg border border-lime bg-lime-soft/40 p-3" data-share-once x-data="{ copied: false }">
            <p class="text-xs font-semibold text-brand-900">{{ __('share.card.show_once_title') }}</p>
            <input x-ref="once" readonly value="{{ $shown['url'] }}" dir="ltr" class="input text-xs" data-share-url @focus="$el.select()">
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" class="btn-outline text-xs py-1"
                        @click="$refs.once.select(); (navigator.clipboard ? navigator.clipboard.writeText($refs.once.value) : Promise.resolve(document.execCommand('copy'))).then(() => { copied = true; setTimeout(() => copied = false, 2000) })">
                    <span x-show="! copied">{{ __('share.card.copy') }}</span>
                    <span x-show="copied" x-cloak>{{ __('share.card.copied') }}</span>
                </button>
                <a href="{{ $shown['url'] }}" target="_blank" rel="noopener noreferrer" class="btn-outline text-xs py-1">{{ __('share.card.open') }}</a>
            </div>
            <p class="text-xs text-gray-700">
                {{ $shown['expires_at'] ? __('share.card.show_once_expires', ['date' => \Illuminate\Support\Carbon::parse($shown['expires_at'])->translatedFormat('M j, Y')]) : __('share.card.show_once_never_expires') }}
            </p>
            <p class="text-xs text-gray-600">{{ __('share.card.show_once_hint') }}</p>
        </div>
    @endif

    @if ($active)
        <p class="text-xs text-gray-700" data-share-hint>{{ __('share.card.ends_with', ['hint' => $ticket->share_token_hint]) }}</p>
        <p class="text-xs text-gray-500">
            {{ $ticket->share_expires_at ? __('share.card.valid_until', ['date' => $ticket->share_expires_at->translatedFormat('M j, Y')]) : __('share.card.no_expiry') }}
            {{ __('share.card.language_note', ['language' => $languageName]) }}
        </p>
    @elseif ($hasLink)
        <p class="text-xs text-red-600" data-share-expired>{{ __('share.card.expired') }}</p>
    @elseif ($needsReissue)
        <p class="text-xs text-amber-700" data-share-reissue>{{ __('share.card.needs_reissue') }}</p>
    @else
        <p class="text-xs text-gray-500">{{ __('share.card.not_shared') }}</p>
    @endif

    <form method="POST" action="{{ route('tickets.share', $ticket) }}" class="space-y-2" novalidate>
        @csrf
        <x-field name="expires_at" :label="__('share.card.expires_label')">
            <input type="date" id="expires_at" name="expires_at" value="{{ old('expires_at', $ticket->share_expires_at?->format('Y-m-d')) }}" min="{{ now()->toDateString() }}" class="input @error('expires_at') input-error @enderror">
        </x-field>
        <p class="text-xs text-gray-500">{{ __('share.card.default_expiry', ['days' => config('security.share.default_expiry_days')]) }}</p>
        @if ($canChooseNoExpiry)
            <label class="flex items-center gap-2 text-xs text-gray-700">
                <input type="checkbox" name="never_expires" value="1" @checked(old('never_expires'))>
                {{ __('share.card.never_expires_label') }}
            </label>
        @endif
        @error('never_expires')
            <p class="text-xs text-red-600">{{ $message }}</p>
        @enderror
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
