@php($customers = app(\App\Services\TicketListService::class)->customers())
<x-field name="customer" :label="__('ticket_list.customer')">
    <input id="customer" name="customer" value="{{ $value ?? '' }}" maxlength="150" list="customer-options" autocomplete="off" class="input @error('customer') input-error @enderror" placeholder="{{ __('ticket_list.customer_hint') }}">
    <datalist id="customer-options">@foreach ($customers as $name)<option value="{{ $name }}">@endforeach</datalist>
</x-field>
