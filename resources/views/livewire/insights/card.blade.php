<x-panel :title="__('Insights this semester')" data-test="insights-card">
    <x-slot:actions>
        <span class="flex items-center gap-3">
            <span class="text-[13px] text-subtle" data-test="insights-card-updated">{{ __('Last updated :time', ['time' => \Carbon\CarbonImmutable::parse($this->numbers['generated_at'])->format('H:i')]) }}</span>
            <button type="button" wire:click="$refresh" class="text-sm font-semibold text-plum-link" data-test="insights-card-refresh">{{ __('Refresh') }}</button>
            <flux:link :href="$this->insightsUrl()" class="text-sm font-semibold" wire:navigate data-test="insights-card-link">{{ __('View insights') }} &rarr;</flux:link>
        </span>
    </x-slot:actions>

    <dl class="m-0 grid grid-cols-1 gap-4 px-6 py-5 sm:grid-cols-3">
        <div class="flex flex-col gap-1">
            <dt class="text-sm text-muted">{{ __('Pending with staff') }}</dt>
            <dd class="m-0 text-[28px] leading-none font-bold text-[#B42318] tabular-nums" data-test="insights-card-pending">{{ number_format($this->numbers['pending']) }}</dd>
        </div>
        <div class="flex flex-col gap-1">
            <dt class="text-sm text-muted">{{ __('Average resolution') }}</dt>
            <dd class="m-0 text-[28px] leading-none font-bold text-ink tabular-nums" data-test="insights-card-average">{{ \App\Support\Insights::formatDuration($this->numbers['average_seconds']) }}</dd>
        </div>
        <div class="flex flex-col gap-1">
            <dt class="text-sm text-muted">{{ __('Submitted this week') }}</dt>
            <dd class="m-0 text-[28px] leading-none font-bold text-ink tabular-nums" data-test="insights-card-week">{{ number_format($this->numbers['this_week']) }}</dd>
        </div>
    </dl>
</x-panel>
