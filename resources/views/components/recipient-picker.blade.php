{{--
    Recipient picker (Alpine state entangled with a Livewire array property
    named by $model). Used for To and Cc: $otherModel is the other list, so
    both together stay within the limit. The server still validates and
    authorizes every recipient.
--}}
@props([
    'model',
    'otherModel',
    'label',
    'hint',
    'options',
    'offices',
    'prefix' => 'forward',
    'extraLabels' => [],
])

@php
    $maxRecipients = \App\Actions\Forwarding\ForwardApplication::MAX_RECIPIENTS;
    $officeTarget = \App\Enums\ForwardTarget::Office->value;
    $staffTargets = collect($options)
        ->filter(fn ($reason, $value) => $reason === null && $value !== $officeTarget)
        ->keys()
        ->map(fn ($value) => ['value' => $value, 'label' => __(\App\Enums\ForwardTarget::from($value)->label())])
        ->values();
    $isAdminOfficer = auth()->user()->staffRole() === \App\Enums\RoleName::AdminOfficer;
    $labels = $staffTargets
        ->mapWithKeys(fn ($target) => [$target['value'] => ['name' => $target['label'], 'office' => null]])
        ->union($offices->flatMap(fn ($office) => $office->contacts->mapWithKeys(fn ($contact) => ['contact:'.$contact->id => ['name' => $contact->name, 'office' => $office->name]])))
        ->all();
    $labels = [...$extraLabels, ...$labels];
@endphp

<div
    x-data="{
        selected: $wire.$entangle(@js($model)),
        other: $wire.$entangle(@js($otherModel)),
        labels: @js($labels),
        max: {{ $maxRecipients }},
        open: null,
            get total() { return this.selected.length + this.other.length },
        get atLimit() { return this.total >= this.max },
        isLocked(value) { return this.atLimit && ! this.selected.includes(value) },
        remove(value) { this.selected = this.selected.filter((item) => item !== value) },
        selectAll(values) {
            const next = [...this.selected]
            values.forEach((value) => { if (! next.includes(value) && next.length + this.other.length < this.max) { next.push(value) } })
            this.selected = next
        },
        clear(values) { this.selected = this.selected.filter((item) => ! values.includes(item)) },
    }"
    class="flex flex-col gap-4"
    data-test="{{ $prefix }}-recipients"
>
    <div class="flex flex-wrap items-baseline justify-between gap-2">
        <div class="flex flex-col gap-0.5">
            <span class="text-sm font-semibold text-ink">{{ $label }}</span>
            <span class="text-[13px] text-muted">{{ $hint }}</span>
        </div>
        <span class="text-[13px] font-semibold text-ink-soft tabular-nums" data-test="{{ $prefix }}-counter" x-text="`${total} of ${max} selected`">{{ __('0 of :max selected', ['max' => $maxRecipients]) }}</span>
    </div>

    @if ($staffTargets->isNotEmpty())
        <fieldset class="m-0 flex min-w-0 flex-col gap-1 border-0 p-0" data-test="{{ $prefix }}-staff">
            <legend class="mb-1 p-0 text-xs font-semibold tracking-[0.06em] text-subtle uppercase">{{ __('Staff') }}</legend>
            @foreach ($staffTargets as $target)
                <label class="flex min-h-11 cursor-pointer items-center gap-3 rounded-lg px-2 text-sm text-ink-soft hover:bg-[#FAF8F9]" :class="isLocked(@js($target['value'])) && 'cursor-not-allowed opacity-50'">
                    <input type="checkbox" value="{{ $target['value'] }}" x-model="selected" :disabled="isLocked(@js($target['value']))" class="size-5 shrink-0 rounded border-border-input accent-plum" />
                    <span>{{ $target['label'] }}</span>
                </label>
            @endforeach
        </fieldset>
    @endif

    @if ($offices->isNotEmpty())
        <div class="flex min-w-0 flex-col gap-2" data-test="{{ $prefix }}-offices">
            <span class="text-xs font-semibold tracking-[0.06em] text-subtle uppercase">{{ __('Offices') }}</span>

            @foreach ($offices as $office)
                @php
                    $contactValues = $office->contacts->map(fn ($contact) => 'contact:'.$contact->id)->values();
                @endphp

                @if ($office->contacts->isEmpty())
                    <div class="flex min-h-11 flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded-lg border border-border-soft bg-[#FAF8F9] px-3 py-2 text-muted" data-test="{{ $prefix }}-office-empty">
                        <span class="min-w-0 text-sm font-medium break-words">{{ $office->name }}</span>
                        <span class="flex flex-wrap items-center gap-x-3 text-[13px]">
                            {{ __('No contact added') }}
                            @if ($isAdminOfficer)
                                <a href="{{ route('admin.offices.index') }}" wire:navigate class="font-semibold">{{ __('Manage offices') }}</a>
                            @endif
                        </span>
                    </div>
                @else
                    <div class="rounded-lg border border-border-soft" data-test="{{ $prefix }}-office">
                        <button
                            type="button"
                            class="flex min-h-11 w-full items-center justify-between gap-3 px-3 py-2 text-left"
                            x-on:click="open = open === {{ $office->id }} ? null : {{ $office->id }}"
                            x-bind:aria-expanded="open === {{ $office->id }}"
                        >
                            <span class="min-w-0 text-sm font-semibold break-words text-ink">{{ $office->name }}</span>
                            <span class="flex shrink-0 items-center gap-2 text-[13px] text-muted">
                                {{ trans_choice('{1} :count contact|[2,*] :count contacts', $office->contacts->count()) }}
                                <flux:icon icon="chevron-down" variant="micro" class="size-4 transition" x-bind:class="open === {{ $office->id }} && 'rotate-180'" />
                            </span>
                        </button>

                        <div x-show="open === {{ $office->id }}" x-cloak class="flex flex-col gap-1 border-t border-border-soft px-2 py-2">
                            <div class="flex flex-wrap gap-2 px-1 pb-1">
                                <button type="button" class="min-h-11 rounded-lg border border-border-input px-3 text-[13px] font-semibold text-plum-dark" x-on:click="selectAll(@js($contactValues))">{{ __('Select all') }}</button>
                                <button type="button" class="min-h-11 rounded-lg border border-border-input px-3 text-[13px] font-semibold text-plum-dark" x-on:click="clear(@js($contactValues))">{{ __('Clear') }}</button>
                            </div>

                            @foreach ($office->contacts as $contact)
                                <label class="flex min-h-11 cursor-pointer items-start gap-3 rounded-lg px-2 py-2 hover:bg-[#FAF8F9]" :class="isLocked('contact:{{ $contact->id }}') && 'cursor-not-allowed opacity-50'">
                                    <input type="checkbox" value="contact:{{ $contact->id }}" x-model="selected" :disabled="isLocked('contact:{{ $contact->id }}')" class="mt-0.5 size-5 shrink-0 rounded border-border-input accent-plum" />
                                    <span class="flex min-w-0 flex-col text-sm">
                                        <span class="font-semibold text-ink-soft">{{ $contact->name }}@if ($contact->designation) <span class="font-normal text-muted">&middot; {{ $contact->designation }}</span>@endif</span>
                                        <span class="text-[13px] break-all text-muted">{{ $contact->email }}</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endif
            @endforeach
        </div>
    @endif

    <div class="flex flex-col gap-2" data-test="{{ $prefix }}-selected">
        <span class="text-xs font-semibold tracking-[0.06em] text-subtle uppercase">{{ __('Selected') }}</span>
        <p class="m-0 text-[13px] text-muted" x-show="selected.length === 0">{{ __('No one selected yet.') }}</p>
        <ul class="m-0 flex list-none flex-wrap gap-2 p-0">
            <template x-for="value in selected" :key="value">
                <li class="flex max-w-full items-center gap-1 rounded-full bg-[#F3E8FF] py-1 ps-3 pe-1 text-[13px] text-ink-soft" data-test="{{ $prefix }}-chip">
                    <span class="min-w-0 break-words">
                        <span class="font-semibold" x-text="labels[value]?.name ?? value"></span>
                        <span class="text-muted" x-show="labels[value]?.office" x-text="'· ' + (labels[value]?.office ?? '')"></span>
                    </span>
                    <button type="button" class="-my-2.5 -me-1 flex size-11 shrink-0 items-center justify-center rounded-full text-plum-dark hover:bg-white" x-on:click="remove(value)" x-bind:aria-label="@js(__('Remove')) + ' ' + (labels[value]?.name ?? value)">
                        <flux:icon icon="x-mark" variant="micro" class="size-4" />
                    </button>
                </li>
            </template>
        </ul>
    </div>
</div>

