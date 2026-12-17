<!doctype html>
<html lang="ar" dir="rtl">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="font-family: Tahoma, Arial, sans-serif; color: #1f2937; font-size: 14px;">
    <p>{{ __('mail.ticket_resolved.greeting', ['company' => $companyName]) }}</p>
    <p>{{ __('mail.ticket_resolved.line', ['reference' => $reference, 'app' => config('app.name')]) }}</p>

    <table cellpadding="6" style="border-collapse: collapse;" border="1">
        <tr>
            <td>{{ __('mail.ticket_resolved.reference') }}</td>
            <td><b>{{ $reference }}</b></td>
        </tr>
        <tr>
            <td>{{ __('mail.ticket_resolved.result') }}</td>
            <td><b>{{ $result }}</b></td>
        </tr>
        <tr>
            <td>{{ __('mail.ticket_resolved.summary') }}</td>
            <td>{{ $summary }}</td>
        </tr>
    </table>

    <p style="color: #6b7280;">{{ __('mail.ticket_resolved.footer') }}</p>
</body>
</html>
