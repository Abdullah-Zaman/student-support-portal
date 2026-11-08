<?php

namespace App\Livewire\Insights;

use App\Enums\InsightsRange;
use App\Support\InsightsReport;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Counts and charts for the Admin Officer, HOD and Dean. Nothing here
 * loads a student or an application row, only aggregated numbers. The
 * page is gated by the Super Admin switch for the user's role, checked
 * on every request so turning it off takes effect at once.
 */
#[Title('Insights')]
class Index extends Component
{
    #[Url]
    public string $range = 'semester';

    public function boot(): void
    {
        $this->authorize('view-insights');
    }

    public function setRange(string $range): void
    {
        $this->range = (InsightsRange::tryFrom($range) ?? InsightsRange::ThisSemester)->value;
    }

    public function selectedRange(): InsightsRange
    {
        return InsightsRange::tryFrom($this->range) ?? InsightsRange::ThisSemester;
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function report(): array
    {
        return InsightsReport::forUser(Auth::user(), $this->selectedRange())->build();
    }

    public function render(): View
    {
        return view('livewire.insights.index', [
            'ranges' => InsightsRange::cases(),
            'selected' => $this->selectedRange(),
        ]);
    }
}
