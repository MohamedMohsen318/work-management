@props(['value', 'icon' => false])
@php
    $key = $value instanceof BackedEnum ? $value->value : (string) $value;
    $label = $value instanceof BackedEnum && method_exists($value, 'label') ? $value->label() : $key;
    $map = [
        'in_progress' => 'bg-blue-100 text-blue-700', 'reopened' => 'bg-blue-100 text-blue-700',
        'open' => 'bg-gray-100 text-gray-700', 'to_do' => 'bg-gray-100 text-gray-700', 'cancelled' => 'bg-gray-200 text-gray-600',
        'resolved' => 'bg-green-100 text-green-700', 'completed' => 'bg-green-100 text-green-700', 'low' => 'bg-green-100 text-green-700', 'fixed' => 'bg-lime-soft text-brand-900',
        'blocked' => 'bg-red-100 text-red-700', 'high' => 'bg-red-100 text-red-600', 'critical' => 'bg-red-200 text-red-800',
        'on_hold' => 'bg-amber-100 text-amber-700', 'medium' => 'bg-amber-100 text-amber-700', 'waiting_for_operations' => 'bg-amber-100 text-amber-700',
        'waiting_for_customer_response' => 'bg-purple-100 text-purple-700', 'active' => 'bg-lime-soft text-brand-900', 'planned' => 'bg-sky-100 text-sky-700',
        'ready_for_review' => 'bg-lime-soft text-brand-900',
        'admin' => 'bg-purple-100 text-purple-700', 'project_manager' => 'bg-blue-100 text-blue-700', 'team_member' => 'bg-gray-100 text-gray-700', 'stakeholder' => 'bg-amber-100 text-amber-700',
    ];
    $glyph = ['critical' => '⇈', 'high' => '⇈', 'medium' => '=', 'low' => '↓'];
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap '.($map[$key] ?? 'bg-gray-100 text-gray-700')]) }}>@if ($icon && isset($glyph[$key]))<b>{{ $glyph[$key] }}</b>@endif{{ $label }}</span>
