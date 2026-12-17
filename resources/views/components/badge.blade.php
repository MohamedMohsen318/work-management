@props(['value', 'icon' => false, 'tone' => null, 'label' => null])
@php
    $key = $value instanceof BackedEnum ? $value->value : (string) $value;
    $text = $label ?? ($value instanceof BackedEnum && method_exists($value, 'label') ? $value->label() : \Illuminate\Support\Str::headline($key));
    $map = [
        'in_progress' => 'bg-blue-100 text-blue-700', 'reopened' => 'bg-blue-100 text-blue-700',
        'open' => 'bg-gray-100 text-gray-700', 'to_do' => 'bg-gray-100 text-gray-700', 'cancelled' => 'bg-gray-200 text-gray-600',
        'resolved' => 'bg-green-100 text-green-700', 'completed' => 'bg-green-100 text-green-700', 'low' => 'bg-green-100 text-green-700', 'fixed' => 'bg-lime-soft text-brand-900',
        'blocked' => 'bg-red-100 text-red-700', 'high' => 'bg-red-100 text-red-600', 'critical' => 'bg-red-200 text-red-800',
        'on_hold' => 'bg-amber-100 text-amber-700', 'medium' => 'bg-amber-100 text-amber-700', 'waiting_for_operations' => 'bg-amber-100 text-amber-700',
        'waiting_for_customer_response' => 'bg-purple-100 text-purple-700', 'active' => 'bg-lime-soft text-brand-900', 'planned' => 'bg-sky-100 text-sky-700',
        'ready_for_review' => 'bg-lime-soft text-brand-900',
        'owner' => 'bg-purple-100 text-purple-700', 'technical_team_manager' => 'bg-blue-100 text-blue-700',
        'operations_team_manager' => 'bg-sky-100 text-sky-700', 'technical_team_member' => 'bg-gray-100 text-gray-700',
        'operations_team_member' => 'bg-gray-100 text-gray-700', 'waiting_for_technical' => 'bg-indigo-100 text-indigo-700',
    ];
    $tones = [
        'danger' => ['blocked', 'high', 'critical'],
        'warn' => ['on_hold', 'medium', 'waiting_for_operations'],
        'success' => ['resolved', 'completed', 'low', 'fixed', 'active', 'ready_for_review'],
        'info' => ['in_progress', 'reopened', 'planned', 'waiting_for_customer_response', 'waiting_for_technical', 'owner', 'technical_team_manager', 'operations_team_manager'],
    ];
    $forced = ['neutral' => 'bg-gray-100 text-gray-700', 'danger' => 'bg-red-100 text-red-700', 'warn' => 'bg-amber-100 text-amber-700', 'success' => 'bg-green-100 text-green-700', 'info' => 'bg-blue-100 text-blue-700'];
    if ($tone === null) {
        $colours = $map[$key] ?? $forced['neutral'];
        $shade = 'neutral';
        foreach ($tones as $name => $values) {
            if (in_array($key, $values, true)) {
                $shade = $name;
            }
        }
    } else {
        $shade = isset($forced[$tone]) ? $tone : 'neutral';
        $colours = $forced[$shade];
    }
    $glyph = ['critical' => '⇈', 'high' => '⇈', 'medium' => '=', 'low' => '↓'];
@endphp
<span data-tone="{{ $shade }}" {{ $attributes->merge(['class' => 'inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap '.$colours]) }}>@if ($icon && isset($glyph[$key]))<b>{{ $glyph[$key] }}</b>@endif{{ $text }}</span>
