<?php

namespace App\Livewire\Admin;

use App\Actions\Forwarding\ForwardApplication;
use App\Enums\RoleName;
use App\Models\Setting;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Registrar Settings')]
class RegistrarSettings extends Component
{
    public string $registrar_email = '';

    public string $registrar_name = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->hasRole(RoleName::AdminOfficer->value), 403);

        $this->registrar_email = (string) ForwardApplication::registrarEmail();
        $this->registrar_name = (string) ForwardApplication::registrarName();
    }

    public function save(): void
    {
        abort_unless(auth()->user()?->hasRole(RoleName::AdminOfficer->value), 403);

        $validated = $this->validate([
            'registrar_email' => ['nullable', 'string', 'email', 'max:255'],
            'registrar_name' => [Rule::requiredIf(fn () => trim($this->registrar_email) !== ''), 'nullable', 'string', 'max:100'],
        ], [
            'registrar_name.required' => __('Enter the Registrar name. It is used in the greeting of forwarded emails.'),
        ]);

        Setting::set(ForwardApplication::REGISTRAR_EMAIL_SETTING, $validated['registrar_email'] ? strtolower($validated['registrar_email']) : null);
        Setting::set(ForwardApplication::REGISTRAR_NAME_SETTING, trim((string) $validated['registrar_name']) !== '' ? trim($validated['registrar_name']) : null);

        Flux::toast(variant: 'success', text: __('Registrar settings saved.'));
    }

    public function render(): View
    {
        return view('livewire.admin.registrar-settings');
    }
}
