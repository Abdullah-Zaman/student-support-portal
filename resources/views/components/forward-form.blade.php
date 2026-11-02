{{--
    Forward an application. The Livewire component provides forward_recipients,
    forward_note and a forward() action. $options maps each target this user
    may forward to onto the reason it is unavailable right now (or null).
    The picker below is Alpine state entangled with forward_recipients; the
    server still validates and authorizes every recipient.
--}}
@props([
    'options',
])

@php
    $officeTarget = \App\Enums\ForwardTarget::Office->value;
    $maxRecipients = \App\Actions\Forwarding\ForwardApplication::MAX_RECIPIENTS;
    $offices = $this->forwardOffices;
    $staffTargets = collect($options)
        ->filter(fn ($reason, $value) => $reason === null && $value !== $officeTarget)
        ->keys()
        ->map(fn ($value) => ['value' => $value, 'label' => __(\App\Enums\ForwardTarget::from($value)->label())])
        ->values();
    $isAdminOfficer = auth()->user()->staffRole() === \App\Enums\RoleName::AdminOfficer;
    $recipientLabels = $staffTargets
        ->mapWithKeys(fn ($target) => [$target['value'] => ['name' => $target['label'], 'office' => null]])
        ->union($offices->flatMap(fn ($office) => $office->contacts->mapWithKeys(fn ($contact) => ['contact:'.$contact->id => ['name' => $contact->name, 'office' => $office->name]])))
        ->all();
@endphp

<div class="flex flex-col gap-3 px-[22px] py-4">
    @foreach ($options as $value => $reason)
        @if ($reason && ! ($value === $officeTarget && $offices->isNotEmpty()))
            <p class="m-0 flex items-start gap-2 rounded-[10px] bg-[#FFF1D6] px-3 py-2.5 text-[13px] text-[#7A4A00]" data-test="forward-unavailable-{{ $value }}">
                <flux:icon icon="exclamation-triangle" variant="micro" class="mt-0.5 size-4 shrink-0" />
                {{ $reason }}
            </p>
        @endif
    @endforeach

    @if (collect($options)->filter(fn ($reason) => $reason === null)->isEmpty())
        <p class="m-0 text-sm text-subtle">{{ __('There is no one to forward this application to right now.') }}</p>
    @else
        <div
            x-data="{
                selected: $wire.$entangle('forward_recipients'),
                labels: @js($recipientLabels),
                max: {{ $maxRecipients }},
                open: null,
                get atLimit() { return this.selected.length >= this.max },
                isLocked(value) { return this.atLimit && ! this.selected.includes(value) },
                remove(value) { this.selected = this.selected.filter((item) => item !== value) },
                selectAll(values) {
                    const next = [...this.selected]
                    values.forEach((value) => { if (! next.includes(value) && next.length < this.max) { next.push(value) } })
                    this.selected = next
                },
                clear(values) { this.selected = this.selected.filter((item) => ! values.includes(item)) },
            }"
            class="flex flex-col gap-4"
            data-test="forward-recipients"
        >
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <div class="flex flex-col gap-0.5">
                    <span class="text-sm font-semibold text-ink">{{ __('Forward to') }}</span>
                    <span class="text-[13px] text-muted">{{ __('Choose one or more. Everyone you choose gets the same email.') }}</span>
                </div>
                <span class="text-[13px] font-semibold text-ink-soft tabular-nums" data-test="forward-counter" x-text="`${selected.length} of ${max} selected`">{{ __('0 of :max selected', ['max' => $maxRecipients]) }}</span>
            </div>

            @if ($staffTargets->isNotEmpty())
                <fieldset class="m-0 flex min-w-0 flex-col gap-1 border-0 p-0" data-test="forward-staff">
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
                <div class="flex min-w-0 flex-col gap-2" data-test="forward-offices">
                    <span class="text-xs font-semibold tracking-[0.06em] text-subtle uppercase">{{ __('Offices') }}</span>

                    @foreach ($offices as $office)
                        @php
                            $contactValues = $office->contacts->map(fn ($contact) => 'contact:'.$contact->id)->values();
                        @endphp

                        @if ($office->contacts->isEmpty())
                            <div class="flex min-h-11 flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded-lg border border-border-soft bg-[#FAF8F9] px-3 py-2 text-muted" data-test="forward-office-empty">
                                <span class="min-w-0 text-sm font-medium break-words">{{ $office->name }}</span>
                                <span class="flex flex-wrap items-center gap-x-3 text-[13px]">
                                    {{ __('No contact added') }}
                                    @if ($isAdminOfficer)
                                        <a href="{{ route('admin.offices.index') }}" wire:navigate class="font-semibold">{{ __('Manage offices') }}</a>
                                    @endif
                                </span>
                            </div>
                        @else
                            <div class="rounded-lg border border-border-soft" data-test="forward-office">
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

            <div class="flex flex-col gap-2" data-test="forward-selected">
                <span class="text-xs font-semibold tracking-[0.06em] text-subtle uppercase">{{ __('Selected') }}</span>
                <p class="m-0 text-[13px] text-muted" x-show="selected.length === 0">{{ __('No one selected yet.') }}</p>
                <ul class="m-0 flex list-none flex-wrap gap-2 p-0">
                    <template x-for="value in selected" :key="value">
                        <li class="flex max-w-full items-center gap-1 rounded-full bg-[#F3E8FF] py-1 ps-3 pe-1 text-[13px] text-ink-soft" data-test="forward-chip">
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

        <flux:error name="forward_recipients" />

        <flux:textarea wire:model="forward_note" :label="__('Note')" rows="3" maxlength="1000" :placeholder="__('Why you are forwarding it and what you need.')" />

        <x-confirm-modal
            name="confirm-forward"
            :heading="__('Forward this application?')"
            :text="__('The student will only see where it was forwarded, never your note.')"
            :confirmLabel="__('Forward')"
            variant="primary"
            confirmAction="forward"
        >
            <x-slot:trigger>
                <flux:button variant="primary" icon="arrow-uturn-right" class="w-full" wire:loading.attr="disabled" wire:target="forward">{{ __('Forward') }}</flux:button>
            </x-slot:trigger>
        </x-confirm-modal>
    @endif
</div>
