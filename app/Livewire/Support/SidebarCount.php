<?php

namespace App\Livewire\Support;

use App\Models\SupportRequestMessage;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The sidebar badge on Help & Support (staff) and Support requests
 * (Super Admin): replies the signed-in user has not read yet. Refreshes
 * every 15 seconds while the tab is visible.
 */
class SidebarCount extends Component
{
    public string $label = '';

    #[Computed]
    public function unreadCount(): int
    {
        return SupportRequestMessage::query()->unreadFor(Auth::user())->count();
    }

    #[On('support-replies-updated')]
    public function refresh(): void
    {
        unset($this->unreadCount);
    }

    public function render(): View
    {
        return view('livewire.support.sidebar-count');
    }
}
