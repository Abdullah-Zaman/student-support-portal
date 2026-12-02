@php
    $routePrefix = $this->isSuperAdmin ? 'super-admin.' : 'admin.';
    $user = $student->user;
@endphp

<div class="flex flex-col gap-6 py-7">
    <x-back-link :href="route($routePrefix.'email-log')" :label="__('Email Log')" />

    <div class="flex flex-wrap items-center gap-4 rounded-[14px] border border-border bg-white px-6 py-5">
        <x-avatar :user="$user" size="lg" />
        <div class="flex min-w-0 flex-col gap-0.5">
            <h1 class="m-0 text-[22px] font-bold tracking-tight text-ink">{{ $user->name }}</h1>
            <span class="text-sm text-subtle tabular-nums">{{ $student->registration_no }}@if ($student->program) · {{ $student->program->name }}@endif @if ($user->department) · {{ $user->department->name }}@endif</span>
            <span class="text-sm text-muted">{{ trans_choice('{0} No emails|{1} :count email|[2,*] :count emails', $this->stats['total']) }}</span>
        </div>
    </div>

    <section aria-label="{{ __('Email totals') }}" class="grid grid-cols-[repeat(auto-fit,minmax(170px,1fr))] gap-3.5">
        <x-stat-tile :label="__('Sent')" icon="check-circle" :value="$this->stats['sent']" />
        <x-stat-tile :label="__('Failed')" icon="exclamation-triangle" :value="$this->stats['failed']" :urgent="$this->stats['failed'] > 0" />
        <x-stat-tile :label="__('Queued')" icon="clock" :value="$this->stats['queued']" />
        <x-stat-tile :label="__('Sent after a retry')" icon="arrow-path" :value="$this->stats['retried']" />
    </section>

    @if ($this->logs->isEmpty())
        <x-empty-state icon="envelope" :title="__('No emails found')" :description="__('Emails sent to this student will appear here.')" />
    @endif

    @foreach ($this->applications as $entry)
        @php($application = $entry['application'])
        <x-panel wire:key="application-{{ $application->id }}" :title="$application->application_no.' — '.$application->subject">
            <x-slot:actions>
                <div class="flex items-center gap-3">
                    <x-status-badge :status="$application->status" />
                    @unless ($this->isSuperAdmin)
                        <flux:button :href="route('admin.applications.show', $application)" variant="ghost" size="sm" wire:navigate>{{ __('View application') }}</flux:button>
                    @endunless
                </div>
            </x-slot:actions>

            @include('livewire.admin.email-log.partials.timeline', ['logs' => $entry['logs'], 'retryNotes' => $this->retryNotes, 'isSuperAdmin' => $this->isSuperAdmin])
        </x-panel>
    @endforeach

    @if ($this->otherLogs->isNotEmpty())
        <x-panel :title="__('Other emails')">
            @include('livewire.admin.email-log.partials.timeline', ['logs' => $this->otherLogs, 'retryNotes' => $this->retryNotes, 'isSuperAdmin' => $this->isSuperAdmin])
        </x-panel>
    @endif
</div>
