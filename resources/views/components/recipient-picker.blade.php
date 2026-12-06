{{--
    Recipient picker (Alpine state entangled with a Livewire array property
    named by $model). Used for To and Cc: $otherModel is the other list, so
    both together stay within the limit. Choices are made from a grouped
    dropdown (Staff, then one group per office) and shown as chips. The
    server still validates and authorizes every recipient.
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
        get total() { return this.selected.length + this.other.length },
        get atLimit() { return this.total >= this.max },
        unavailable(value) { return this.atLimit || this.selected.includes(value) || this.other.includes(value) },
        add(value) { if (value && ! this.unavailable(value)) { this.selected = [...this.selected, value] } },
        remove(value) { this.selected = this.selected.filter((item) => item !== value) },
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

    <flux:select
        x-on:change="add($event.target.value); $event.target.value = ''"
        :placeholder="__('Add a recipient…')"
        :aria-label="__('Add a recipient')"
        data-test="{{ $prefix }}-select"
    >
        @if ($staffTargets->isNotEmpty())
            <flux:select.group :label="__('Staff')" data-test="{{ $prefix }}-staff">
                @foreach ($staffTargets as $target)
                    <flux:select.option :value="$target['value']" x-bind:disabled="unavailable('{{ $target['value'] }}')">{{ $target['label'] }}</flux:select.option>
                @endforeach
            </flux:select.group>
        @endif

        @foreach ($offices->filter(fn ($office) => $office->contacts->isNotEmpty()) as $office)
            <flux:select.group :label="$office->name" data-test="{{ $prefix }}-office">
                @foreach ($office->contacts as $contact)
                    @php
                        $contactLabel = $contact->name.($contact->designation ? ' · '.$contact->designation : '').' ('.$contact->email.')';
                    @endphp
                    <flux:select.option :value="'contact:'.$contact->id" x-bind:disabled="unavailable('contact:{{ $contact->id }}')">{{ $contactLabel }}</flux:select.option>
                @endforeach
            </flux:select.group>
        @endforeach
    </flux:select>

    <p class="m-0 text-[13px] text-muted" x-show="atLimit" x-cloak>{{ __('You have reached the limit of :max recipients.', ['max' => $maxRecipients]) }}</p>

    @foreach ($offices->filter(fn ($office) => $office->contacts->isEmpty()) as $office)
        <div class="flex min-h-11 flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded-lg border border-border-soft bg-[#FAF8F9] px-3 py-2 text-muted" data-test="{{ $prefix }}-office-empty">
            <span class="min-w-0 text-sm font-medium break-words">{{ $office->name }}</span>
            <span class="flex flex-wrap items-center gap-x-3 text-[13px]">
                {{ __('No contact added') }}
                @if ($isAdminOfficer)
                    <a href="{{ route('admin.offices.index') }}" wire:navigate class="font-semibold">{{ __('Manage offices') }}</a>
                @endif
            </span>
        </div>
    @endforeach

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

