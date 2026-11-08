@can('view-insights')
    @php
        $viewer = auth()->user();
        $role = $viewer->staffRole();
        $numbers = \App\Support\InsightsReport::forUser($viewer, \App\Enums\InsightsRange::ThisSemester)->dashboardCard();
        $insightsUrl = route(($role === \App\Enums\RoleName::AdminOfficer ? 'admin' : $role->value).'.insights');
    @endphp

    <x-panel :title="__('Insights this semester')" data-test="insights-card">
        <x-slot:actions>
            <flux:link :href="$insightsUrl" class="text-sm font-semibold" wire:navigate data-test="insights-card-link">{{ __('View insights') }} &rarr;</flux:link>
        </x-slot:actions>

        <dl class="m-0 grid grid-cols-1 gap-4 px-6 py-5 sm:grid-cols-3">
            <div class="flex flex-col gap-1">
                <dt class="text-sm text-muted">{{ __('Pending with staff') }}</dt>
                <dd class="m-0 text-[28px] leading-none font-bold text-[#B42318] tabular-nums" data-test="insights-card-pending">{{ number_format($numbers['pending']) }}</dd>
            </div>
            <div class="flex flex-col gap-1">
                <dt class="text-sm text-muted">{{ __('Average resolution') }}</dt>
                <dd class="m-0 text-[28px] leading-none font-bold text-ink tabular-nums" data-test="insights-card-average">{{ \App\Support\Insights::formatDuration($numbers['average_seconds']) }}</dd>
            </div>
            <div class="flex flex-col gap-1">
                <dt class="text-sm text-muted">{{ __('Submitted this week') }}</dt>
                <dd class="m-0 text-[28px] leading-none font-bold text-ink tabular-nums" data-test="insights-card-week">{{ number_format($numbers['this_week']) }}</dd>
            </div>
        </dl>
    </x-panel>
@endcan
