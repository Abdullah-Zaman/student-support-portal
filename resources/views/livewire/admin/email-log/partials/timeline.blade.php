<ul class="m-0 flex list-none flex-col p-0">
    @foreach ($logs as $log)
        @php
            [$icon, $iconColor] = match ($log->status) {
                \App\Enums\EmailLogStatus::Sent => ['check-circle', 'text-green-600'],
                \App\Enums\EmailLogStatus::Failed => ['x-circle', 'text-red-600'],
                default => ['clock', 'text-amber-600'],
            };
        @endphp
        <li wire:key="email-log-{{ $log->id }}" class="flex items-start gap-3 border-t border-border-soft px-[22px] py-3.5 first:border-t-0">
            <flux:icon :icon="$icon" variant="mini" class="mt-0.5 size-5 shrink-0 {{ $iconColor }}" aria-hidden="true" />

            <div class="flex min-w-0 flex-1 flex-col gap-0.5">
                <span class="text-sm font-medium text-ink-soft">{{ $log->emailedStatus() }}</span>
                <span class="text-[13px] text-subtle">{{ ($log->sent_at ?? $log->created_at)->timezone(config('app.timezone'))->format('j M Y, g:i A') }}@if ($log->attempts > 1) · {{ __('Attempt :number', ['number' => $log->attempts]) }}@endif</span>

                @if ($log->status === \App\Enums\EmailLogStatus::Failed && $log->failure_reason)
                    <span class="text-[13px] text-red-700">{{ $log->failure_reason }}</span>
                @elseif ($log->status === \App\Enums\EmailLogStatus::Queued)
                    <span class="text-[13px] text-amber-700" data-test="retry-note">{{ $retryNotes[$log->id] ?? '' }}@if ($log->failure_reason) · {{ __('Last error: :reason', ['reason' => $log->failure_reason]) }}@endif</span>
                @elseif ($log->wasRetried())
                    <span class="text-[13px] text-muted">{{ __('Sent after a retry.') }}</span>
                @endif
            </div>

            <flux:badge :color="$log->status->badgeColor()" size="sm">{{ __($log->status->label()) }}</flux:badge>

            @if ($isSuperAdmin)
                <x-confirm-modal
                    :name="'delete-email-log-'.$log->id"
                    :heading="__('Delete this log entry?')"
                    :text="__('It disappears from the email log for everyone and cannot be restored.')"
                    :confirmLabel="__('Delete entry')"
                    :confirmAction="'delete(\''.$log->id.'\')'"
                >
                    <x-slot:trigger>
                        <flux:button variant="ghost" size="sm" class="text-red-700!">{{ __('Delete') }}</flux:button>
                    </x-slot:trigger>
                </x-confirm-modal>
            @endif
        </li>
    @endforeach
</ul>
