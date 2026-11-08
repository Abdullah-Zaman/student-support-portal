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

    <div class="-mt-3 flex flex-wrap items-center gap-x-4 gap-y-2">
        @if ($this->isPreview())
            <flux:select wire:model.live="scope" class="max-w-xs" aria-label="{{ __('Department or faculty') }}" data-test="insights-scope">
                @foreach ($this->scopeOptions as $value => $label)
                    <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
            <span class="text-[13px] font-semibold text-[#7A4A00]">{{ __('Preview only. Counts, no student details.') }}</span>
        @endif
        <span class="text-[13px] text-subtle" data-test="insights-updated">{{ __('Last updated :time', ['time' => \Carbon\CarbonImmutable::parse($report['generated_at'])->format('H:i')]) }}</span>
        <button type="button" wire:click="$refresh" class="text-sm font-semibold text-plum-link" data-test="insights-refresh">{{ __('Refresh') }}</button>
    </div>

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

    @if ($report['is_faculty'])
        @php
            $departments = $report['departments'];
            $maxSubmitted = max(1, collect($departments)->max('submitted') ?? 0);
            $averages = collect($departments)->pluck('average_seconds')->filter(fn ($seconds) => $seconds !== null);
            $fastest = $averages->count() > 1 ? $averages->min() : null;
            $slowest = $averages->count() > 1 ? $averages->max() : null;
            $stageColors = ['admin_officer' => '#E08A1E', 'hod' => '#7A5AB5', 'dean' => '#3B7DD8', 'registrar_offices' => '#2F9E9E'];
        @endphp

        <x-panel :title="__('Department comparison')" data-test="department-comparison">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] border-collapse text-sm">
                    <thead>
                        <tr class="text-start text-[13px] text-subtle">
                            <th scope="col" class="px-6 py-3 text-start font-semibold">{{ __('Department') }}</th>
                            <th scope="col" class="px-3 py-3 text-start font-semibold">{{ __('Submitted') }}</th>
                            <th scope="col" class="px-3 py-3 text-end font-semibold">{{ __('Pending with staff') }}</th>
                            <th scope="col" class="px-3 py-3 text-start font-semibold">{{ __('Average resolution') }}</th>
                            <th scope="col" class="px-6 py-3 text-end font-semibold">{{ __('Resolved') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($departments as $department)
                            <tr class="border-t border-border-soft" data-test="department-row">
                                <th scope="row" class="px-6 py-3.5 text-start font-semibold text-ink">{{ $department['name'] }}</th>
                                <td class="px-3 py-3.5">
                                    <span class="flex items-center gap-3">
                                        <span class="h-2.5 w-28 overflow-hidden rounded-full bg-[#F3EFF2]">
                                            <span class="block h-full rounded-full bg-plum" style="width: {{ $department['submitted'] > 0 ? max(2, round($department['submitted'] / $maxSubmitted * 100)) : 0 }}%"></span>
                                        </span>
                                        <span class="font-semibold text-ink tabular-nums">{{ number_format($department['submitted']) }}</span>
                                    </span>
                                </td>
                                <td class="px-3 py-3.5 text-end font-semibold text-[#B42318] tabular-nums">
                                    {{ number_format($department['pending']) }}
                                    <span class="block text-[12px] font-normal text-subtle">{{ __('+:count waiting on student', ['count' => number_format($department['waiting'])]) }}</span>
                                </td>
                                <td class="px-3 py-3.5 text-ink-soft">
                                    <span class="inline-flex items-center gap-2">
                                        <span class="tabular-nums">{{ Insights::formatDuration($department['average_seconds']) }}</span>
                                        @if ($fastest !== null && $department['average_seconds'] === $fastest)
                                            <span class="rounded-full bg-[#E2F3E8] px-2 py-0.5 text-[12px] font-semibold text-[#1F6A3A]">{{ __('Fastest') }}</span>
                                        @elseif ($slowest !== null && $department['average_seconds'] === $slowest)
                                            <span class="rounded-full bg-[#FFF1D6] px-2 py-0.5 text-[12px] font-semibold text-[#7A4A00]">{{ __('Slowest') }}</span>
                                        @endif
                                    </span>
                                </td>
                                <td class="px-6 py-3.5 text-end font-semibold text-ink tabular-nums">
                                    {{ $department['submitted'] > 0 ? (int) round($department['resolved'] / $department['submitted'] * 100) : 0 }}%
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-panel>

        <div class="grid gap-6 lg:grid-cols-2">
            <x-panel :title="__('Top categories')">
                <x-insights.bars :rows="$report['by_category']" bar="bg-plum" />
            </x-panel>

            <x-panel :title="__('By status')">
                <x-insights.bars :rows="$statusRows" />
            </x-panel>
        </div>

        <x-panel :title="__('Pending with staff, by stage')" data-test="department-stages">
            <div class="flex flex-col gap-4 px-6 py-5">
                <ul class="m-0 flex list-none flex-wrap gap-x-5 gap-y-2 p-0 text-[13px] text-ink-soft">
                    @foreach (\App\Support\InsightsReport::STAGES as $key => $label)
                        <li class="flex items-center gap-2"><span class="size-3 rounded-sm" style="background: {{ $stageColors[$key] }}"></span>{{ __($label) }}</li>
                    @endforeach
                </ul>

                @foreach ($report['department_stages'] as $row)
                    @php($total = array_sum($row['stages']))
                    <div class="grid grid-cols-[minmax(0,9rem)_1fr_auto] items-center gap-3 sm:grid-cols-[minmax(0,12rem)_1fr_auto]">
                        <span class="truncate text-sm text-ink-soft">{{ $row['name'] }}</span>
                        <span class="flex h-3.5 overflow-hidden rounded-full bg-[#F3EFF2]" role="img" aria-label="{{ $row['name'] }}: {{ collect($row['stages'])->map(fn ($count, $key) => __(\App\Support\InsightsReport::STAGES[$key]).' '.$count)->implode(', ') }}">
                            @foreach ($row['stages'] as $key => $count)
                                @if ($count > 0)
                                    <span class="block h-full" style="width: {{ round($count / $total * 100, 1) }}%; background: {{ $stageColors[$key] }}" title="{{ __(\App\Support\InsightsReport::STAGES[$key]) }}: {{ $count }}"></span>
                                @endif
                            @endforeach
                        </span>
                        <span class="min-w-8 text-end text-sm font-semibold text-ink tabular-nums">{{ number_format($total) }}</span>
                    </div>
                @endforeach

                <p class="m-0 border-t border-dashed border-border-input pt-3 text-[13px] text-subtle">{{ __(':count more are waiting on the student and are not counted above.', ['count' => number_format($report['pending_by_stage']['waiting'])]) }}</p>
            </div>
        </x-panel>
    @else
        <div class="grid gap-6 lg:grid-cols-2">
            <x-panel :title="__('By category')">
                <x-insights.bars :rows="$report['by_category']" bar="bg-plum" />
            </x-panel>

            <x-panel :title="__('By status')">
                <x-insights.bars :rows="$statusRows" />
            </x-panel>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-2">
        @unless ($report['is_faculty'])
            <x-panel :title="__('Where pending applications sit')">
                <x-insights.bars :rows="$report['pending_by_stage']['stages']" bar="bg-[#E08A1E]" />
                <div class="mx-6 border-t border-dashed border-border-input"></div>
                <x-insights.bars :rows="[['label' => 'Waiting on student', 'count' => $report['pending_by_stage']['waiting']]]" bar="bg-[#B9B3B8]" class="pt-4" />
            </x-panel>
        @endunless

        <x-panel :title="__('Weekly trend')" @class(['lg:col-span-2' => $report['is_faculty']])>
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
