@php
    $routePrefix = $this->isSuperAdmin ? 'super-admin.' : 'admin.';
@endphp

<div class="flex flex-col gap-6 py-7">
    <x-back-link :href="route($routePrefix.'students.index')" :label="__('Students')" />

    <x-page-header :title="$student->user->name" :subtitle="$student->registration_no">
        <x-slot:actions>
            <flux:badge :color="$this->isSuspended ? 'red' : 'green'">
                {{ $this->isSuspended ? __('Suspended') : __('Active') }}
            </flux:badge>
        </x-slot:actions>
    </x-page-header>

    <div class="flex flex-wrap items-start gap-6">
        <div class="flex min-w-0 flex-[999_1_640px] flex-col gap-6">
            <x-card>
                <x-avatar :user="$student->user" size="xl" class="mb-5" />

                <dl class="m-0 flex flex-wrap gap-x-10 gap-y-4">
                    <div class="flex flex-col gap-1">
                        <dt class="text-xs font-semibold tracking-[0.06em] text-subtle uppercase">{{ __('Program') }}</dt>
                        <dd class="m-0 text-[15px] font-semibold">{{ $student->program->name }}</dd>
                    </div>
                    <div class="flex flex-col gap-1">
                        <dt class="text-xs font-semibold tracking-[0.06em] text-subtle uppercase">{{ __('Batch') }}</dt>
                        <dd class="m-0 text-[15px] font-semibold">{{ $student->batch_label }}</dd>
                    </div>
                    <div class="flex flex-col gap-1">
                        <dt class="text-xs font-semibold tracking-[0.06em] text-subtle uppercase">{{ __('Current semester') }}</dt>
                        <dd class="m-0 text-[15px] font-semibold">
                            {{ $student->semesterLabel() }}
                            @if ($student->isBeyondNormalDuration())
                                <flux:badge color="amber" size="sm" icon="exclamation-triangle" class="ml-1" data-test="beyond-duration">{{ __('Beyond normal duration - check status') }}</flux:badge>
                            @endif
                        </dd>
                    </div>
                    <div class="flex flex-col gap-1">
                        <dt class="text-xs font-semibold tracking-[0.06em] text-subtle uppercase">{{ __('Email') }}</dt>
                        <dd class="m-0 text-[15px] font-semibold">{{ $student->user->email }}</dd>
                    </div>
                </dl>
            </x-card>

            @unless ($routePrefix === 'super-admin.')
            <x-panel :title="__('Applications')">
                @if ($this->applications->isEmpty())
                    <x-empty-note>{{ __('No applications yet.') }}</x-empty-note>
                @else
                    <ul class="m-0 flex flex-col">
                        @foreach ($this->applications as $application)
                            <li class="flex items-center justify-between gap-3 border-t border-border-soft px-[22px] py-3.5 first:border-t-0">
                                <a href="{{ route($routePrefix.'applications.show', $application) }}" wire:navigate class="flex flex-col gap-0.5 no-underline">
                                    <span class="font-semibold text-ink">{{ $application->subject }}</span>
                                    <span class="text-[13px] text-subtle tabular-nums">{{ $application->application_no }} &middot; {{ $application->category->name }} &middot; {{ $application->created_at->format('j M Y') }}</span>
                                </a>
                                <x-status-badge :status="$application->status" />
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-panel>
            @endunless
        </div>

        <aside class="flex min-w-0 flex-1 basis-80 flex-col gap-6">
            <x-panel :title="__('Correct name')">
                <div class="flex flex-col gap-3 px-[22px] py-4">
                    <flux:input wire:model="name" :label="__('Full name')" />
                    <flux:button variant="primary" class="self-end" wire:click="updateName">{{ __('Save') }}</flux:button>
                </div>
            </x-panel>

            <x-panel :title="__('Edit profile')">
                <div class="flex flex-col gap-3 px-[22px] py-4">
                    <flux:input wire:model="registration_no" :label="__('Registration no.')" />
                    <flux:select wire:model="program_id" :label="__('Program')">
                        @foreach ($this->programs as $programOption)
                            <flux:select.option :value="(string) $programOption->id" wire:key="program-{{ $programOption->id }}">{{ $programOption->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:input wire:model="batch" :label="__('Batch')" placeholder="F22" />
                    <flux:button variant="primary" class="self-end" wire:click="updateProfile" data-test="update-profile-button">{{ __('Save') }}</flux:button>
                </div>
            </x-panel>

            @unless ($student->is_alumni)
                <x-panel :title="__('Semester override')">
                    <div class="flex flex-col gap-3 px-[22px] py-4">
                        <p class="m-0 text-sm text-muted">{{ __('The semester follows the batch automatically. Override it for a gap, freeze, repeat or re-admission; it still moves forward each term.') }}</p>
                        <flux:select wire:model="semester" :label="__('Semester')">
                            @foreach (range(1, \App\Support\StudentSemester::totalSemesters()) as $semesterOption)
                                <flux:select.option :value="$semesterOption">{{ $semesterOption }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:input wire:model="semester_reason" :label="__('Reason')" maxlength="255" />
                        <div class="flex justify-end gap-2">
                            @if ($student->semester_offset !== 0)
                                <flux:button wire:click="clearSemesterOverride" data-test="clear-semester-override">{{ __('Remove override') }}</flux:button>
                            @endif
                            <flux:button variant="primary" wire:click="overrideSemester" data-test="override-semester-button">{{ __('Save override') }}</flux:button>
                        </div>
                    </div>
                </x-panel>
            @endunless

            @unless ($student->is_alumni)
                @php($verification = $this->verification)
                <x-panel :title="__('ID card verification')" data-test="verification-panel">
                    <div class="flex flex-col gap-3 px-[22px] py-4">
                        <div class="flex flex-wrap items-center gap-2">
                            <flux:badge :color="($verification?->status ?? \App\Enums\VerificationStatus::Pending)->color()" size="sm">{{ ($verification?->status ?? \App\Enums\VerificationStatus::Pending)->label() }}</flux:badge>
                            @if ($verification?->method)
                                <span class="text-sm text-muted">{{ $verification->method->label() }}</span>
                            @endif
                        </div>

                        @if ($verification?->rejection_reason && $verification->status === \App\Enums\VerificationStatus::Rejected)
                            <p class="m-0 text-sm text-muted">{{ $verification->rejection_reason }}</p>
                        @endif
                        @if ($verification?->review_note)
                            <p class="m-0 text-sm text-muted">{{ __('Reason: :reason', ['reason' => $verification->review_note]) }}</p>
                        @endif

                        <x-verification-details :student="$student" :verification="$verification" />

                        @if ($verification?->hasCardFile())
                            <flux:button size="sm" icon="photo" :href="route('verifications.card.show', $verification)" target="_blank" class="self-start">{{ __('View card') }}</flux:button>
                        @endif

                        @unless ($verification?->isApproved())
                            <div class="flex flex-wrap gap-2">
                                @if ($verification?->hasCardFile())
                                    <flux:button size="sm" variant="primary" wire:click="startVerificationAction('approve', '{{ $student->ulid }}')" data-test="approve-verification">{{ __('Approve') }}</flux:button>
                                    <flux:button size="sm" variant="danger" wire:click="startVerificationAction('reject', '{{ $student->ulid }}')" data-test="reject-verification">{{ __('Reject') }}</flux:button>
                                @endif
                                <flux:button size="sm" wire:click="startVerificationAction('without_card', '{{ $student->ulid }}')" data-test="verify-without-card">{{ __('Verify without card') }}</flux:button>
                            </div>
                        @endunless
                    </div>
                </x-panel>
            @endunless

            @unless ($student->is_alumni)
                <x-panel :title="__('Onboarding')" data-test="onboarding-panel">
                    <div class="flex flex-col gap-3 px-[22px] py-4">
                        <ul class="m-0 flex list-none flex-col gap-1.5 p-0 text-sm">
                            @foreach (\App\Enums\OnboardingRequirement::cases() as $requirementOption)
                                <li class="flex items-center justify-between gap-2">
                                    <span class="text-ink-soft">{{ $requirementOption->label() }}</span>
                                    @if (! \App\Support\OnboardingRequirements::isRequired($requirementOption))
                                        <flux:badge color="zinc" size="sm">{{ __('Not required') }}</flux:badge>
                                    @elseif ($student->isOnboardingWaived($requirementOption))
                                        <flux:badge color="blue" size="sm" icon="check">{{ __('Waived by staff') }}</flux:badge>
                                    @elseif (\App\Support\OnboardingRequirements::isSatisfied($student->user, $requirementOption))
                                        <flux:badge color="green" size="sm" icon="check">{{ __('Done') }}</flux:badge>
                                    @else
                                        <flux:badge color="amber" size="sm" icon="clock">{{ __('Pending') }}</flux:badge>
                                    @endif
                                </li>
                            @endforeach
                        </ul>

                        <flux:separator />

                        <flux:checkbox wire:model="onboarding_exempt" :label="__('Exempt this student from onboarding')" data-test="onboarding-exempt" />

                        <flux:checkbox.group wire:model="onboarding_satisfied" :label="__('Mark as satisfied')">
                            @foreach (\App\Enums\OnboardingRequirement::cases() as $requirementOption)
                                <flux:checkbox :value="$requirementOption->value" :label="$requirementOption->label()" />
                            @endforeach
                        </flux:checkbox.group>

                        <flux:input wire:model="onboarding_reason" :label="__('Reason')" maxlength="255" />
                        @error('onboarding_reason')
                            <p class="m-0 text-sm text-red-600" role="alert">{{ $message }}</p>
                        @enderror

                        <flux:button variant="primary" class="self-end" wire:click="saveOnboardingOverride" data-test="save-onboarding-override">{{ __('Save') }}</flux:button>
                    </div>
                </x-panel>
            @endunless

            <x-panel :title="__('Account')">
                <div class="flex flex-col gap-3 px-[22px] py-4">
                    @can('markEmailVerified', $student)
                        <x-confirm-modal
                            name="confirm-mark-verified"
                            :heading="__('Mark this email as verified?')"
                            :text="__('Use this when the student cannot open the verification email, for example an old mailbox that no longer exists. They will be able to log in.')"
                            :confirmLabel="__('Mark verified')"
                            variant="primary"
                            confirmAction="markEmailVerified"
                        >
                            <x-slot:trigger>
                                <flux:button class="w-full" icon="check-badge" data-test="mark-email-verified">{{ __('Mark email verified') }}</flux:button>
                            </x-slot:trigger>
                        </x-confirm-modal>
                    @endcan

                    @if ($this->isSuspended)
                        <x-confirm-modal
                            name="confirm-reactivate-student"
                            :heading="__('Reactivate this student?')"
                            :text="__('They will be able to log in again.')"
                            :confirmLabel="__('Reactivate')"
                            variant="primary"
                            confirmAction="reactivate"
                        >
                            <x-slot:trigger>
                                <flux:button variant="primary" class="w-full">{{ __('Reactivate student') }}</flux:button>
                            </x-slot:trigger>
                        </x-confirm-modal>
                    @else
                        <x-confirm-modal
                            name="confirm-suspend-student"
                            :heading="__('Suspend this student?')"
                            :text="__('They will be logged out immediately and unable to log in until reactivated.')"
                            :confirmLabel="__('Suspend')"
                            variant="danger"
                            confirmAction="suspend"
                        >
                            <x-slot:trigger>
                                <flux:button variant="danger" class="w-full">{{ __('Suspend student') }}</flux:button>
                            </x-slot:trigger>
                        </x-confirm-modal>
                    @endif
                </div>
            </x-panel>
        </aside>
    </div>

    <x-verification-action-modal />
</div>
