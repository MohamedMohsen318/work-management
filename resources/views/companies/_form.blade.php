{{-- The fields shared by the create and edit company forms. Expects $company (nullable) and $statuses. --}}
<div class="grid sm:grid-cols-2 gap-4">
    <x-field name="name" :label="__('company.fields.name')" required :hint="__('company.fields.name_hint')">
        <input id="name" name="name" maxlength="150" value="{{ old('name', $company?->name) }}" class="input @error('name') input-error @enderror">
    </x-field>
    <x-field name="slug" :label="__('company.fields.slug')" :hint="__('company.fields.slug_hint')">
        <input id="slug" name="slug" maxlength="160" value="{{ old('slug', $company?->slug) }}" class="input @error('slug') input-error @enderror">
    </x-field>
    <x-field name="contact_name" :label="__('company.fields.contact_name')">
        <input id="contact_name" name="contact_name" maxlength="120" value="{{ old('contact_name', $company?->contact_name) }}" class="input @error('contact_name') input-error @enderror">
    </x-field>
    <x-field name="contact_email" :label="__('company.fields.contact_email')">
        <input id="contact_email" type="email" name="contact_email" maxlength="190" value="{{ old('contact_email', $company?->contact_email) }}" class="input @error('contact_email') input-error @enderror">
    </x-field>
    <x-field name="contact_phone" :label="__('company.fields.contact_phone')">
        <input id="contact_phone" name="contact_phone" maxlength="40" value="{{ old('contact_phone', $company?->contact_phone) }}" class="input @error('contact_phone') input-error @enderror">
    </x-field>
    <x-field name="status" :label="__('company.fields.status')">
        <select id="status" name="status" class="input @error('status') input-error @enderror">
            @foreach ($statuses as $status)
                <option value="{{ $status->value }}" @selected(old('status', $company?->status?->value ?? 'active') === $status->value)>{{ $status->label() }}</option>
            @endforeach
        </select>
    </x-field>
</div>
<x-field name="notes" :label="__('company.fields.notes')">
    <textarea id="notes" name="notes" rows="3" class="input @error('notes') input-error @enderror">{{ old('notes', $company?->notes) }}</textarea>
</x-field>
