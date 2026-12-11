<style>
    body { font-family: 'xbriyaz'; font-size: 11pt; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
    th, td { border: 1px solid #444; padding: 5px; font-size: 10pt; text-align: {{ $rtl ? 'right' : 'left' }}; }
</style>

<h2>{{ __('reports.title') }}</h2>
<p>
    {{ __('reports.employee') }}: {{ $report->employeeName }}<br>
    {{ __('reports.from') }}: {{ $report->local($report->from) }}<br>
    {{ __('reports.generated_at') }}: {{ $report->local($report->generatedAt) }}
</p>

<table>
    @foreach ($report->summary() as $label => $value)
        <tr><th>{{ $label }}</th><td>{{ $value }}</td></tr>
    @endforeach
</table>

@if ($report->items === [])
    <p>{{ __('reports.empty') }}</p>
@else
    <table>
        <thead>
            <tr>
                <th>{{ __('reports.number') }}</th>
                <th>{{ __('reports.type') }}</th>
                <th>{{ __('reports.item_title') }}</th>
                <th>{{ __('reports.priority') }}</th>
                <th>{{ __('reports.completed_at') }}</th>
                <th>{{ __('reports.timing') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($report->items as $item)
                <tr>
                    <td>{{ $item->number }}</td>
                    <td>{{ $item->typeLabel() }}</td>
                    <td>{{ $item->title }}</td>
                    <td>{{ $item->priority }}</td>
                    <td>{{ $report->local($item->completedAt) }}</td>
                    <td>{{ $item->timingLabel() }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
