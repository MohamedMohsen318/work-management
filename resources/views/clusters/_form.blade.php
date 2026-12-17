@php($editing = $cluster->exists)

@if ($editing)
    <x-field name="title" :label="__('clusters.fields.title')" required>
        <input name="title" id="title" value="{{ old('title', $cluster->title) }}" class="input @error('title') input-error @enderror" maxlength="180">
    </x-field>
@else
    <x-field name="title" :label="__('clusters.fields.title')" required>
        <input name="title" id="title" value="{{ old('title', $cluster->title) }}" class="input @error('title') input-error @enderror" maxlength="180">
    </x-field>

    <x-field name="scope" :label="__('clusters.fields.scope')" required>
        <select name="scope" id="scope" class="input">
            @foreach ($scopes as $scope)
                <option value="{{ $scope->value }}" @selected(old('scope', $cluster->scope?->value) === $scope->value)>{{ $scope->label() }}</option>
            @endforeach
        </select>
        <p class="text-xs text-gray-500 mt-1">
            {{ __('clusters.scope_hint.company') }} · {{ __('clusters.scope_hint.system') }}
        </p>
    </x-field>

    <x-field name="company_id" :label="__('clusters.fields.company')">
        <select name="company_id" id="company_id" class="input @error('company_id') input-error @enderror">
            <option value="">{{ __('ui.common.select') }}</option>
            @foreach ($companies as $company)
                <option value="{{ $company->id }}" @selected((int) old('company_id') === $company->id)>{{ $company->name }}</option>
            @endforeach
        </select>
    </x-field>
@endif

<x-field name="root_cause" :label="__('clusters.fields.root_cause')">
    <textarea name="root_cause" id="root_cause" rows="4" class="input @error('root_cause') input-error @enderror">{{ old('root_cause', $cluster->root_cause) }}</textarea>
</x-field>
