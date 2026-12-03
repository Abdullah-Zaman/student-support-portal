<?php

namespace App\Livewire;

use App\Livewire\Student\TimetableExplorer;
use App\Models\TimetableClass;
use App\Models\TimetableShareLink;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * The student timetable explorer for a department's public share link. The
 * locked token is re-checked on every request, so deactivating or replacing
 * the link takes effect at once. It never reads the signed-in user.
 */
class PublicTimetableExplorer extends TimetableExplorer
{
    #[Locked]
    public string $token = '';

    public function mount(string $token = ''): void
    {
        $this->token = $token;
        $this->activeLink();
    }

    public function hydrate(): void
    {
        $this->activeLink();
    }

    private function activeLink(): TimetableShareLink
    {
        return TimetableShareLink::activeForToken($this->token)
            ?? throw new HttpResponseException(response()->view('public.not-found', [], 404));
    }

    protected function departmentId(): ?int
    {
        return $this->activeLink()->department_id;
    }

    /**
     * @return Collection<int, array{class: TimetableClass, daysAhead: int}>
     */
    #[Computed]
    public function upcoming(): Collection
    {
        return new Collection;
    }

    #[Computed]
    public function showsOwnClasses(): bool
    {
        return false;
    }

    #[Computed]
    public function offersMyTimetable(): bool
    {
        return false;
    }

    #[Computed]
    public function mySection(): ?string
    {
        return null;
    }

    public function myTimetable(): void
    {
        $this->display = 'section';
    }

    public function render(): View
    {
        return view('livewire.student.timetable-explorer')
            ->layout('components.public-layout', [
                'title' => __('Timetable'),
                'heading' => $this->activeLink()->department->name.' · '.__('Timetable'),
            ]);
    }
}
