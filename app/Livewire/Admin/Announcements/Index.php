<?php

namespace App\Livewire\Admin\Announcements;

use App\Concerns\AnnouncementValidationRules;
use App\Enums\RoleName;
use App\Jobs\SendAnnouncementNotifications;
use App\Livewire\Attributes\IgnoreRepeatedSubmit;
use App\Livewire\Concerns\HasSubmitToken;
use App\Models\Announcement;
use App\Models\AnnouncementAcknowledgement;
use App\Models\Department;
use App\Models\Scopes\AdminDepartmentScope;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Title('Announcements')]
class Index extends Component
{
    use AnnouncementValidationRules, HasSubmitToken, WithFileUploads;

    public ?string $editing_id = null;

    public string $title = '';

    public string $body = '';

    public mixed $image = null;

    public mixed $attachment = null;

    public string $publish_at = '';

    public string $expires_at = '';

    public bool $is_active = true;

    public bool $requires_acknowledgement = false;

    public string $survey_url = '';

    public bool $is_event = false;

    public string $event_date = '';

    public string $event_start_time = '';

    public string $event_end_time = '';

    public string $event_venue = '';

    public ?string $viewing_id = null;

    #[Url(as: 'open')]
    public ?string $detail_id = null;

    public string $department_id = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Announcement::class);

        if ($this->detail_id !== null) {
            $this->js("\$flux.modal('announcement-details').show()");
        }
    }

    /**
     * The read-only announcement opened from the list or a dashboard
     * card. The Super Admin can also open a deleted one.
     */
    #[Computed]
    public function detail(): ?Announcement
    {
        if ($this->detail_id === null) {
            return null;
        }

        $announcement = Announcement::withoutGlobalScope(AdminDepartmentScope::class)
            ->when($this->isSuperAdmin(), fn ($query) => $query->withTrashed())
            ->with(['creator.roles', 'department'])
            ->where('ulid', $this->detail_id)->first();

        if ($announcement !== null) {
            $this->authorize('view', $announcement);
        }

        return $announcement;
    }

    public function showDetails(string $id): void
    {
        $this->detail_id = $id;
        unset($this->detail);

        $this->modal('announcement-details')->show();
    }

    #[Computed]
    public function isSuperAdmin(): bool
    {
        return Auth::user()->hasRole(RoleName::SuperAdmin->value);
    }

    #[Computed]
    public function isDean(): bool
    {
        return Auth::user()->hasRole(RoleName::Dean->value);
    }

    /**
     * Super Admin and Dean pick the department; everyone else posts to
     * their own.
     */
    #[Computed]
    public function canChooseDepartment(): bool
    {
        return $this->isSuperAdmin() || $this->isDean();
    }

    /**
     * @return Collection<int, Department>
     */
    #[Computed]
    public function departments(): Collection
    {
        return Department::query()
            ->when($this->isDean(), fn ($query) => $query->where('faculty_id', Auth::user()->faculty_id))
            ->orderBy('name')
            ->get();
    }

    /**
     * @return LengthAwarePaginator<int, Announcement>
     */
    #[Computed]
    public function announcements(): LengthAwarePaginator
    {
        return Announcement::query()
            ->when($this->isSuperAdmin(), fn ($query) => $query->withTrashed())
            ->with(['department', 'creator.roles', 'deleter'])
            ->withCount('acknowledgements')
            ->when($this->isDean(), fn ($query) => $query->whereIn('department_id', $this->departments()->modelKeys()))
            ->unless($this->canChooseDepartment(), fn ($query) => $query->where('department_id', Auth::user()->department_id))
            ->latest()
            ->paginate(15);
    }

    /**
     * Who acknowledged the announcement being viewed, newest first.
     * Staff only: students never reach this component.
     *
     * @return Collection<int, AnnouncementAcknowledgement>
     */
    #[Computed]
    public function acknowledgements(): Collection
    {
        if ($this->viewing_id === null) {
            return new Collection;
        }

        $announcement = $this->findAnnouncement($this->viewing_id);
        $this->authorize('update', $announcement);

        return $announcement->acknowledgements()->with('user.student')->latest('acknowledged_at')->get();
    }

    public function showAcknowledgements(string $id): void
    {
        $this->authorize('update', $this->findAnnouncement($id));

        $this->viewing_id = $id;
        unset($this->acknowledgements);

        $this->modal('announcement-acknowledgements')->show();
    }

    public function startCreate(): void
    {
        $this->authorize('create', Announcement::class);

        $this->reset(['editing_id', 'title', 'body', 'image', 'attachment', 'publish_at', 'expires_at', 'is_active', 'requires_acknowledgement', 'survey_url', 'department_id', 'is_event', 'event_date', 'event_start_time', 'event_end_time', 'event_venue']);
        $this->is_active = true;
        $this->resetValidation();

        $this->modal('announcement-form')->show();
    }

    public function startEdit(string $id): void
    {
        $announcement = $this->findAnnouncement($id);
        $this->authorize('update', $announcement);

        $this->editing_id = $announcement->ulid;
        $this->title = $announcement->title;
        $this->body = $announcement->body;
        $this->image = null;
        $this->attachment = null;
        $this->publish_at = $announcement->publish_at?->format('Y-m-d\TH:i') ?? '';
        $this->expires_at = $announcement->expires_at?->format('Y-m-d\TH:i') ?? '';
        $this->is_active = $announcement->is_active;
        $this->requires_acknowledgement = $announcement->requires_acknowledgement;
        $this->survey_url = $announcement->survey_url ?? '';
        $this->department_id = (string) $announcement->department_id;
        $this->is_event = $announcement->isEvent();
        $this->event_date = $announcement->event_date?->format('Y-m-d') ?? '';
        $this->event_start_time = $announcement->event_start_time ? substr($announcement->event_start_time, 0, 5) : '';
        $this->event_end_time = $announcement->event_end_time ? substr($announcement->event_end_time, 0, 5) : '';
        $this->event_venue = $announcement->event_venue ?? '';
        $this->resetValidation();

        $this->modal('announcement-form')->show();
    }

    #[IgnoreRepeatedSubmit]
    public function save(): void
    {
        $announcement = $this->editing_id ? $this->findAnnouncement($this->editing_id) : null;

        $this->authorize($announcement ? 'update' : 'create', $announcement ?? Announcement::class);

        $validated = $this->validate([
            'title' => $this->titleRules(),
            'body' => $this->bodyRules(),
            'image' => $this->imageRules(),
            'attachment' => $this->attachmentRules(),
            'publish_at' => $this->publishAtRules(),
            'expires_at' => $this->expiresAtRules($this->publish_at ?: null),
            'is_active' => ['boolean'],
            'is_event' => ['boolean'],
            'requires_acknowledgement' => ['boolean'],
            'survey_url' => $this->surveyUrlRules(),
            ...$this->eventRules($this->is_event),
            'department_id' => match (true) {
                $this->isSuperAdmin() => ['required', Rule::exists(Department::class, 'id')],
                $this->isDean() => ['required', Rule::in($this->departments()->modelKeys())],
                default => ['nullable'],
            },
        ], $this->announcementMessages());

        $attributes = [
            'title' => $validated['title'],
            'body' => $validated['body'],
            'publish_at' => $validated['publish_at'] ?: null,
            'expires_at' => $validated['expires_at'] ?: null,
            'is_active' => $validated['is_active'],
            'requires_acknowledgement' => $validated['requires_acknowledgement'],
            'survey_url' => $validated['survey_url'] ?: null,
            'event_date' => $this->is_event ? $validated['event_date'] : null,
            'event_start_time' => $this->is_event ? $validated['event_start_time'] : null,
            'event_end_time' => $this->is_event ? $validated['event_end_time'] : null,
            'event_venue' => $this->is_event ? $validated['event_venue'] : null,
        ];

        if ($this->canChooseDepartment()) {
            $attributes['department_id'] = $validated['department_id'];
        }

        $wasCreated = $announcement === null;

        if ($announcement === null) {
            $announcement = Announcement::create(array_merge($attributes, [
                'department_id' => $attributes['department_id'] ?? Auth::user()->department_id,
                'created_by' => Auth::id(),
            ]));
        } else {
            $announcement->update($attributes + ['edited_at' => now()]);
        }

        if ($this->image) {
            $announcement->update(['image_path' => $this->image->store('announcements/'.$announcement->id, 'local')]);
        }

        if ($this->attachment) {
            $announcement->update([
                'attachment_path' => $this->attachment->store('announcements/'.$announcement->id, 'local'),
                'attachment_original_name' => $this->attachment->getClientOriginalName(),
            ]);
        }

        if ($wasCreated) {
            $this->notifyStudents($announcement);
        }

        unset($this->announcements);
        $this->js("document.querySelector('dialog[data-modal=\"announcement-form\"]')?.close()");
        $this->dispatch('modal-close', name: 'announcement-form');
        Flux::toast(variant: 'success', text: ! $wasCreated ? __('Announcement updated.') : __('Announcement created.'));
    }

    public function toggleActive(string $id, bool $offerUndo = true): void
    {
        $announcement = $this->findAnnouncement($id);
        $this->authorize('update', $announcement);

        $announcement->update(['is_active' => ! $announcement->is_active]);

        unset($this->announcements);
        Flux::toast(
            text: $announcement->is_active ? __('Announcement activated.') : __('Announcement deactivated.'),
            duration: 8000,
            variant: 'success',
            action: $offerUndo ? ['label' => __('Undo'), 'event' => 'undo-announcement-toggle', 'params' => ['id' => $announcement->ulid]] : null,
        );
    }

    public function delete(string $id): void
    {
        $announcement = $this->findAnnouncement($id);
        $this->authorize('delete', $announcement);

        $announcement->update(['deleted_by' => Auth::id()]);
        $announcement->delete();

        unset($this->announcements);
        Flux::toast(variant: 'success', text: __('Announcement deleted.'));
    }

    /**
     * Bell notification for every active student of the department (the
     * email part follows the Student emails switch). A scheduled
     * announcement notifies when it goes live; an inactive one notifies
     * nobody.
     */
    private function notifyStudents(Announcement $announcement): void
    {
        if (! $announcement->is_active) {
            return;
        }

        $job = SendAnnouncementNotifications::dispatch($announcement->id);

        if ($announcement->publish_at?->isFuture()) {
            $job->delay($announcement->publish_at);
        }
    }

    /**
     * Loaded without the admin-department scope: an announcement from
     * another department must still resolve here, so the policy check
     * can deny it with a clean 403 instead of findOrFail's 404.
     */
    private function findAnnouncement(string $id): Announcement
    {
        return Announcement::withoutGlobalScope(AdminDepartmentScope::class)->where('ulid', $id)->firstOrFail();
    }

    public function render(): View
    {
        return view('livewire.admin.announcements.index');
    }
}
