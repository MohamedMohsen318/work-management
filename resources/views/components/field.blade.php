@props(['name', 'label' => null, 'required' => false, 'hint' => null])
<div {{ $attributes }}>
    @if ($label)<label for="{{ $name }}" class="label">{{ $label }} @if ($required)<span class="text-red-600">*</span>@endif</label>@endif
    {{ $slot }}
    @error($name)<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@elseif ($hint)<p class="text-xs text-gray-500 mt-1">{{ $hint }}</p>@enderror
</div>
