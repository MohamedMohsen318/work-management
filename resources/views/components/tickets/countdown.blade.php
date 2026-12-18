@props(['ticket'])
@php
    $dueAt = $ticket->due_date;
    $counting = $dueAt !== null && ! $ticket->status->isClosed() && ! $ticket->status->isDraft();
    $dateOnly = $counting && $dueAt->format('H:i:s') === '00:00:00';
    $target = $counting ? ($dateOnly ? $dueAt->copy()->addDay() : $dueAt) : null;
    $state = $counting ? \App\Services\Tech\Tickets\TicketInsightService::classify($dueAt) : null;
    $palette = ['on_time' => 'text-green-700', 'soon' => 'text-amber-600', 'overdue' => 'text-red-600'];
@endphp
@if ($counting)
    <span {{ $attributes->merge(['class' => $palette[$state] ?? '']) }} data-countdown data-due="{{ $target->toIso8601String() }}" data-date-only="{{ $dateOnly ? 1 : 0 }}" data-state="{{ $state }}">{{ $target->diffForHumans() }}</span>
    @once
        @push('scripts')
            <script>
                (function () {
                    var DAY = 86400000;
                    var soonDays = {{ \App\Services\Tech\Tickets\TicketInsightService::SOON_DAYS }};
                    var labels = {{ \Illuminate\Support\Js::from([
                        'left' => __('ticket_countdown.left'),
                        'overdue' => __('ticket_countdown.overdue'),
                        'now' => __('ticket_countdown.now'),
                        'd' => __('ticket_countdown.d'),
                        'h' => __('ticket_countdown.h'),
                        'm' => __('ticket_countdown.m'),
                    ]) }};
                    var skew = {{ now()->getTimestamp() * 1000 }} - Date.now();
                    var dayStart = {{ now()->startOfDay()->getTimestamp() * 1000 }};
                    var colors = { on_time: 'text-green-700', soon: 'text-amber-600', overdue: 'text-red-600' };

                    function span(ms) {
                        var minutes = Math.floor(ms / 60000);
                        if (minutes < 1) { return labels.now; }
                        var days = Math.floor(minutes / 1440);
                        var hours = Math.floor((minutes % 1440) / 60);
                        var mins = minutes % 60;
                        if (days > 0) { return days + labels.d + ' ' + hours + labels.h; }
                        if (hours > 0) { return hours + labels.h + ' ' + mins + labels.m; }
                        return mins + labels.m;
                    }

                    function tick() {
                        var now = Date.now() + skew;
                        while (now >= dayStart + DAY) { dayStart += DAY; }
                        var soonLimit = dayStart + (soonDays + 1) * DAY;

                        document.querySelectorAll('[data-countdown]').forEach(function (el) {
                            var target = Date.parse(el.getAttribute('data-due'));
                            if (isNaN(target)) { return; }
                            var left = target - now;
                            var state = left <= 0 ? 'overdue' : (target <= soonLimit ? 'soon' : 'on_time');
                            el.textContent = (left <= 0 ? labels.overdue : labels.left).replace(':time', span(Math.abs(left)));
                            el.setAttribute('data-state', state);
                            Object.keys(colors).forEach(function (key) { el.classList.remove(colors[key]); });
                            el.classList.add(colors[state]);
                        });
                    }

                    tick();
                    setInterval(tick, 30000);
                })();
            </script>
        @endpush
    @endonce
@endif
