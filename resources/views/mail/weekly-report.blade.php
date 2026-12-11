<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="font-family: Tahoma, Arial, sans-serif; color: #1f2937; font-size: 14px;">
    <p>{{ __('weekly_report.greeting', ['name' => $recipientName]) }}</p>
    <p>{{ __('weekly_report.period', ['from' => $summary['from'], 'to' => $summary['to']]) }}</p>

    <table cellpadding="6" style="border-collapse: collapse;" border="1">
        @foreach (['created', 'resolved', 'completed', 'overdue_tickets', 'overdue_tasks'] as $key)
            <tr><td>{{ __('weekly_report.'.$key) }}</td><td><b>{{ $summary[$key] }}</b></td></tr>
        @endforeach
    </table>

    <h3>{{ __('weekly_report.employees') }}</h3>
    @if ($summary['employees'] === [])
        <p>{{ __('weekly_report.none') }}</p>
    @else
        <table cellpadding="6" style="border-collapse: collapse;" border="1">
            <tr><th>{{ __('weekly_report.name') }}</th><th>{{ __('weekly_report.tickets') }}</th><th>{{ __('weekly_report.tasks') }}</th><th>{{ __('weekly_report.total') }}</th></tr>
            @foreach ($summary['employees'] as $row)
                <tr><td>{{ $row['name'] }}</td><td>{{ $row['tickets'] }}</td><td>{{ $row['tasks'] }}</td><td><b>{{ $row['total'] }}</b></td></tr>
            @endforeach
        </table>
        <p style="color: #6b7280;">{{ __('weekly_report.shared_note') }}</p>
    @endif

    <p><a href="{{ route('users.index') }}">{{ __('weekly_report.open') }}</a></p>
</body>
</html>
