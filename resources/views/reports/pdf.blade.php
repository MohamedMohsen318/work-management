<style>
    body { font-family: 'xbriyaz'; font-size: 11pt; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
    th, td { border: 1px solid #444; padding: 5px; font-size: 10pt; text-align: {{ $rtl ? 'right' : 'left' }}; }
</style>

<h2>{{ __('reports.title') }}</h2>
<p>
    {{ __('reports.employee') }}: {{ $report->scope->employeeName }}<br>
    {{ __('reports.from') }}: {{ $report->local($report->period->from) }}<br>
    {{ __('reports.generated_at') }}: {{ $report->local($report->period->to) }}
</p>

<table>
    @foreach ($presenter->summary($report) as $line)
        <tr><th>{{ $line['label'] }}</th><td>{{ $line['value'] }}</td></tr>
    @endforeach
</table>

@if ($report->items === [])
    <p>{{ __('reports.empty') }}</p>
@else
    <table>
        <thead>
            <tr>
                @foreach ($presenter->itemHeaders() as $header)
                    <th>{{ $header }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($report->items as $item)
                <tr>
                    @foreach ($presenter->itemCells($report, $item) as $cell)
                        <td>{{ $cell }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
