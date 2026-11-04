@php
    use App\Enums\OnboardingRequirement;
@endphp

<div class="flex flex-col gap-6 py-8">
    <x-page-header
        :title="__('Finish setting up your account')"
        :subtitle="__('Complete these steps once. You can use the portal as soon as they are done.')"
    />

    <div class="flex max-w-2xl flex-col gap-5">
        @if ($this->isRequired(OnboardingRequirement::IdCard))
            @php($verification = $this->verification)
            <x-card data-test="onboarding-id-card">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="m-0 text-[17px] font-bold text-ink">{{ __('1. Verify your ID card') }}</h2>
                        <p class="m-0 mt-1 text-sm text-muted">{{ __('Upload a clear photo of the front of your university ID card. JPG, PNG or WebP, up to 5 MB. We only compare your name and registration number; the image is deleted once it is accepted.') }}</p>
                    </div>
                    @if ($this->isPending(OnboardingRequirement::IdCard))
                        <flux:badge :color="$this->isChecking() ? 'blue' : ($this->isUnderReview() ? 'amber' : 'zinc')" size="sm" :icon="$this->isChecking() || $this->isUnderReview() ? 'clock' : 'identification'">{{ $this->isChecking() ? __('Checking') : ($this->isUnderReview() ? __('Under review') : __('To do')) }}</flux:badge>
                    @else
                        <flux:badge color="green" size="sm" icon="check">{{ __('Done') }}</flux:badge>
                    @endif
                </div>

                @if ($this->isPending(OnboardingRequirement::IdCard))
                    @if ($this->isChecking())
                        <p class="m-0 mt-4 rounded-lg bg-[#EAF2FF] px-4 py-3 text-sm text-ink-soft" role="status" wire:poll.3s="refreshStatus" data-test="card-checking">{{ __('Checking your card...') }} {{ __('This can take a minute or two. You can leave this page open.') }}</p>
                    @elseif ($this->isUnderReview())
                        <p class="m-0 mt-4 rounded-lg bg-[#FFF7E6] px-4 py-3 text-sm text-ink-soft" data-test="card-under-review">{{ __('Your card could not be verified. Please contact your Admin Office.') }}</p>
                    @endif

                    @if ($verification?->status === \App\Enums\VerificationStatus::Rejected && $verification->rejection_reason)
                        <p class="m-0 mt-4 rounded-lg bg-[#FDECEA] px-4 py-3 text-sm text-[#8A1C14]" role="alert" data-test="card-rejected">{{ $verification->rejection_reason }}
                            @if ($verification->attempts > 0)
                                {{ trans_choice('{1} You have 1 attempt left.|[0,*] You have :count attempts left.', $verification->attemptsLeft()) }}
                            @endif
                        </p>
                    @endif

                    @unless ($this->isChecking() || $this->isUnderReview())
                    <div>
                        <div class="mt-4 flex flex-col gap-3">
                            <input
                                type="file"
                                wire:model="card"
                                accept="image/jpeg,image/png,image/webp"
                                aria-label="{{ __('Choose a photo of your ID card') }}"
                                class="block w-full max-w-sm text-sm text-ink-soft file:me-3 file:cursor-pointer file:rounded-lg file:border-0 file:bg-avatar file:px-3.5 file:py-2.5 file:text-sm file:font-semibold file:text-plum-link"
                                data-test="card-input"
                            />
                            @error('card')
                                <p class="m-0 text-sm text-red-600" role="alert">{{ $message }}</p>
                            @enderror
                            <div class="flex items-center gap-3">
                                <flux:button variant="primary" wire:click="uploadCard" wire:loading.attr="disabled" wire:target="card,uploadCard" data-test="upload-card-button">{{ __('Check my card') }}</flux:button>
                                <span class="text-sm text-muted" wire:loading wire:target="card,uploadCard">{{ __('Please wait…') }}</span>
                            </div>
                        </div>
                    </div>
                    @endunless
                @endif
            </x-card>
        @endif

        @if ($this->isRequired(OnboardingRequirement::ProfilePhoto))
            <x-card data-test="onboarding-photo">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <h2 class="m-0 text-[17px] font-bold text-ink">{{ __('2. Add your profile photo') }}</h2>
                    @if ($this->isPending(OnboardingRequirement::ProfilePhoto))
                        <flux:badge color="zinc" size="sm" icon="camera">{{ __('To do') }}</flux:badge>
                    @else
                        <flux:badge color="green" size="sm" icon="check">{{ __('Done') }}</flux:badge>
                    @endif
                </div>
                <div class="mt-4">
                    <livewire:settings.profile-photo />
                </div>
            </x-card>
        @endif

        @if ($this->isRequired(OnboardingRequirement::Section))
            <x-card data-test="onboarding-section">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="m-0 text-[17px] font-bold text-ink">{{ __('3. Choose your section') }}</h2>
                        <p class="m-0 mt-1 text-sm text-muted">{{ __('Your section decides which classes appear on your timetable.') }}</p>
                    </div>
                    @if ($this->isPending(OnboardingRequirement::Section))
                        <flux:badge color="zinc" size="sm" icon="academic-cap">{{ __('To do') }}</flux:badge>
                    @else
                        <flux:badge color="green" size="sm" icon="check">{{ __('Done') }}</flux:badge>
                    @endif
                </div>

                @if ($this->isPending(OnboardingRequirement::Section))
                    <form wire:submit="saveSection" class="mt-4 flex max-w-xs flex-col gap-4">
                        <flux:select wire:model="section" :label="__('Section')" data-test="onboarding-section-select">
                            <flux:select.option value="">{{ __('Select your section') }}</flux:select.option>
                            @foreach ($this->sectionOptions as $sectionName)
                                <flux:select.option :value="$sectionName">{{ $sectionName }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        @error('section')
                            <p class="m-0 text-sm text-red-600" role="alert">{{ $message }}</p>
                        @enderror
                        <flux:button type="submit" variant="primary" data-test="save-section-button">{{ __('Save section') }}</flux:button>
                    </form>
                @endif
            </x-card>
        @endif
    </div>
</div>
