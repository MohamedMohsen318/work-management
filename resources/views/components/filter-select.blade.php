@props(['name', 'label', 'options', 'value' => null])
{{-- Auto-submitting filter <select>. $options: [value => label] --}}
<select name="{{ $name }}" onchange="this.form.submit()" class="input w-auto" aria-label="{{ $label }}">
    <option value="">{{ $label }}: {{ __('ui.common.all') }}</option>
    @foreach ($options as $k => $text)<option value="{{ $k }}" @selected((string) $value === (string) $k)>{{ $text }}</option>@endforeach
</select>
