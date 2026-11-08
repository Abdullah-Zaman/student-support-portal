<?php

namespace App\Livewire\Insights;

use App\Enums\InsightsRange;
use App\Enums\RoleName;
use App\Support\InsightsReport;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Lazy;
use Livewire\Component;

/**
 * The small Insights card on the Admin Officer, HOD and Dean dashboards.
 * It loads after the dashboard (skeleton first), so it can never slow
 * the dashboard down.
 */
#[Lazy]
class Card extends Component
{
    public function boot(): void
    {
        $this->authorize('view-insights');
    }

    public function placeholder(): View
    {
        return view('livewire.insights.card-skeleton');
    }

    /**
     * @return array{pending: int, average_seconds: int|null, this_week: int, generated_at: string}
     */
    #[Computed]
    public function numbers(): array
    {
        return InsightsReport::forUser(Auth::user(), InsightsRange::ThisSemester)->dashboardCard();
    }

    public function insightsUrl(): string
    {
        $role = Auth::user()->staffRole();

        return route(($role === RoleName::AdminOfficer ? 'admin' : $role->value).'.insights');
    }

    public function render(): View
    {
        return view('livewire.insights.card');
    }
}
