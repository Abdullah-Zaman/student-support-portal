<x-layouts::admin :title="__('Admin Dashboard')">
    <div class="flex flex-col gap-6 py-7">
        <x-dashboard-banner :support="$needsAttentionTotal > 0 ? trans_choice('{1} :count application needs your attention.|[2,*] :count applications need your attention.', $needsAttentionTotal) : null" :tiles="[
            ['href' => route('admin.applications.index', ['status' => 'submitted']), 'label' => __('New'), 'value' => $stats['new'], 'main' => true],
            ['href' => route('admin.applications.index', ['priority' => 'urgent']), 'label' => __('Urgent'), 'value' => $stats['urgent']],
            ['href' => route('admin.applications.index', ['status' => 'under_review']), 'label' => __('Under review'), 'value' => $stats['under_review']],
            ['href' => route('admin.applications.index', ['status' => 'info_required']), 'label' => __('Waiting on student'), 'value' => $stats['waiting_on_student']],
            ['href' => route('admin.applications.index', ['status' => 'in_progress']), 'label' => __('In progress'), 'value' => $stats['in_progress']],
        ]" />

        <x-insights.card />

        <x-latest-announcements :announcements="$latestAnnouncements" :href="route('admin.announcements.index')" />

        <div class="flex flex-wrap items-start gap-6">
            <x-panel :title="__('Open applications')" class="min-w-0 flex-[999_1_640px]">
                <x-slot:actions>
                    <div role="group" aria-label="{{ __('Filter by status') }}" class="flex flex-wrap gap-1.5">
                        <flux:link :href="route('admin.applications.index')" class="min-h-9 rounded-full border border-plum bg-plum px-3.5 py-1.5 text-[13px] font-semibold text-white no-underline" wire:navigate>{{ __('All open') }}</flux:link>
                        <flux:link :href="route('admin.applications.index', ['status' => 'submitted'])" class="min-h-9 rounded-full border border-border-input bg-white px-3.5 py-1.5 text-[13px] font-semibold text-ink-soft no-underline" wire:navigate>{{ __('New') }}</flux:link>
                        <flux:link :href="route('admin.applications.index', ['priority' => 'urgent'])" class="min-h-9 rounded-full border border-border-input bg-white px-3.5 py-1.5 text-[13px] font-semibold text-ink-soft no-underline" wire:navigate>{{ __('Urgent') }}</flux:link>
                        <flux:link :href="route('admin.applications.index', ['status' => 'info_required'])" class="min-h-9 rounded-full border border-border-input bg-white px-3.5 py-1.5 text-[13px] font-semibold text-ink-soft no-underline" wire:navigate>{{ __('Waiting on student') }}</flux:link>
                    </div>
                </x-slot:actions>

                <div>
                    <table class="w-full table-fixed border-collapse text-sm">
                        <colgroup>
                            <col class="w-[27%]">
                            <col class="w-[27%]">
                            <col class="w-[11%]">
                            <col class="w-[14%]">
                            <col class="w-[11%]">
                            <col class="w-[10%]">
                        </colgroup>
                        <thead>
                            <tr class="bg-[#FAF8F9] text-left text-xs tracking-[0.06em] text-subtle uppercase">
                                <th class="px-[22px] py-3 font-semibold">{{ __('Application') }}</th>
                                <th class="px-3 py-3 font-semibold">{{ __('Student') }}</th>
                                <th class="px-3 py-3 font-semibold">{{ __('Priority') }}</th>
                                <th class="px-3 py-3 font-semibold">{{ __('Status') }}</th>
                                <th class="px-3 py-3 font-semibold">{{ __('Updated') }}</th>
                                <th class="px-[22px] py-3 font-semibold"><span class="sr-only">{{ __('Action') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($openApplications as $application)
                                @php
                                    $priorApplications = $application->student->applications_count - 1;
                                    $shortRegistrationNo = implode('-', array_slice(explode('-', $application->student->registration_no), -2));
                                    $historyLabel = $priorApplications > 0 ? __(':count earlier', ['count' => $priorApplications]) : __('First application');
                                @endphp
                                <tr class="border-t border-border-soft transition-colors hover:bg-[#FAF8F9]">
                                    <td class="px-[22px] py-3.5">
                                        <div class="flex min-w-0 flex-col gap-0.5">
                                            <span class="truncate font-semibold text-ink" title="{{ $application->subject }}">{{ $application->subject }}</span>
                                            <span class="truncate text-[13px] text-subtle tabular-nums" title="{{ $application->application_no }} &middot; {{ $application->category->name }}">{{ $application->application_no }} &middot; {{ $application->category->name }}</span>
                                        </div>
                                    </td>
                                    <td class="px-3 py-3.5">
                                        <div class="flex min-w-0 flex-col gap-0.5">
                                            <span class="truncate font-medium text-ink" title="{{ $application->student->user->name }}">{{ $application->student->user->name }}</span>
                                            <span class="truncate text-[13px] text-subtle tabular-nums" title="{{ $application->student->registration_no }}">{{ $shortRegistrationNo }} &middot; {{ __('Sem. :n', ['n' => $application->semester_at_submission]) }} &middot; {{ $historyLabel }}</span>
                                        </div>
                                    </td>
                                    <td class="px-3 py-3.5"><x-priority-badge :priority="$application->priority" /></td>
                                    <td class="px-3 py-3.5"><x-status-badge :status="$application->status" /></td>
                                    <td class="px-3 py-3.5 whitespace-nowrap text-ink-soft">{{ $application->updated_at->diffForHumans() }}</td>
                                    <td class="px-[22px] py-3.5 text-right">
                                        <a href="{{ route('admin.applications.show', $application) }}" class="inline-flex min-h-9 items-center rounded-lg border border-border-input px-3.5 text-[13px] font-semibold text-plum-dark no-underline">{{ __('Open') }}</a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-[22px] py-8 text-center text-sm text-subtle">{{ __('No open applications.') }}</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="flex items-center justify-between border-t border-border-soft px-[22px] py-3.5 text-[13px] text-subtle">
                    <span>{{ __('Showing :shown of :total open applications', ['shown' => $openApplications->count(), 'total' => $openTotal]) }}</span>
                    <flux:link :href="route('admin.applications.index')" class="font-semibold" wire:navigate>{{ __('View all applications') }}</flux:link>
                </div>
            </x-panel>

            <aside class="flex min-w-0 flex-1 basis-72 flex-col gap-6">
                <x-panel :title="__('Needs attention')">
                    @forelse ($needsAttention as $application)
                        @php
                            $hasNewResponse = $application->unreadStudentResponses->isNotEmpty();
                            $isUrgent = $application->priority->value === 'urgent';
                            $daysSinceUpdate = (int) floor($application->updated_at->diffInDays(now()));
                            [$badgeBackground, $badgeText] = match (true) {
                                $daysSinceUpdate >= 14 => ['#FDE8E6', '#8A1C14'],
                                $daysSinceUpdate >= 7 => ['#FFE9D5', '#8A3A00'],
                                default => ['#FFF3CC', '#6B4500'],
                            };
                            $reasonColor = $hasNewResponse ? '#1D4F8A' : ($isUrgent ? '#8A1C14' : '#7A4A00');
                            $reason = match (true) {
                                $hasNewResponse => __('New response'),
                                $isUrgent => __('Urgent'),
                                default => __('No update for :days days', ['days' => $daysSinceUpdate]),
                            };
                        @endphp
                        <a href="{{ route('admin.applications.show', $application) }}" class="flex items-center gap-3 border-t border-border-soft px-[22px] py-3.5 no-underline first:border-t-0">
                            <span class="flex size-12 shrink-0 flex-col items-center justify-center rounded-lg leading-none" style="background-color: {{ $badgeBackground }}; color: {{ $badgeText }}">
                                <span class="text-lg font-bold tabular-nums">{{ $daysSinceUpdate }}</span>
                                <span class="mt-0.5 text-[10px] font-semibold tracking-wide uppercase">{{ __('Days') }}</span>
                            </span>
                            <span class="flex min-w-0 flex-col gap-1">
                                <span class="truncate text-sm font-semibold text-ink">{{ $application->application_no }} &middot; {{ $application->category->name }}</span>
                                <span class="text-[13px] font-medium" style="color: {{ $reasonColor }}">{{ $reason }}</span>
                            </span>
                        </a>
                    @empty
                        <x-empty-note>{{ __('Nothing needs attention right now.') }}</x-empty-note>
                    @endforelse
                </x-panel>

                <x-panel :title="__('Recent activity')">
                    @forelse ($recentActivity as $event)
                        @php
                            [$eventIcon, $eventColor] = match ($event->event_type->value) {
                                'submitted' => ['inbox-arrow-down', 'text-[#1D4F8A] bg-[#E6EFFA]'],
                                'resolved' => ['check-circle', 'text-[#1B6B3A] bg-[#E3F4EA]'],
                                'closed' => ['lock-closed', 'text-[#3B3339] bg-[#ECE8EA]'],
                                'rejected' => ['x-circle', 'text-[#8A1C14] bg-[#FDE8E6]'],
                                'forwarded' => ['arrow-uturn-right', 'text-[#5B3A82] bg-[#EFE7F8]'],
                                'reopened' => ['arrow-path', 'text-[#8A1C14] bg-[#FDE8E6]'],
                                'message_sent', 'info_requested', 'document_requested', 'student_responded' => ['chat-bubble-left-ellipsis', 'text-[#1D4F8A] bg-[#E6EFFA]'],
                                'attachment_uploaded' => ['paper-clip', 'text-[#3B3339] bg-[#ECE8EA]'],
                                default => ['arrow-path-rounded-square', 'text-[#6B4500] bg-[#FFF3CC]'],
                            };
                        @endphp
                        <div class="relative flex gap-3 px-[22px] py-3.5">
                            @unless ($loop->last)
                                <span class="absolute top-[42px] bottom-0 left-[35px] w-px bg-border-soft" aria-hidden="true"></span>
                            @endunless
                            <span class="relative flex size-7 shrink-0 items-center justify-center rounded-full {{ $eventColor }}">
                                <flux:icon :name="$eventIcon" variant="mini" class="size-4" />
                            </span>
                            <div class="flex min-w-0 flex-col gap-0.5">
                                <span class="text-sm leading-relaxed text-ink-soft">{{ $event->description() }}</span>
                                <span class="text-[13px] text-subtle">{{ $event->created_at->diffForHumans() }}</span>
                            </div>
                        </div>
                    @empty
                        <x-empty-note>{{ __('No recent activity.') }}</x-empty-note>
                    @endforelse
                </x-panel>
            </aside>
        </div>
    </div>
    <livewire:support.reply-popup />
</x-layouts::admin>
