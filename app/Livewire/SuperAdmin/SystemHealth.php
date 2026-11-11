<?php

namespace App\Livewire\SuperAdmin;

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use App\Models\SystemAlert;
use App\Support\Monitoring\Alerts;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Every system alert for the Super Admin: open and resolved tabs, severity
 * and type filters, and a "Mark resolved" action on open ones.
 */
#[Title('System health')]
class SystemHealth extends Component
{
    use WithPagination;

    /**
     * The type filter: group name => label.
     */
    public const GROUPS = [
        'errors' => 'Errors',
        'emails' => 'Emails',
        'security' => 'Security',
        'gmail' => 'Gmail',
        'scheduler' => 'Scheduler',
        'backup' => 'Backup',
        'csp' => 'CSP',
        'insights' => 'Insights',
    ];

    #[Url]
    public string $tab = 'open';

    #[Url]
    public string $severity = '';

    #[Url]
    public string $group = '';

    public function mount(): void
    {
        $this->authorize('viewAny', SystemAlert::class);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['tab', 'severity', 'group'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset(['severity', 'group']);
        $this->resetPage();
    }

    public function resolve(string $alertId): void
    {
        $alert = SystemAlert::query()->where('ulid', $alertId)->firstOrFail();

        $this->authorize('update', $alert);

        Alerts::resolveManually($alert);
        unset($this->alerts, $this->openCount, $this->resolvedCount);

        Flux::toast(
            text: __('Alert marked as resolved.'),
            duration: 8000,
            variant: 'success',
            action: ['label' => __('Undo'), 'event' => 'undo-alert-resolve', 'params' => ['id' => $alert->ulid]],
        );
    }

    public function reopen(string $alertId): void
    {
        $alert = SystemAlert::query()->where('ulid', $alertId)->firstOrFail();

        $this->authorize('update', $alert);

        Alerts::reopenManually($alert);
        unset($this->alerts, $this->openCount, $this->resolvedCount);
    }

    /**
     * @return Builder<SystemAlert>
     */
    private function filtered(): Builder
    {
        $types = [];

        foreach (AlertType::cases() as $type) {
            if ($this->group !== '' && $type->group() === $this->group) {
                $types[] = $type->value;
            }
        }

        return SystemAlert::query()
            ->when(AlertSeverity::tryFrom($this->severity) !== null, fn (Builder $query) => $query->where('severity', $this->severity))
            ->when(array_key_exists($this->group, self::GROUPS), fn (Builder $query) => $query->whereIn('type', $types));
    }

    /**
     * @return LengthAwarePaginator<int, SystemAlert>
     */
    #[Computed]
    public function alerts(): LengthAwarePaginator
    {
        $query = $this->filtered()->with('resolver:id,name');

        if ($this->tab === 'resolved') {
            return $query->whereNotNull('resolved_at')->latest('resolved_at')->paginate(20);
        }

        return $query->whereNull('resolved_at')
            ->orderByRaw('severity = ? desc', [AlertSeverity::Critical->value])
            ->latest('last_seen_at')
            ->paginate(20);
    }

    #[Computed]
    public function openCount(): int
    {
        return SystemAlert::query()->unresolved()->count();
    }

    #[Computed]
    public function resolvedCount(): int
    {
        return SystemAlert::query()->whereNotNull('resolved_at')->count();
    }

    public function render(): View
    {
        return view('livewire.super-admin.system-health');
    }
}
