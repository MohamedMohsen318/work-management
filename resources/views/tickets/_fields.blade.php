<label for="title">{{ __('tickets.fields.title') }}</label>
<input id="title" name="title" value="{{ old('title', $ticket?->title) }}" maxlength="255" required>

<label for="description">{{ __('tickets.fields.description') }}</label>
<textarea id="description" name="description" rows="5">{{ old('description', $ticket?->description) }}</textarea>

<label for="priority">{{ __('tickets.fields.priority') }}</label>
<select id="priority" name="priority" required>
    @foreach ($priorities as $priority)
        <option value="{{ $priority->value }}" @selected(old('priority', $ticket?->priority->value) === $priority->value)>{{ $priority->label() }}</option>
    @endforeach
</select>

<label for="category_id">{{ __('tickets.fields.category') }}</label>
<select id="category_id" name="category_id">
    <option value="">{{ __('tickets.none') }}</option>
    @foreach ($categories as $category)
        <option value="{{ $category->id }}" @selected(old('category_id', $ticket?->category_id) == $category->id)>{{ $category->name }}</option>
    @endforeach
</select>

<label for="assignee_id">{{ __('tickets.fields.assignee') }}</label>
<select id="assignee_id" name="assignee_id">
    <option value="">{{ __('tickets.none') }}</option>
    @foreach ($users as $user)
        <option value="{{ $user->id }}" @selected(old('assignee_id', $ticket?->assignee_id) == $user->id)>{{ $user->name }}</option>
    @endforeach
</select>

<label for="due_date">{{ __('tickets.fields.due_date') }}</label>
<input id="due_date" type="date" name="due_date" value="{{ old('due_date', $ticket?->due_date?->format('Y-m-d')) }}">
