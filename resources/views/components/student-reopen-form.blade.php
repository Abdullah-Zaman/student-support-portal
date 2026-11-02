@props([
    'application',
])

@can('reopenAsStudent', $application)
    <div x-data="{ confirming: false }" class="flex w-full flex-col gap-2" data-test="student-reopen">
        <span class="text-[13px] text-subtle">
            {{ __('You can reopen until :date', ['date' => $application->studentReopenDeadline()->format('j M Y')]) }}
        </span>

        <flux:button x-show="! confirming" x-on:click="confirming = true" size="sm" class="self-start">
            {{ __('Reopen') }}
        </flux:button>

        <form x-show="confirming" x-cloak method="POST" action="{{ route('student.applications.reopen', $application) }}" class="flex flex-col gap-3">
            @csrf
            <flux:textarea name="message" :label="__('Message (optional)')" rows="3" maxlength="{{ \App\Http\Requests\ReopenApplicationRequest::MESSAGE_MAX_LENGTH }}" :description="__('Reopen this application? It goes back to Under Review.')" />

            <div class="flex gap-2">
                <flux:button type="button" variant="ghost" size="sm" x-on:click="confirming = false">{{ __('Cancel') }}</flux:button>
                <flux:button type="submit" variant="primary" size="sm">{{ __('Confirm reopen') }}</flux:button>
            </div>
        </form>
    </div>
@endcan
