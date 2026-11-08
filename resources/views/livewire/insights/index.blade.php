@php
    use App\Support\Insights;

    $report = $this->report;
    $summary = $report['summary'];
    $previous = $report['previous'];
    $submittedChange = Insights::percentChange($summary['submitted'], $previous['submitted'] ?? null);
    $resolvedShare = $summary['submitted'] > 0 ? (int) round($summary['resolved'] / $summary['submitted'] * 100) : 0;

    $statusBars = [
        'submitted' => 'bg-[#9A949A]',
        'under_review' => 'bg-[#3B7DD8]',
        'info_required' => 'bg-[#B9B3B8]',
        'in_progress' => 'bg-[#7A5AB5]',
        'resolved' => 'bg-[#2F9E5B]',
        'closed' => 'bg-[#4A4549]',
        'rejected' => 'bg-[#D64541]',
    ];
    $statusRows = collect($report['by_status'])->map(fn ($row) => $row + ['bar' => $statusBars[$row['key']]])->all();
@endphp

<div class="flex flex-col gap-6 py-7" data-test="insights-page">
    <x-page-header :title="__('Insights')" :subtitle="__(':scope · counts only, no student details', ['scope' => $report['scope']])">
        <x-slot:actions>
            <div class="flex flex-wrap gap-2" role="group" aria-label="{{ __('Period') }}">
                @foreach ($ranges as $option)
                    <button
                        type="button"
                        wire:click="setRange('{{ $option->value }}')"
                        aria-pressed="{{ $option === $selected ? 'true' : 'false' }}"
                        data-test="insights-range-{{ $option->value }}"
                        @class([
                            'rounded-full border px-4 py-1.5 text-sm font-semibold transition',
                            'border-plum bg-plum text-white' => $option === $selected,
                            'border-border-input bg-white text-ink-soft hover:border-plum hover:text-plum-link' => $option !== $selected,
                        ])
                    >{{ __($option->label()) }}</button>
                @endforeach
            </div>
        </x-slot:actions>
    </x-page-header>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" wire:loading.class="opacity-60">
        <x-card>
            <p class="m-0 text-sm font-medium text-muted">{{ __('Submitted') }}</p>
            <p class="m-0 mt-2 text-[32px] leading-none font-bold text-ink tabular-nums" data-test="kpi-submitted">{{ number_format($summary['submitted']) }}</p>
            <p class="m-0 mt-2 text-[13px] text-subtle">
                @if ($submittedChange === null)
                    {{ $previous === null ? __('All time') : __('No applications in the last period') }}
                @else
                    {{ ($submittedChange >= 0 ? '+' : '').$submittedChange }}% {{ __('vs last period') }}
                @endif
            </p>
        </x-card>

        <x-card>
            <p class="m-0 text-sm font-medium text-muted">{{ __('Pending with staff') }}</p>
            <p class="m-0 mt-2 text-[32px] leading-none font-bold text-[#B42318] tabular-nums" data-test="kpi-pending">{{ number_format($summary['pending']) }}</p>
            <p class="m-0 mt-2 text-[13px] text-subtle">{{ __('plus :count waiting on student', ['count' => number_format($summary['waiting'])]) }}</p>
        </x-card>

        <x-card>
            <p class="m-0 text-sm font-medium text-muted">{{ __('Average resolution') }}</p>
            <p class="m-0 mt-2 text-[32px] leading-none font-bold text-ink tabular-nums" data-test="kpi-average">{{ Insights::formatDuration($summary['average_seconds']) }}</p>
            <p class="m-0 mt-2 text-[13px] text-subtle">
                @if ($previous === null)
                    {{ __('All time') }}
                @else
                    {{ __('Last period: :time', ['time' => Insights::formatDuration($previous['average_seconds'])]) }}
                @endif
            </p>
        </x-card>

        <x-card>
            <p class="m-0 text-sm font-medium text-muted">{{ __('Resolved') }}</p>
            <p class="m-0 mt-2 text-[32px] leading-none font-bold text-[#1F6A3A] tabular-nums" data-test="kpi-resolved">{{ number_format($summary['resolved']) }}</p>
            <p class="m-0 mt-2 text-[13px] text-subtle">{{ __(':percent% of submitted', ['percent' => $resolvedShare]) }}</p>
        </x-card>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <x-panel :title="__('By category')">
            <x-insights.bars :rows="$report['by_category']" bar="bg-plum" />
        </x-panel>

        <x-panel :title="__('By status')">
            <x-insights.bars :rows="$statusRows" />
        </x-panel>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <x-panel :title="__('Where pending applications sit')">
            <x-insights.bars :rows="$report['pending_by_stage']['stages']" bar="bg-[#E08A1E]" />
            <div class="mx-6 border-t border-dashed border-border-input"></div>
            <x-insights.bars :rows="[['label' => 'Waiting on student', 'count' => $report['pending_by_stage']['waiting']]]" bar="bg-[#B9B3B8]" class="pt-4" />
        </x-panel>

        <x-panel :title="__('Weekly trend')">
            <x-insights.trend :weeks="$report['weekly']" />
        </x-panel>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <x-panel :title="__('By program')">
            <x-insights.bars :rows="$report['by_program']" bar="bg-plum" />
        </x-panel>

        <x-panel :title="__('By batch')">
            <x-insights.bars :rows="$report['by_batch']" bar="bg-plum" />
        </x-panel>
    </div>
</div>
