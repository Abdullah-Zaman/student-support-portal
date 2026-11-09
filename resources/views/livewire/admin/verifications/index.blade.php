<div class="flex flex-col gap-6 py-7">
    <x-page-header
        :title="__('Student verification')"
        :subtitle="$this->isSuperAdmin ? __('ID cards that need a decision, across all departments.') : __('ID cards from your department that need a decision.')"
    />

    <div class="flex flex-wrap items-end gap-4 rounded-[14px] border border-border bg-white px-6 py-5">
        <div class="flex min-w-0 basis-56 flex-col gap-1">
            <flux:select wire:model.live="status" :label="__('Status')">
                <flux:select.option value="">{{ __('Waiting and rejected') }}</flux:select.option>
                <flux:select.option value="needs_review">{{ __('Waiting for decision') }}</flux:select.option>
                <flux:select.option value="rejected">{{ __('Rejected') }}</flux:select.option>
                <flux:select.option value="approved">{{ __('Approved') }}</flux:select.option>
            </flux:select>
        </div>
    </div>

    @if ($this->verifications->isEmpty())
        <x-empty-state icon="identification" :title="__('Nothing to review')" :description="__('No ID cards are waiting for a decision.')" />
    @else
        <div class="flex flex-col gap-4">
            @foreach ($this->verifications as $verification)
                @php($student = $verification->student)
                <x-card wire:key="verification-{{ $verification->id }}" data-test="verification-row">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="flex flex-col gap-0.5">
                            <a href="{{ route(($this->isSuperAdmin ? 'super-admin.' : 'admin.').'students.show', $student) }}" wire:navigate class="text-[15px] font-bold text-ink no-underline">{{ $student->user->name }}</a>
                            <span class="text-[13px] text-subtle tabular-nums">{{ $student->registration_no }} · {{ $student->program->name }}@if ($this->isSuperAdmin) · {{ $student->user->department?->name }}@endif</span>
                        </div>
                        <flux:badge :color="$verification->status->color()" size="sm">{{ $verification->status->label() }}</flux:badge>
                    </div>

                    <div class="mt-4">
                        <x-verification-details :student="$student" :verification="$verification" />
                    </div>

                    @if ($verification->status === \App\Enums\VerificationStatus::Approved)
                        <p class="m-0 mt-4 text-sm text-subtle" data-test="approval-details">
                            {{ ($verification->reviewed_at ?? $verification->updated_at)->format('d M Y, H:i') }}
                            · {{ __('Approved by :name', ['name' => $verification->reviewer?->name ?? __('the system')]) }}
                            · {{ $verification->method?->label() }}
                        </p>
                    @else
                    @if ($verification->rejection_reason)
                        <p class="m-0 mt-3 text-sm text-muted">{{ $verification->rejection_reason }}</p>
                    @endif

                    <p class="m-0 mt-3 text-sm text-subtle">{{ trans_choice('{1} :count automatic attempt|[0,*] :count automatic attempts', $verification->attempts) }}</p>

                    <div class="mt-4 flex flex-wrap items-center gap-2">
                        @if ($verification->hasCardFile())
                            <flux:button size="sm" icon="photo" :href="route('verifications.card.show', $verification)" target="_blank">{{ __('View card') }}</flux:button>
                        @else
                            <span class="text-sm text-subtle">{{ __('No card image') }}</span>
                        @endif
                        <flux:spacer />
                        <flux:button size="sm" variant="primary" wire:click="startVerificationAction('approve', '{{ $student->ulid }}')" data-test="approve-verification">{{ __('Approve') }}</flux:button>
                        <flux:button size="sm" variant="danger" wire:click="startVerificationAction('reject', '{{ $student->ulid }}')" data-test="reject-verification">{{ __('Reject') }}</flux:button>
                        <flux:button size="sm" wire:click="startVerificationAction('without_card', '{{ $student->ulid }}')" data-test="verify-without-card">{{ __('Verify without card') }}</flux:button>
                    </div>
                    @endif
                </x-card>
            @endforeach
        </div>

        <div>{{ $this->verifications->links() }}</div>
    @endif

    <x-verification-action-modal />
</div>
