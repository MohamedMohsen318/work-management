{{-- Shared fields of the create / edit sprint forms. Expects $sprint (nullable) and $teams (create only). --}}
<div class="lg:col-span-3 space-y-4">
    <x-field name="name" :label="__('ui.sprints.name')" required :hint="__('ui.sprints.name_hint')"><input id="name" name="name" value="{{ old('name', $sprint?->name) }}" class="input @error('name') input-error @enderror"></x-field>
    @unless ($sprint)
        <x-field name="team_id" :label="__('ui.common.team')" required><select id="team_id" name="team_id" class="input @error('team_id') input-error @enderror">@foreach ($teams as $team)<option value="{{ $team->id }}" @selected(old('team_id', auth()->user()->team_id) == $team->id)>{{ $team->name }}</option>@endforeach</select></x-field>
    @endunless
    <x-field name="goal" :label="__('ui.sprints.goal')" required :hint="__('ui.sprints.goal_hint')"><textarea id="goal" name="goal" rows="3" class="input @error('goal') input-error @enderror">{{ old('goal', $sprint?->goal) }}</textarea></x-field>
    <div class="grid sm:grid-cols-3 gap-3">
        @unless ($sprint)
            <x-field name="status" :label="__('ui.common.status')" required><select id="status" name="status" class="input @error('status') input-error @enderror"><option value="planned" @selected(old('status', 'planned') === 'planned')>{{ __('enums.sprint_status.planned') }}</option><option value="active" @selected(old('status') === 'active')>{{ __('enums.sprint_status.active') }}</option></select></x-field>
        @endunless
        <x-field name="start_date" :label="__('ui.sprints.start_date')" required><input id="start_date" type="date" name="start_date" value="{{ old('start_date', $sprint?->start_date->toDateString() ?? now()->startOfWeek()->toDateString()) }}" class="input @error('start_date') input-error @enderror"></x-field>
        <x-field name="end_date" :label="__('ui.sprints.end_date')" required><input id="end_date" type="date" name="end_date" value="{{ old('end_date', $sprint?->end_date->toDateString() ?? now()->startOfWeek()->addDays(13)->toDateString()) }}" class="input @error('end_date') input-error @enderror"></x-field>
    </div>
</div>
<aside class="lg:col-span-2 space-y-4 text-sm">
    <div class="card"><h3 class="card-title flex items-center gap-2"><i data-lucide="circle-check" class="w-5 h-5"></i>{{ __('ui.sprints.rules_title') }}</h3>
        <ul class="list-disc ps-5 space-y-1 text-gray-700"><li>{{ __('ui.sprints.rule_one_active') }}</li><li>{{ __('ui.sprints.rule_dates') }}</li><li>{{ __('ui.sprints.rule_overlap') }}</li></ul></div>
    @unless ($sprint)@include('sprints._examples')@endunless
    <div class="card"><h3 class="card-title flex items-center gap-2"><i data-lucide="layers" class="w-5 h-5"></i>{{ __('ui.sprints.after_title') }}</h3><p class="mb-2">{{ __('ui.sprints.after_text') }}</p>
        <ol class="space-y-2">@foreach ([__('ui.sprints.step1'), __('ui.sprints.step2'), __('ui.sprints.step3')] as $i => $step)<li class="flex items-center gap-3"><span class="w-7 h-7 rounded-full bg-lime grid place-items-center font-bold text-xs">{{ $i + 1 }}</span>{{ $step }}</li>@endforeach</ol></div>
</aside>
