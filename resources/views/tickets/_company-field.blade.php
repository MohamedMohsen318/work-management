{{-- The company a ticket belongs to, or the general ticket as a real choice. Expects $value (company id) and $reporter. --}}
@php($companies = $companies ?? collect())
<x-field name="company_id" :label="__('company.field_label')" :hint="__('company.field_hint')">
    <select id="company_id" name="company_id" class="input @error('company_id') input-error @enderror">
        <option value="">{{ __('company.general') }}</option>
        @foreach ($companies as $company)
            <option value="{{ $company->id }}" @selected((string) old('company_id', $value) === (string) $company->id)>{{ $company->name }}@if ($company->status->value !== 'active') — {{ $company->status->label() }}@endif</option>
        @endforeach
    </select>
</x-field>
<x-field name="reporter_name" :label="__('company.reporter')" :hint="__('company.reporter_hint')">
    <input id="reporter_name" name="reporter_name" maxlength="150" value="{{ old('reporter_name', $reporter ?? '') }}" class="input @error('reporter_name') input-error @enderror">
</x-field>
