@php use App\Livewire\Settings\ProfilePhoto; @endphp
<section
    class="flex flex-col gap-4"
    data-test="profile-photo"
    x-data="{
        maxBytes: {{ ProfilePhoto::MAX_KILOBYTES * 1024 }},
        error: null,
        uploading: false,
        choose(input) {
            this.error = null;
            const file = input.files[0];

            if (! file) {
                return;
            }

            if (! ['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
                this.error = @js(__('The photo must be a JPG, PNG or WebP image.'));
                input.value = '';
            } else if (file.size > this.maxBytes) {
                this.error = @js(__('The photo must not be larger than 2 MB.'));
                input.value = '';
            }
        },
    }"
>
    <div>
        <h3 class="m-0 text-[15px] font-bold text-ink">{{ __('Profile photo') }}</h3>
        <p class="m-0 mt-1 text-sm text-muted">{{ __('JPG, PNG or WebP, up to 2 MB. It is cropped to a square and saved as soon as you choose it.') }}</p>
    </div>

    <div class="flex flex-wrap items-center gap-4">
        <x-avatar :user="auth()->user()" size="xl" />

        <div class="flex min-w-0 flex-col gap-2">
            <input
                type="file"
                wire:model="photo"
                accept="image/jpeg,image/png,image/webp"
                aria-label="{{ __('Choose a photo') }}"
                class="block w-full max-w-xs text-sm text-ink-soft file:me-3 file:cursor-pointer file:rounded-lg file:border-0 file:bg-avatar file:px-3.5 file:py-2.5 file:text-sm file:font-semibold file:text-plum-link"
                data-test="profile-photo-input"
                x-on:change="choose($el)"
                x-on:livewire-upload-start="uploading = true"
                x-on:livewire-upload-finish="uploading = false; $wire.save()"
                x-on:livewire-upload-error="uploading = false; error = @js(__('The photo could not be uploaded. It may be too large, or the connection was lost. Try a smaller image.'))"
            />

            <p class="m-0 text-[13px] text-muted" x-show="uploading" x-cloak data-test="profile-photo-progress">{{ __('Uploading your photo…') }}</p>

            <p class="m-0 text-[13px] text-red-700" x-show="error" x-text="error" x-cloak role="alert" data-test="profile-photo-client-error"></p>

            @error('photo')
                <p class="m-0 text-[13px] text-red-700" role="alert" data-test="profile-photo-error">{{ $message }}</p>
            @enderror

            @if (auth()->user()->avatar_path)
                <div>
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
                </div>
            @endif
        </div>
    </div>
</section>
