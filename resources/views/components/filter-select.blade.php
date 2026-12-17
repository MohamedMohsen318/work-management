@props(['name', 'label', 'options', 'value' => null, 'placeholder' => null, 'width' => 'w-auto', 'id' => null])
<select name="{{ $name }}"@if ($id) id="{{ $id }}"@endif onchange="this.form.submit()" class="input {{ $width }}" aria-label="{{ $label }}">
    <option value="">{{ $placeholder ?? $label.': '.__('ui.common.all') }}</option>
    @foreach ($options as $k => $text)<option value="{{ $k }}" @selected((string) $value === (string) $k)>{{ $text }}</option>@endforeach
</select>
