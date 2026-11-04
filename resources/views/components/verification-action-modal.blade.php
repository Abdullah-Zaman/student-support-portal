{{-- Shared confirmation for the verification actions of ReviewsStudentVerifications. --}}
<flux:modal name="verification-action" class="md:w-[28rem]">
    <div class="space-y-5">
        <div>
            <flux:heading size="lg">
                @switch($this->verificationAction)
                    @case('approve') {{ __('Approve this ID card?') }} @break
                    @case('reject') {{ __('Reject this ID card?') }} @break
                    @default {{ __('Verify without a card?') }}
                @endswitch
            </flux:heading>
            <flux:subheading>
                @switch($this->verificationAction)
                    @case('approve') {{ __('The student is marked as verified and the card image is deleted.') }} @break
                    @case('reject') {{ __('The student sees your reason and can upload the card again.') }} @break
                    @default {{ __('Use this for a lost or unreadable card. The student is marked as verified; your reason is kept in the audit log.') }}
                @endswitch
            </flux:subheading>
        </div>

        @if ($this->verificationAction !== 'approve')
            <flux:textarea wire:model="verificationReason" :label="__('Reason')" rows="3" maxlength="500" />
            @error('verificationReason')
                <p class="m-0 text-sm text-red-600" role="alert">{{ $message }}</p>
            @enderror
        @endif

        <div class="flex gap-2">
            <flux:spacer />
            <flux:modal.close>
                <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
            </flux:modal.close>
            <flux:button :variant="$this->verificationAction === 'reject' ? 'danger' : 'primary'" wire:click="confirmVerificationAction" data-test="confirm-verification-action">
                {{ __('Confirm') }}
            </flux:button>
        </div>
    </div>
</flux:modal>
