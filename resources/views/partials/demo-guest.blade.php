@if (config('demo.guest_enabled') && filled(config('demo_guest.password')))
    <aside class="mt-4 rounded border border-amber-300 bg-amber-50 p-3 text-xs" aria-label="{{ __('demo_guest.title') }}">
        <p class="font-semibold text-amber-900">{{ __('demo_guest.title') }}</p>
        <p class="text-amber-800">{{ __('demo_guest.note') }}</p>
        <dl class="mt-2 grid grid-cols-[auto,1fr] gap-x-3 gap-y-1">
            <dt class="text-amber-900">{{ __('demo_guest.email') }}</dt>
            <dd><code>{{ config('demo_guest.email') }}</code></dd>
            <dt class="text-amber-900">{{ __('demo_guest.password') }}</dt>
            <dd><code>{{ config('demo_guest.password') }}</code></dd>
        </dl>
    </aside>
@endif
