@php
    $firstName = explode(' ', auth()->user()->name)[0];
    $greeting = \App\Support\Greeting::for();
    $student = auth()->user()->student;
    $supportingLine = collect([
        $student?->current_semester !== null ? __('Semester :n', ['n' => $student->current_semester]) : null,
        filled($student?->section) ? __('Section :section', ['section' => $student->section]) : null,
        $openRequestCount > 0 ? trans_choice('{1} :count request waiting for your response|[2,*] :count requests waiting for your response', $openRequestCount) : __('Nothing is waiting for your response'),
    ])->filter()->implode(' · ');
@endphp

<x-layouts::student :title="__('Student Dashboard')">
    <div class="flex flex-col gap-6 py-8">
        <x-page-header :title="__(':greeting, :name', ['greeting' => $greeting, 'name' => $firstName])" :subtitle="$supportingLine">
            <x-slot:actions>
                <flux:button :href="route('student.applications.create')" variant="primary" icon="plus" wire:navigate>
                    {{ __('New application') }}
                </flux:button>
            </x-slot:actions>
        </x-page-header>

        <section aria-label="{{ __('Your profile') }}" class="flex flex-wrap items-center gap-x-10 gap-y-5 rounded-[14px] border border-border bg-white px-6 py-5">
            <div class="flex flex-1 basis-64 items-center gap-3.5">
                <x-avatar :user="auth()->user()" size="lg" />
                <div class="flex flex-col gap-0.5">
                    <span class="text-[17px] font-bold text-ink">{{ auth()->user()->name }}</span>
                    <span class="text-sm text-muted">{{ auth()->user()->student?->program?->name }}</span>
                </div>
            </div>

            <dl class="m-0 flex flex-wrap gap-x-10 gap-y-4">
                <div class="flex flex-col gap-1">
                    <dt class="text-xs font-semibold tracking-[0.06em] text-subtle uppercase">{{ __('Registration no.') }}</dt>
                    <dd class="m-0 text-[15px] font-semibold tabular-nums">{{ auth()->user()->student?->registration_no }}</dd>
                </div>
                <div class="flex flex-col gap-1">
                    <dt class="text-xs font-semibold tracking-[0.06em] text-subtle uppercase">{{ __('Semester') }}</dt>
                    <dd class="m-0 text-[15px] font-semibold">{{ auth()->user()->student?->semesterLabel() }}</dd>
                </div>
                <div class="flex flex-col gap-1">
                    <dt class="text-xs font-semibold tracking-[0.06em] text-subtle uppercase">{{ __('Batch') }}</dt>
                    <dd class="m-0 text-[15px] font-semibold">{{ auth()->user()->student?->batch_label }}</dd>
                </div>
                <div class="flex flex-col gap-1">
                    <dt class="text-xs font-semibold tracking-[0.06em] text-subtle uppercase">{{ __('Email') }}</dt>
                    <dd class="m-0 text-[15px] font-semibold">{{ auth()->user()->email }}</dd>
                </div>
            </dl>
        </section>

        @if ($openRequest)
            <section aria-label="{{ __('Needs your response') }}" class="flex flex-wrap items-center gap-4 rounded-[14px] border border-[#F1D9A6] bg-[#FFF7E8] px-6 py-5" data-test="needs-response">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-[10px] bg-[#FBE7BF] text-[#8A5300]">
                    <flux:icon icon="exclamation-circle" variant="outline" class="size-5" />
                </span>
                <div class="flex min-w-0 flex-1 basis-80 flex-col gap-1">
                    <span class="text-[15px] font-bold text-[#5C3A00]">{{ __('Needs your response') }} &middot; {{ $openRequest->application->application_no }}</span>
                    <span class="text-sm text-[#5C3A00]">{{ \Illuminate\Support\Str::limit($openRequest->body, 200) }}</span>
                </div>
                <flux:button :href="route('student.applications.show', $openRequest->application)" variant="primary" class="bg-[#8A5300]! hover:bg-[#6E4210]!" wire:navigate>
                    {{ __('Respond now') }}
                </flux:button>
            </section>
        @endif

        <x-timetable-today-card :schedule="$schedule" />

        <section aria-label="{{ __('Summary') }}" class="grid grid-cols-[repeat(auto-fit,minmax(200px,1fr))] gap-4">
            <x-stat-tile :label="__('Total applications')" icon="clipboard-document-list" :value="$stats['total']" />
            <x-stat-tile :label="__('Waiting on you')" icon="exclamation-circle" :value="$stats['waiting_on_you']" :note="__('Information requested')" />
            <x-stat-tile :label="__('Being processed')" icon="arrow-path" :value="$stats['processing']" :note="__('Under review or in progress')" />
            <x-stat-tile :label="__('Resolved')" icon="check-circle" :value="$stats['resolved']" />
        </section>

        @if ($recentlyClosed->isNotEmpty())
            <x-panel :title="__('Recently closed')" data-test="recently-closed">
                @foreach ($recentlyClosed as $application)
                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-border-soft px-[22px] py-3.5 first:border-t-0" wire:key="closed-{{ $application->id }}">
                        <a href="{{ route('student.applications.show', $application) }}" wire:navigate class="flex min-w-0 flex-col gap-0.5 no-underline">
                            <span class="truncate font-semibold text-ink">{{ $application->subject }}</span>
                            <span class="text-[13px] text-subtle tabular-nums">{{ $application->application_no }} &middot; {{ $application->finished_at->format('j M Y') }}</span>
                        </a>
                        <div class="flex flex-wrap items-center gap-3">
                            <x-status-badge :status="$application->status" />
                            <x-final-message-button :application="$application">
                                <x-slot:actions>
                                    <x-student-reopen-form :application="$application" />
                                </x-slot:actions>
                            </x-final-message-button>
                        </div>
                    </div>
                @endforeach
            </x-panel>
        @endif

        <div class="flex flex-wrap items-start gap-6">
            <x-panel :title="__('My applications')" class="min-w-0 flex-[999_1_640px]">
                <x-slot:actions>
                    <flux:link :href="route('student.applications.index')" class="text-sm font-semibold" wire:navigate>{{ __('View all') }}</flux:link>
                </x-slot:actions>

                @if ($applications->isEmpty())
                    <x-empty-note>
                        {{ __("You haven't submitted any applications yet.") }}
                    </x-empty-note>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[640px] border-collapse text-sm">
                            <thead>
                                <tr class="text-left text-xs tracking-[0.06em] text-subtle uppercase">
                                    <th class="px-[22px] py-3 font-semibold">{{ __('Application') }}</th>
                                    <th class="px-3 py-3 font-semibold">{{ __('Category') }}</th>
                                    <th class="px-3 py-3 font-semibold">{{ __('Submitted') }}</th>
                                    <th class="px-[22px] py-3 font-semibold">{{ __('Status') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($applications as $application)
                                    <tr class="border-t border-border-soft transition-colors hover:bg-[#FAF8F9]">
                                        <td class="px-[22px] py-3.5">
                                            <a href="{{ route('student.applications.show', $application) }}" wire:navigate class="flex flex-col gap-0.5 no-underline">
                                                <span class="font-semibold text-ink">{{ $application->subject }}</span>
                                                <span class="text-[13px] text-subtle tabular-nums">{{ $application->application_no }}</span>
                                            </a>
                                        </td>
                                        <td class="px-3 py-3.5 text-ink-soft">{{ $application->category->name }}</td>
                                        <td class="px-3 py-3.5 whitespace-nowrap text-ink-soft">{{ $application->created_at->format('j M, g:i A') }}</td>
                                        <td class="px-[22px] py-3.5"><x-status-badge :status="$application->status" /></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-panel>

            <aside class="flex min-w-0 flex-1 basis-80 flex-col gap-6">
                <x-panel :title="__('Announcements')">
                    <x-slot:actions>
                        <flux:link :href="Route::has('student.announcements.index') ? route('student.announcements.index') : '#'" class="text-sm font-semibold" wire:navigate>
                            {{ __('See all') }}
                        </flux:link>
                    </x-slot:actions>

                    @forelse ($announcements as $announcement)
                        <a
                            href="{{ Route::has('student.announcements.index') ? route('student.announcements.index') : '#' }}"
                            wire:navigate
                            class="flex flex-col gap-1 border-t border-border-soft px-[22px] py-4 no-underline first:border-t-0"
                        >
                            <span class="flex items-center gap-2 text-[15px] font-semibold text-ink">
                                {{ $announcement->title }}
                                @if ($announcement->isRecentlyPublished())
                                    <flux:badge color="amber" size="sm">{{ __('New') }}</flux:badge>
                                @endif
                            </span>
                            <span class="text-[13px] text-subtle">{{ ($announcement->publish_at ?? $announcement->created_at)->format('j M Y') }}</span>
                        </a>
                    @empty
                        <x-empty-note>
                            {{ __('No announcements yet.') }}
                        </x-empty-note>
                    @endforelse
                </x-panel>

                <x-panel :title="__('Latest updates')">
                    @if ($latestEvents->isEmpty())
                        <x-empty-note>{{ __('No activity yet.') }}</x-empty-note>
                    @else
                        @foreach ($latestEvents as $event)
                            <div class="flex gap-3 border-t border-border-soft px-[22px] py-3.5 first:border-t-0">
                                <span class="mt-1.5 size-2 shrink-0 rounded-full bg-plum"></span>
                                <div class="flex flex-col gap-0.5">
                                    <span class="text-sm leading-relaxed text-ink-soft">{{ $event->description() }}</span>
                                    <span class="text-[13px] text-subtle">{{ $event->created_at->diffForHumans() }}</span>
                                </div>
                            </div>
                        @endforeach
                    @endif
                </x-panel>
            </aside>
        </div>
    </div>
</x-layouts::student>
