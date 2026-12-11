@props(['name', 'options', 'selected' => [], 'invalid' => false, 'placeholder' => null])
{{-- Chips multi-select. $options: [id => label]. Posts name[] hidden inputs. --}}
<div x-data="{ sel: @js(collect($selected)->map(fn ($v) => (int) $v)->values()), opts: @js($options), open: false,
               label(id) { return this.opts[id] ?? id }, add(id) { if (!this.sel.includes(id)) this.sel.push(id); this.open = false } }" class="relative">
    <div @click="open = !open" class="input flex flex-wrap items-center gap-1.5 min-h-[42px] cursor-pointer pe-9 {{ $invalid ? 'input-error' : '' }}">
        <template x-for="id in sel" :key="id">
            <span class="inline-flex items-center gap-1.5 rounded-full border border-gray-200 bg-white px-2.5 py-1 text-xs">
                <span x-text="label(id)"></span><button type="button" @click.stop="sel = sel.filter(x => x !== id)" aria-label="Remove">✕</button>
                <input type="hidden" name="{{ $name }}[]" :value="id">
            </span>
        </template>
        <span x-show="!sel.length" class="text-gray-400">{{ $placeholder ?? __('ui.common.select') }}</span>
        <span class="absolute end-3 top-2.5 text-gray-500">⌄</span>
    </div>
    <ul x-show="open" x-cloak @click.outside="open = false" class="absolute z-20 mt-1 w-full max-h-48 overflow-auto rounded-xl border bg-white shadow p-1">
        <template x-for="[id, text] in Object.entries(opts).filter(([id]) => !sel.includes(Number(id)))" :key="id">
            <li><button type="button" class="w-full text-start rounded-lg px-3 py-1.5 text-sm hover:bg-gray-100" @click="add(Number(id))" x-text="text"></button></li>
        </template>
    </ul>
</div>
