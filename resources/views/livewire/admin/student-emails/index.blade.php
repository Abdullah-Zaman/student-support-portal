<div class="flex flex-col gap-6 py-7">
    <x-page-header
        :title="__('Student emails')"
        :subtitle="__('Choose which emails students get from the portal, and which Gmail accounts send them. Bell notifications are never affected.')"
    />

    @if (session('sender_status'))
        <flux:callout variant="success" icon="check-circle" :heading="session('sender_status')" />
    @endif
    @if (session('sender_error'))
        <flux:callout variant="danger" icon="exclamation-triangle" :heading="session('sender_error')" />
    @endif

    <x-panel :title="__('Sending')">
        <div class="flex flex-col gap-1 px-[22px] py-4">
            <flux:switch wire:model.live="master_enabled" :label="__('All student emails')" :description="__('When off, no student email is sent. Students still see everything in the bell.')" data-test="master-switch" />
        </div>

        <div class="border-t border-border-soft px-[22px] py-4">
            <div class="mb-3 text-sm font-semibold text-ink">{{ __('Kinds of email') }}</div>
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach ($types as $type)
                    <flux:switch
                        wire:key="type-{{ $type->value }}"
                        wire:model.live="type_enabled.{{ $type->value }}"
                        :label="$type->label()"
                        :disabled="! $master_enabled"
                    />
                @endforeach
            </div>
            <p class="m-0 mt-3 text-sm text-subtle">{{ __('The email for a new timetable is not sent: students only get a bell notification.') }}</p>
        </div>
    </x-panel>

    <x-panel :title="__('Stopped students')">
        <div class="flex flex-col gap-3 px-[22px] py-4">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search by name or reg no, e.g. F22-171')" />
            <p class="m-0 mt-1 text-xs text-subtle">{{ __('Tip: F22-171 is enough. Capital or small letters both work.') }}</p>

            @if ($this->searchResults->isNotEmpty())
                <ul class="m-0 flex flex-col divide-y divide-border-soft rounded-lg border border-border-soft p-0">
                    @foreach ($this->searchResults as $student)
                        <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-2.5" wire:key="result-{{ $student->id }}">
                            <div class="min-w-0">
                                <div class="font-semibold text-ink">{{ $student->user->name }}</div>
                                <div class="text-sm text-muted">{{ $student->registration_no }}</div>
                            </div>
                            <flux:button size="sm" wire:click="stopStudent({{ $student->id }})">{{ __('Stop emails') }}</flux:button>
                        </li>
                    @endforeach
                </ul>
            @elseif (mb_strlen(trim($search)) >= 2)
                <p class="m-0 text-sm text-subtle">{{ __('No student found whose emails are still on.') }}</p>
            @endif
        </div>

        <ul class="m-0 flex flex-col p-0">
            @forelse ($this->stoppedStudents as $student)
                <li class="flex flex-wrap items-center justify-between gap-3 border-t border-border-soft px-[22px] py-3" wire:key="stopped-{{ $student->id }}">
                    <div class="min-w-0">
                        <div class="font-semibold text-ink">{{ $student->user->name }}</div>
                        <div class="text-sm text-muted">{{ $student->registration_no }} · {{ __('stopped :when', ['when' => $student->emails_stopped_at->diffForHumans()]) }}</div>
                    </div>
                    <flux:button size="sm" variant="ghost" wire:click="resumeStudent({{ $student->id }})">{{ __('Turn back on') }}</flux:button>
                </li>
            @empty
                <li class="border-t border-border-soft px-[22px] py-3 text-sm text-subtle">{{ __('No student has their emails stopped.') }}</li>
            @endforelse
        </ul>
    </x-panel>

    <x-panel :title="__('Sender accounts')">
        <div class="flex flex-wrap items-center justify-between gap-3 px-[22px] py-4">
            <p class="m-0 max-w-2xl text-sm text-muted">
                {{ __('Student emails are sent from these Gmail accounts, taking turns and switching before each one reaches its daily limit. Only permission to send email is asked for. If every account is used up, emails wait for the daily reset and you get a bell alert.') }}
            </p>
            <flux:button variant="primary" icon="plus" :href="route('google.connect-sender')" data-test="add-sender">{{ __('Add Gmail account') }}</flux:button>
        </div>

        <ul class="m-0 flex flex-col p-0">
            @forelse ($this->senders as $sender)
                <li class="flex flex-wrap items-center justify-between gap-4 border-t border-border-soft px-[22px] py-3.5" wire:key="sender-{{ $sender->id }}">
                    <div class="min-w-0">
                        <div class="font-semibold text-ink">{{ $sender->google_email }}</div>
                        <div class="mt-1 flex flex-wrap items-center gap-2 text-sm text-muted">
                            @if ($sender->needs_reconnect)
                                <flux:badge color="red" size="sm">{{ __('Reconnect needed') }}</flux:badge>
                            @elseif ($sender->is_active)
                                <flux:badge color="green" size="sm">{{ __('Active') }}</flux:badge>
                            @else
                                <flux:badge color="zinc" size="sm">{{ __('Inactive') }}</flux:badge>
                            @endif
                            <span>{{ __('Sent today: :count of :limit', ['count' => $sender->sentTodayCount(), 'limit' => $sender->daily_limit]) }}</span>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-3">
                        <label class="flex items-center gap-2 text-sm text-muted">
                            {{ __('Daily limit') }}
                            <input
                                type="number"
                                min="1"
                                max="{{ \App\Livewire\Admin\StudentEmails\Index::MAX_DAILY_LIMIT }}"
                                value="{{ $sender->daily_limit }}"
                                wire:change="updateLimit({{ $sender->id }}, $event.target.value)"
                                class="w-24 rounded-lg border border-[#D9D2D7] bg-white px-2.5 py-1.5 text-sm text-ink"
                            />
                        </label>
                        @if ($sender->needs_reconnect)
                            <flux:button size="sm" :href="route('google.connect-sender')">{{ __('Reconnect') }}</flux:button>
                        @endif
                        <flux:button size="sm" variant="ghost" wire:click="toggleSender({{ $sender->id }})">{{ $sender->is_active ? __('Make inactive') : __('Make active') }}</flux:button>
                        <flux:button size="sm" variant="ghost" class="text-red-600" wire:click="confirmRemoveSender({{ $sender->id }})">{{ __('Remove') }}</flux:button>
                    </div>
                </li>
            @empty
                <li class="border-t border-border-soft px-[22px] py-3 text-sm text-subtle">{{ __('No sender account yet. Student emails cannot be sent until you add one.') }}</li>
            @endforelse
        </ul>
    </x-panel>

    <flux:modal name="remove-sender" class="md:w-96">
        <div class="flex flex-col gap-5">
            <flux:heading size="lg">{{ __('Remove this sender account?') }}</flux:heading>
            <p class="m-0 text-sm text-muted">{{ __('The portal will stop sending from it and its access will be revoked at Google.') }}</p>
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" wire:click="removeSender">{{ __('Remove') }}</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
