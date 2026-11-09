<div
    class="flex flex-col gap-5 py-7"
    data-test="mailbox-compose"
    x-data="{
        counting: false,
        left: 0,
        timer: null,
        arm() {
            this.left = {{ (int) config('mailbox.compose.undo_seconds') }};
            this.counting = true;
            this.timer = setInterval(() => {
                this.left--;
                if (this.left <= 0) {
                    clearInterval(this.timer);
                    this.counting = false;
                    $wire.finish();
                }
            }, 1000);
        },
        async undo() {
            clearInterval(this.timer);
            this.counting = false;
            await $wire.undo();
        },
        async start() {
            if (await $wire.send() === true) {
                this.arm();
            }
        },
    }"
>
    <x-back-link :href="route('mailbox.index')" :label="__('Mailbox')" />

    <x-page-header :title="match ($mode) {
        'reply' => __('Reply'),
        'replyAll' => __('Reply all'),
        'forward' => __('Forward'),
        default => __('Write an email'),
    }" :subtitle="__('Sent from your own Gmail. Drafts are kept in Gmail Drafts.')" />

    @if ($undoneNotice !== '')
        <div role="status" class="rounded-lg bg-ink px-4 py-2.5 text-sm text-white" x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 6000)" data-test="compose-undone">{{ $undoneNotice }}</div>
    @endif

    @if ($sendError !== '')
        <div role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-900" data-test="compose-error">{{ $sendError }}</div>
    @endif

    @if ($confirmRecipients > 0)
        <div role="alert" class="flex flex-wrap items-center gap-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-900" data-test="compose-confirm">
            <span>{{ __('This email goes to :count recipients. Confirm to send it.', ['count' => $confirmRecipients]) }}</span>
            <flux:button size="sm" variant="primary" x-on:click="$wire.set('confirmed', true).then(() => start())" data-test="compose-confirm-send">{{ __('Confirm and send') }}</flux:button>
        </div>
    @endif

    <x-card class="max-w-3xl">
        <form wire:submit.prevent x-on:input.debounce.{{ (int) config('mailbox.compose.autosave_seconds') * 1000 }}ms="$wire.saveDraft()" x-bind:inert="counting" class="flex flex-col gap-4">
            <flux:input wire:model="to" :label="__('To')" type="text" autocomplete="off" maxlength="1000" :placeholder="__('name@example.com, other@example.com')" data-test="compose-to" />

            <div>
                <flux:button size="xs" variant="ghost" x-on:click="$wire.set('showCopies', ! $wire.showCopies)" data-test="compose-toggle-copies">{{ __('Cc / Bcc') }}</flux:button>
            </div>

            @if ($showCopies)
                <flux:input wire:model="cc" :label="__('Cc')" type="text" autocomplete="off" maxlength="1000" data-test="compose-cc" />
                <flux:input wire:model="bcc" :label="__('Bcc')" type="text" autocomplete="off" maxlength="1000" data-test="compose-bcc" />
            @endif

            <flux:input wire:model="subject" :label="__('Subject')" type="text" maxlength="{{ config('mailbox.compose.max_subject') }}" data-test="compose-subject" />

            <flux:textarea wire:model="body" :label="__('Message')" rows="12" maxlength="{{ config('mailbox.compose.max_body') }}" data-test="compose-body" />

            @if ($mode === 'forward' && $originalAttachmentCount > 0)
                <flux:checkbox wire:model="includeOriginalAttachments" :label="trans_choice('Include the :count attachment of the original|Include the :count attachments of the original', $originalAttachmentCount, ['count' => $originalAttachmentCount])" data-test="compose-include-attachments" />
            @endif

            <div class="flex flex-col gap-2">
                <input type="file" wire:model="files" multiple class="hidden" x-ref="composeFilePicker" tabindex="-1" aria-hidden="true" data-test="compose-files" />

                <div class="flex flex-wrap items-center gap-3">
                    <flux:button type="button" size="sm" icon="paper-clip" x-on:click="$refs.composeFilePicker.click()" data-test="compose-attach">{{ __('Attach files') }}</flux:button>
                    <flux:description class="m-0">{{ __('Up to :count files, :size MB each.', ['count' => config('mailbox.compose.max_files'), 'size' => (int) (config('mailbox.compose.max_file_kb') / 1024)]) }}</flux:description>
                </div>

                @if ($files !== [])
                    <ul class="m-0 flex list-none flex-wrap gap-2 p-0">
                        @foreach ($files as $index => $file)
                            <li class="flex max-w-full items-center gap-2 rounded-full border border-border bg-white py-1 pl-3 pr-1 text-sm" wire:key="compose-file-{{ $index }}" data-test="compose-file-chip">
                                <span class="truncate text-ink-soft">{{ $file->getClientOriginalName() }}</span>
                                <span class="shrink-0 text-xs text-muted">{{ \Illuminate\Support\Number::fileSize($file->getSize()) }}</span>
                                <flux:button type="button" size="xs" variant="ghost" icon="x-mark" wire:click="removeFile({{ $index }})" :aria-label="__('Remove :name', ['name' => $file->getClientOriginalName()])" />
                            </li>
                        @endforeach
                    </ul>
                @endif

                @error('files') <p class="m-0 text-sm text-red-700">{{ $message }}</p> @enderror
                @error('files.*') <p class="m-0 text-sm text-red-700">{{ $message }}</p> @enderror
            </div>
        </form>

        <div class="mt-5 flex flex-wrap items-center gap-3">
            <flux:button
                variant="primary"
                x-show="! counting"
                x-on:click="start()"
                wire:loading.attr="disabled"
                wire:target="send"
                data-test="compose-send"
            >{{ __('Send') }}</flux:button>

            <div x-show="counting" x-cloak class="flex items-center gap-3 text-sm text-ink-soft" role="status" data-test="compose-undo">
                <span>{{ __('Sending in') }} <span x-text="left"></span>s…</span>
                <flux:button size="sm" variant="outline" x-on:click="undo()" data-test="compose-undo-button">{{ __('Undo') }}</flux:button>
            </div>

            <x-confirm-modal
                name="confirm-discard-email"
                :heading="__('Discard this email?')"
                :text="__('The draft and any files you attached will be deleted. This cannot be undone.')"
                :confirmLabel="__('Discard email')"
                confirmAction="discard"
            >
                <x-slot:trigger>
                    <flux:button variant="ghost" x-bind:disabled="counting" data-test="compose-discard">{{ __('Discard') }}</flux:button>
                </x-slot:trigger>
            </x-confirm-modal>

            <span class="ms-auto text-[13px] text-subtle" data-test="compose-draft-status">{{ $draftNotice }}</span>
        </div>
    </x-card>
</div>
