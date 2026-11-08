<?php

namespace App\Livewire\Insights;

use App\Enums\InsightsRange;
use App\Enums\RoleName;
use App\Models\Department;
use App\Models\Faculty;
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
 * on every request so turning it off takes effect at once. The Super
 * Admin gets a view-only preview of any department or faculty that works
 * even with every switch off.
 */
#[Title('Insights')]
class Index extends Component
{
    #[Url]
    public string $range = 'semester';

    /** Super Admin preview only: "department:ID" or "faculty:ID". */
    #[Url]
    public string $scope = '';

    public function boot(): void
    {
        if (! $this->isPreview()) {
            $this->authorize('view-insights');
        }
    }

    public function isPreview(): bool
    {
        return Auth::user()?->hasRole(RoleName::SuperAdmin->value) === true;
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
     * The departments and faculties a Super Admin can preview.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function scopeOptions(): array
    {
        $options = [];

        foreach (Department::query()->orderBy('name')->pluck('name', 'id') as $id => $name) {
            $options['department:'.$id] = $name;
        }

        foreach (Faculty::query()->orderBy('name')->pluck('name', 'id') as $id => $name) {
            $options['faculty:'.$id] = $name.' ('.__('whole faculty').')';
        }

        return $options;
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function report(): array
    {
        $range = $this->selectedRange();

        if ($this->isPreview()) {
            $scope = array_key_exists($this->scope, $this->scopeOptions()) ? $this->scope : (string) array_key_first($this->scopeOptions());
            [$kind, $id] = array_pad(explode(':', $scope), 2, '0');

            return ($kind === 'faculty' ? InsightsReport::forFaculty((int) $id, $range) : InsightsReport::forDepartment((int) $id, $range))->build();
        }

        return InsightsReport::forUser(Auth::user(), $range)->build();
    }

    public function render(): View
    {
        return view('livewire.insights.index', [
            'ranges' => InsightsRange::cases(),
            'selected' => $this->selectedRange(),
        ]);
    }
}
