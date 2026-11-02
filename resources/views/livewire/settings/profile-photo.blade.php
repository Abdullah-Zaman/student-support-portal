<section class="flex flex-col gap-4" data-test="profile-photo">
    <div>
        <h3 class="m-0 text-[15px] font-bold text-ink">{{ __('Profile photo') }}</h3>
        <p class="m-0 mt-1 text-sm text-muted">{{ __('JPG, PNG or WebP, up to 2 MB. It is cropped to a square.') }}</p>
    </div>

    <div class="flex flex-wrap items-center gap-4">
        <x-avatar :user="auth()->user()" size="xl" />

        <form wire:submit="save" class="flex min-w-0 flex-col gap-2">
            <input
                type="file"
                wire:model="photo"
                accept="image/jpeg,image/png,image/webp"
                aria-label="{{ __('Choose a photo') }}"
                class="block w-full max-w-xs text-sm text-ink-soft file:me-3 file:cursor-pointer file:rounded-lg file:border-0 file:bg-avatar file:px-3.5 file:py-2.5 file:text-sm file:font-semibold file:text-plum-link"
                data-test="profile-photo-input"
            />

            @error('photo')
                <p class="m-0 text-[13px] text-red-700" data-test="profile-photo-error">{{ $message }}</p>
            @enderror

            <div class="flex flex-wrap gap-2">
                <flux:button type="submit" variant="primary" size="sm" wire:loading.attr="disabled" wire:target="photo,save" :disabled="! $photo" data-test="profile-photo-save">
                    {{ __('Upload photo') }}
                </flux:button>

                @if (auth()->user()->avatar_path)
                    <x-confirm-modal
                        name="confirm-remove-photo"
                        :heading="__('Remove profile photo?')"
                        :text="__('Your photo will be deleted and your initials shown instead.')"
                        :confirmLabel="__('Remove')"
                        confirmAction="remove"
                    >
                        <x-slot:trigger>
                            <flux:button size="sm" variant="ghost" icon="trash" data-test="profile-photo-remove">{{ __('Remove photo') }}</flux:button>
                        </x-slot:trigger>
                    </x-confirm-modal>
                @endif
            </div>
        </form>
    </div>
</section>
