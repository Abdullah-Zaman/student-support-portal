<?php

namespace App\Livewire\Staff\Closed;

use App\Enums\ApplicationStatus;
use App\Enums\ClosedVisibilityPeriod;
use App\Enums\RoleName;
use App\Models\Application;
use App\Models\ApplicationCategory;
use App\Models\ApplicationClosedVisibility;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Finished (closed, resolved, rejected) applications for the Admin
 * Officer, HOD and Dean. "Recently closed" is each person's own window;
 * "Archive" lists everything they may see. Rows come from the same scopes
 * as their other lists: the department for an Admin Officer, forwarded
 * applications (Application::forwardedTo) for an HOD or Dean.
 */
#[Title('Closed')]
class Index extends Component
{
    use WithPagination;

    public const TAB_RECENT = 'recent';

    public const TAB_ARCHIVE = 'archive';

    #[Url]
    public string $tab = self::TAB_RECENT;

    #[Url]
    public string $search = '';

    #[Url]
    public string $status = '';

    #[Url]
    public string $category_id = '';

    #[Url]
    public string $date_from = '';

    #[Url]
    public string $date_to = '';

    public ?string $pendingApplicationId = null;

    public string $pendingPeriod = '';

    public function mount(): void
    {
        $this->authorize('viewClosed', Application::class);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['tab', 'search', 'status', 'category_id', 'date_from', 'date_to'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'status', 'category_id', 'date_from', 'date_to']);
        $this->resetPage();
    }

    /**
     * Step one of "Keep visible": remember the choice and ask to confirm.
     */
    public function chooseKeepVisible(string $applicationId, string $period): void
    {
        $this->authorizeKeepVisible($applicationId, $period);

        $this->pendingApplicationId = $applicationId;
        $this->pendingPeriod = $period;

        $this->modal('confirm-keep-visible')->show();
    }

    /**
     * Step two: save this user's own visibility. The pending values are
     * public Livewire state, so they are authorized and validated again.
     */
    public function saveKeepVisible(): void
    {
        $application = $this->authorizeKeepVisible((string) $this->pendingApplicationId, $this->pendingPeriod);
        $period = ClosedVisibilityPeriod::from($this->pendingPeriod);
        $user = Auth::user();
        $visibleUntil = $period->visibleUntil();

        if ($visibleUntil === null) {
            ApplicationClosedVisibility::query()
                ->where('application_id', $application->id)
                ->where('user_id', $user->id)
                ->delete();
        } else {
            ApplicationClosedVisibility::query()->updateOrCreate(
                ['application_id' => $application->id, 'user_id' => $user->id],
                ['visible_until' => $visibleUntil],
            );
        }

        activity()
            ->causedBy($user)
            ->performedOn($application)
            ->withProperties(['period' => $period->value, 'visible_until' => $visibleUntil?->toDateTimeString()])
            ->log('changed how long a closed application stays visible');

        $this->reset(['pendingApplicationId', 'pendingPeriod']);
        unset($this->recent);

        $this->js("document.querySelector('dialog[data-modal=\"confirm-keep-visible\"]')?.close()");
        $this->dispatch('modal-close', name: 'confirm-keep-visible');
        Flux::toast(variant: 'success', text: __('Saved. This only changes your own list.'));
    }

    /**
     * Resolve the application through the user's own scope (so another
     * department's or an unforwarded id is a 404), then check the policy
     * and the period against the allowed values.
     */
    private function authorizeKeepVisible(string $applicationId, string $period): Application
    {
        $application = $this->scopedQuery()->where('ulid', $applicationId)->firstOrFail();

        $this->authorize('keepVisible', $application);

        Validator::make(['period' => $period], ['period' => ['required', Rule::enum(ClosedVisibilityPeriod::class)]])->validate();

        return $application;
    }

    /**
     * @return Builder<Application>
     */
    private function scopedQuery(): Builder
    {
        $user = Auth::user();

        return $user->isReviewer()
            ? Application::query()->forwardedTo($user)
            : Application::query()->where('department_id', $user->department_id);
    }

    #[Computed]
    public function isRecentTab(): bool
    {
        return $this->tab !== self::TAB_ARCHIVE;
    }

    /**
     * @return LengthAwarePaginator<int, Application>
     */
    #[Computed]
    public function recent(): LengthAwarePaginator
    {
        $user = Auth::user();

        $applications = $this->scopedQuery()
            ->recentlyClosedFor($user)
            ->with(['student.user', 'student.program', 'category'])
            ->orderByDesc('finished_at')
            ->orderByDesc('id')
            ->paginate(15);

        $own = ApplicationClosedVisibility::query()
            ->where('user_id', $user->id)
            ->whereIn('application_id', $applications->pluck('id'))
            ->get()
            ->keyBy('application_id');

        $applications->getCollection()->each(
            fn (Application $application) => $application->setAttribute('visible_until', $application->closedVisibleUntil($own->get($application->id))),
        );

        return $applications;
    }

    /**
     * @return LengthAwarePaginator<int, Application>
     */
    #[Computed]
    public function archive(): LengthAwarePaginator
    {
        return $this->scopedQuery()
            ->finished()
            ->with(['student.user', 'student.program', 'category'])
            ->when($this->search !== '', function (Builder $query) {
                $term = '%'.$this->search.'%';

                $query->where(fn (Builder $query) => $query
                    ->where('application_no', 'like', $term)
                    ->orWhere('subject', 'like', $term)
                    ->orWhereHas('student.user', fn (Builder $query) => $query->where('name', 'like', $term))
                    ->orWhereHas('student', fn (Builder $query) => $query->whereRegistrationNoMatches($this->search)));
            })
            ->when(ApplicationStatus::tryFrom($this->status)?->isFinished(), fn (Builder $query) => $query->where('status', $this->status))
            ->when($this->category_id !== '', fn (Builder $query) => $query->where('category_id', $this->category_id))
            ->when($this->date_from !== '', fn (Builder $query) => $query->whereDate('finished_at', '>=', $this->date_from))
            ->when($this->date_to !== '', fn (Builder $query) => $query->whereDate('finished_at', '<=', $this->date_to))
            ->orderByDesc('finished_at')
            ->orderByDesc('id')
            ->paginate(15);
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function statuses(): array
    {
        return collect(ApplicationStatus::finished())
            ->mapWithKeys(fn (ApplicationStatus $status) => [$status->value => Str::headline($status->value)])
            ->all();
    }

    /**
     * @return Collection<int, ApplicationCategory>
     */
    #[Computed]
    public function categories(): Collection
    {
        return ApplicationCategory::query()
            ->whereIn('id', $this->scopedQuery()->finished()->select('category_id'))
            ->orderBy('sort_order')
            ->get();
    }

    /**
     * @return list<ClosedVisibilityPeriod>
     */
    #[Computed]
    public function periods(): array
    {
        return ClosedVisibilityPeriod::cases();
    }

    #[Computed]
    public function hasActiveFilters(): bool
    {
        return $this->search !== '' || $this->status !== '' || $this->category_id !== '' || $this->date_from !== '' || $this->date_to !== '';
    }

    public function routePrefix(): string
    {
        $role = Auth::user()->staffRole();

        return $role === RoleName::AdminOfficer ? 'admin.' : $role->value.'.';
    }

    #[Computed]
    public function pendingApplication(): ?Application
    {
        return $this->pendingApplicationId === null ? null : $this->scopedQuery()->where('ulid', $this->pendingApplicationId)->first();
    }

    public function render(): View
    {
        return view('livewire.staff.closed.index');
    }
}
