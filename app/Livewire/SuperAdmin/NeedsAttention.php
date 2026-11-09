<?php

namespace App\Livewire\SuperAdmin;

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use App\Models\SystemAlert;
use App\Support\Monitoring\Alerts;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Lazy;
use Livewire\Component;

/**
 * The "Needs attention" section of the Super Admin dashboard. It loads after
 * the page, reads one small cached list (30 seconds) and renders nothing
 * when no alert is open.
 */
#[Lazy]
class NeedsAttention extends Component
{
    private const LIMIT = 15;

    public function boot(): void
    {
        $this->authorize('viewAny', SystemAlert::class);
    }

    public function placeholder(): string
    {
        return '<div></div>';
    }

    /**
     * @return array{rows: list<array{id: string, type: string, label: string, critical: bool, summary: string, occurrences: int, last_seen: string, href: string|null}>, total: int, critical: int, generated_at: string}
     */
    #[Computed]
    public function alerts(): array
    {
        return Cache::remember(Alerts::DASHBOARD_CACHE_KEY, 30, function (): array {
            $open = SystemAlert::query()->unresolved();
            $total = (clone $open)->count();
            $critical = (clone $open)->where('severity', AlertSeverity::Critical->value)->count();

            $found = (clone $open)
                ->orderByRaw('severity = ? desc', [AlertSeverity::Critical->value])
                ->latest('last_seen_at')
                ->limit(self::LIMIT)
                ->get()
                ->map(fn (SystemAlert $alert): array => [
                    'id' => $alert->ulid,
                    'type' => $alert->type->value,
                    'label' => $alert->type->label(),
                    'critical' => $alert->isCritical(),
                    'summary' => $alert->summary,
                    'occurrences' => $alert->occurrences,
                    'last_seen' => $alert->last_seen_at->toIso8601String(),
                    'href' => $this->linkFor($alert->type),
                ])
                ->all();
            $rows = array_values($found);

            return ['rows' => $rows, 'total' => $total, 'critical' => $critical, 'generated_at' => now()->toIso8601String()];
        });
    }

    public function refresh(): void
    {
        Cache::forget(Alerts::DASHBOARD_CACHE_KEY);
        unset($this->alerts);
    }

    public function resolve(string $alertId): void
    {
        $alert = SystemAlert::query()->where('ulid', $alertId)->firstOrFail();

        $this->authorize('update', $alert);

        Alerts::resolveManually($alert);
        unset($this->alerts);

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
        unset($this->alerts);
    }

    public function render(): View
    {
        return view('livewire.super-admin.needs-attention');
    }

    private function linkFor(AlertType $type): ?string
    {
        return match ($type) {
            AlertType::SupportOpen => route('super-admin.support.index'),
            AlertType::FailedLogins, AlertType::RepeatedForbidden, AlertType::RateLimited => route('super-admin.audit-log.index'),
            default => null,
        };
    }
}
