@if (config('demo.enabled'))
    <aside class="mt-4 rounded border border-amber-300 bg-amber-50 p-3 text-xs" aria-label="{{ __('demo.title') }}">
        <p class="font-semibold text-amber-900">{{ __('demo.title') }}</p>
        <p class="text-amber-800">{{ __('demo.note') }}</p>
        <table class="mt-2 w-full">
            <thead><tr class="text-start text-amber-900"><th class="text-start">{{ __('demo.role') }}</th><th class="text-start">{{ __('demo.email') }}</th><th class="text-start">{{ __('demo.password') }}</th></tr></thead>
            <tbody>
            @foreach (config('demo.accounts') as $account)
                <tr><td>{{ __('demo.roles.'.$account['role']) }}</td><td><code>{{ $account['email'] }}</code></td><td><code>{{ config('demo.password') }}</code></td></tr>
            @endforeach
            </tbody>
        </table>
    </aside>
@endif
