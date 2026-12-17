@props(['name', 'label' => null, 'required' => false, 'hint' => null, 'inputId' => null])
@php
    $id = $inputId ?: rtrim((string) preg_replace('/[\[\]]+/', '_', $name), '_');
    $errorKey = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
@endphp
<div {{ $attributes }}>
    @if ($label)<label for="{{ $id }}" class="label">{{ $label }} @if ($required)<span class="text-red-600">*</span>@endif</label>@endif
    {{ $slot }}
    @error($errorKey)<p id="{{ $id }}-error" class="text-xs text-red-600 mt-1">{{ $message }}</p>@elseif ($hint)<p id="{{ $id }}-hint" class="text-xs text-gray-500 mt-1">{{ $hint }}</p>@enderror
</div>
