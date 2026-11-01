<?php

namespace App\Livewire\Notifications;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

class SidebarCount extends Component
{
    /**
     * Same definition as the top-bar bell: unread database notifications of the signed-in user.
     */
    #[Computed]
    public function unreadCount(): int
    {
        return Auth::user()->unreadNotifications()->count();
    }

    #[On('notifications-updated')]
    public function refresh(): void
    {
        unset($this->unreadCount);
    }

    public function render(): View
    {
        return view('livewire.notifications.sidebar-count');
    }
}
