<?php

namespace App\Livewire\Settings;

use App\Actions\Profile\UpdateProfilePhoto;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use RuntimeException;

/**
 * The profile photo card on a user's own profile page: upload a new photo
 * or go back to initials.
 */
class ProfilePhoto extends Component
{
    use WithFileUploads;

    public const MAX_KILOBYTES = 2048;

    private const MAX_UPLOADS_PER_HOUR = 10;

    public ?TemporaryUploadedFile $photo = null;

    /**
     * The page this card sits on, so the layout (sidebar or header avatar)
     * is rendered again after a change.
     */
    public string $returnUrl = '';

    public function mount(): void
    {
        $this->returnUrl = url()->current();
    }

    public function save(UpdateProfilePhoto $profilePhoto): void
    {
        $user = Auth::user();
        $throttleKey = 'profile-photo:'.$user->id;

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_UPLOADS_PER_HOUR)) {
            $this->addError('photo', __('Too many photo uploads. Try again in :minutes minutes.', [
                'minutes' => (int) ceil(RateLimiter::availableIn($throttleKey) / 60),
            ]));

            return;
        }

        RateLimiter::hit($throttleKey, 3600);

        $this->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.self::MAX_KILOBYTES, 'dimensions:max_width=4096,max_height=4096'],
        ], [
            'photo.max' => __('The photo must not be larger than 2 MB.'),
            'photo.dimensions' => __('The photo must not be larger than 4096 x 4096 pixels.'),
            'photo.image' => __('The photo must be a JPG, PNG or WebP image.'),
            'photo.mimes' => __('The photo must be a JPG, PNG or WebP image.'),
        ]);

        try {
            $profilePhoto->store($user, $this->photo);
        } catch (RuntimeException) {
            $this->addError('photo', __('The photo could not be read. Try a different image.'));

            return;
        }

        $this->reset('photo');
        Flux::toast(variant: 'success', text: __('Profile photo updated.'));
        $this->redirect($this->returnUrl, navigate: true);
    }

    public function remove(UpdateProfilePhoto $profilePhoto): void
    {
        $profilePhoto->remove(Auth::user());

        $this->js("document.querySelector('dialog[data-modal=\"confirm-remove-photo\"]')?.close()");
        $this->dispatch('modal-close', name: 'confirm-remove-photo');
        Flux::toast(variant: 'success', text: __('Profile photo removed.'));
        $this->redirect($this->returnUrl, navigate: true);
    }

    public function render(): View
    {
        return view('livewire.settings.profile-photo');
    }
}
