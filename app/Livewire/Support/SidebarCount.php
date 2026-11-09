<?php

namespace App\Livewire\Support;

use App\Enums\RoleName;
use App\Enums\SupportRequestStatus;
use App\Models\SupportRequest;
use App\Models\SupportRequestMessage;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The sidebar badge on Help & Support (staff) and Support requests
 * (Super Admin): replies the signed-in user has not read yet, plus open
 * requests for the Super Admin. Refreshes
 * every 15 seconds while the tab is visible.
 */
class SidebarCount extends Component
{
    public string $label = '';

    #[Computed]
    public function unreadCount(): int
    {
        $user = Auth::user();
        $unreadReplies = SupportRequestMessage::query()->unreadFor($user)->count();

        if (! $user->hasRole(RoleName::SuperAdmin->value)) {
            return $unreadReplies;
        }

        return $unreadReplies + SupportRequest::query()->where('status', SupportRequestStatus::Open)->count();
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
