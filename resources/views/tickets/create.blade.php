@extends('layouts.app')

@section('title', __('tickets.create'))

@section('content')
    <h1>{{ __('tickets.create') }}</h1>

    @if ($errors->any())
        <ul class="errors">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <form method="POST" action="{{ route('tickets.store') }}">
        @csrf

        <label for="title">{{ __('tickets.fields.title') }}</label>
        <input id="title" name="title" value="{{ old('title') }}" maxlength="255" required>

        <label for="description">{{ __('tickets.fields.description') }}</label>
        <textarea id="description" name="description" rows="5">{{ old('description') }}</textarea>

        <label for="priority">{{ __('tickets.fields.priority') }}</label>
        <select id="priority" name="priority" required>
            @foreach ($priorities as $priority)
                <option value="{{ $priority->value }}" @selected(old('priority') === $priority->value)>
                    {{ $priority->label() }}
                </option>
            @endforeach
        </select>

        <label for="category_id">{{ __('tickets.fields.category') }}</label>
        <select id="category_id" name="category_id">
            <option value="">{{ __('tickets.none') }}</option>
            @foreach ($categories as $category)
                <option value="{{ $category->id }}" @selected(old('category_id') == $category->id)>
                    {{ $category->name }}
                </option>
            @endforeach
        </select>

        <label for="assignee_id">{{ __('tickets.fields.assignee') }}</label>
        <select id="assignee_id" name="assignee_id">
            <option value="">{{ __('tickets.none') }}</option>
            @foreach ($users as $user)
                <option value="{{ $user->id }}" @selected(old('assignee_id') == $user->id)>
                    {{ $user->name }}
                </option>
            @endforeach
        </select>

        <label for="due_date">{{ __('tickets.fields.due_date') }}</label>
        <input id="due_date" type="date" name="due_date" value="{{ old('due_date') }}">

        <button type="submit">{{ __('tickets.save') }}</button>
    </form>
@endsection
