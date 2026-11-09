<div class="flex flex-col gap-6 py-7" x-on:undo-announcement-toggle.window="$wire.toggleActive($event.detail.id, false)">
    <x-page-header :title="__('Announcements')" :subtitle="__('Shared list for staff. Students see the department as the sender. You can edit or delete only your own.')">
        <x-slot:actions>
            @can('create', \App\Models\Announcement::class)
                <flux:button variant="primary" icon="plus" wire:click="startCreate">{{ __('New announcement') }}</flux:button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    @if ($this->announcements->isEmpty())
        <x-empty-state icon="megaphone" :title="__('No announcements yet')" :description="__('Create your first announcement for your department.')" />
    @else
        <x-panel :title="__('Announcements')">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[960px] border-collapse text-sm">
                    <thead>
                        <tr class="text-left text-xs tracking-[0.06em] text-subtle uppercase">
                            <th class="px-[22px] py-3 font-semibold">{{ __('Title') }}</th>
                            @if ($this->canChooseDepartment)
                                <th class="px-3 py-3 font-semibold">{{ __('Department') }}</th>
                            @endif
                            <th class="px-3 py-3 font-semibold">{{ __('Posted by') }}</th>
                            <th class="px-3 py-3 font-semibold">{{ __('Date') }}</th>
                            <th class="px-3 py-3 font-semibold">{{ __('Status') }}</th>
                            <th class="px-3 py-3 font-semibold">{{ __('Publishes') }}</th>
                            <th class="px-3 py-3 font-semibold">{{ __('Expires') }}</th>
                            <th class="px-[22px] py-3 font-semibold"><span class="sr-only">{{ __('Actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->announcements as $announcement)
                            @php
                                $statusColor = match ($announcement->statusLabel()) {
                                    'Live' => 'green',
                                    'Scheduled' => 'blue',
                                    'Expired' => 'zinc',
                                    'Inactive' => 'red',
                                };
                            @endphp
                            <tr class="border-t border-border-soft transition-colors hover:bg-[#FAF8F9]">
                                <td class="px-[22px] py-3.5">
                                    <button type="button" wire:click="showDetails('{{ $announcement->ulid }}')" class="cursor-pointer border-0 bg-transparent p-0 text-start font-semibold text-ink hover:underline">{{ $announcement->title }}</button>
                                    @if ($announcement->trashed())
                                        <flux:badge color="red" size="sm" class="ms-2">{{ __('Deleted by :name, :date', ['name' => $announcement->deleter?->name, 'date' => $announcement->deleted_at->format('j M Y')]) }}</flux:badge>
                                    @elseif ($announcement->edited_at)
                                        <flux:badge color="zinc" size="sm" class="ms-2">{{ __('Edited') }}</flux:badge>
                                    @endif
                                    @if ($announcement->requires_acknowledgement)
                                        <flux:badge color="amber" size="sm" class="ms-2">{{ __('Mandatory') }}</flux:badge>
                                    @endif
                                </td>
                                @if ($this->canChooseDepartment)
                                    <td class="px-3 py-3.5 text-ink-soft">{{ $announcement->department->name }}</td>
                                @endif
                                <td class="px-3 py-3.5 text-ink-soft">
                                    {{ $announcement->creator?->name }}
                                    <span class="block text-xs text-subtle">{{ $announcement->creator?->staffRole()?->label() }}</span>
                                </td>
                                <td class="px-3 py-3.5 whitespace-nowrap text-ink-soft">{{ $announcement->created_at->format('j M Y') }}</td>
                                <td class="px-3 py-3.5"><flux:badge :color="$statusColor">{{ __($announcement->statusLabel()) }}</flux:badge></td>
                                <td class="px-3 py-3.5 whitespace-nowrap text-ink-soft">{{ $announcement->publish_at?->format('j M Y, g:i A') ?? __('Immediately') }}</td>
                                <td class="px-3 py-3.5 whitespace-nowrap text-ink-soft">{{ $announcement->expires_at?->format('j M Y, g:i A') ?? __('Never') }}</td>
                                <td class="px-[22px] py-3.5 text-right">
                                    <div class="flex justify-end gap-2">
                                        @can('update', $announcement)
                                            <flux:button variant="ghost" size="sm" wire:click="startEdit('{{ $announcement->ulid }}')">{{ __('Edit') }}</flux:button>
                                        @endcan
                                        @if ($announcement->requires_acknowledgement)
                                            <flux:button variant="ghost" size="sm" wire:click="showAcknowledgements('{{ $announcement->ulid }}')">
                                                {{ __('Acknowledged: :count', ['count' => $announcement->acknowledgements_count]) }}
                                            </flux:button>
                                        @endif
                                        @can('update', $announcement)
                                            <flux:button
                                                variant="ghost"
                                                size="sm"
                                                wire:click="toggleActive('{{ $announcement->ulid }}')"
                                            >
                                                {{ $announcement->is_active ? __('Deactivate') : __('Activate') }}
                                            </flux:button>
                                        @endcan
                                        @can('delete', $announcement)
                                            <x-confirm-modal
                                                :name="'delete-announcement-'.$announcement->id"
                                                :heading="__('Delete this announcement?')"
                                                :text="__('It will disappear for all students and cannot be restored from the portal.')"
                                                :confirmLabel="__('Delete announcement')"
                                                :confirmAction="'delete(\''.$announcement->ulid.'\')'"
                                            >
                                                <x-slot:trigger>
                                                    <flux:button variant="ghost" size="sm" class="text-red-700!">{{ __('Delete') }}</flux:button>
                                                </x-slot:trigger>
                                            </x-confirm-modal>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-panel>

        <div>
            {{ $this->announcements->links() }}
        </div>
    @endif

    <flux:modal name="announcement-form" class="md:w-[32rem]">
        <div
            x-data="{ body: @js($body) }"
            class="flex flex-col gap-5"
        >
            <flux:heading size="lg">{{ $editing_id ? __('Edit announcement') : __('New announcement') }}</flux:heading>

            @if ($this->canChooseDepartment)
                <flux:select wire:model="department_id" :label="__('Department')">
                    <flux:select.option value="">{{ __('Select a department') }}</flux:select.option>
                    @foreach ($this->departments as $department)
                        <flux:select.option :value="(string) $department->id">{{ $department->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            <flux:input wire:model="title" :label="__('Title')" maxlength="150" />

            <div class="flex flex-col gap-1">
                <flux:textarea wire:model="body" x-model="body" :label="__('Body')" rows="5" maxlength="2000" />
                <span class="self-end text-xs text-subtle" x-text="body.length + ' / 2000'"></span>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <flux:input type="datetime-local" wire:model="publish_at" :label="__('Publish at')" :description="__('Leave blank to publish immediately.')" />
                <flux:input type="datetime-local" wire:model="expires_at" :label="__('Expires at')" :description="__('Leave blank to never expire.')" />
            </div>

            <div class="flex flex-col gap-1">
                <flux:input type="file" wire:model="image" :label="__('Image (optional)')" />
                <flux:description>{{ __('JPG, JPEG, PNG or WEBP. Up to 2 MB.') }}</flux:description>
            </div>

            <div class="flex flex-col gap-1">
                <flux:input type="file" wire:model="attachment" :label="__('Attachment (optional)')" />
                <flux:description>{{ __('PDF, DOC or DOCX. Up to 5 MB.') }}</flux:description>
            </div>

            <flux:checkbox wire:model="is_active" :label="__('Active')" />

            <flux:checkbox wire:model.live="is_event" :label="__('This is an event')" />

            @if ($is_event)
                <div class="grid grid-cols-1 gap-4 rounded-[10px] border border-border p-4 sm:grid-cols-3">
                    <flux:input type="date" wire:model="event_date" :label="__('Event date')" />
                    <flux:input type="time" wire:model="event_start_time" :label="__('Start time')" />
                    <flux:input type="time" wire:model="event_end_time" :label="__('End time')" />
                    <div class="sm:col-span-3">
                        <flux:input wire:model="event_venue" :label="__('Venue')" maxlength="150" />
                    </div>
                    <p class="m-0 text-xs text-subtle sm:col-span-3">{{ __('The event appears in the students\' timetable on this date.') }}</p>
                </div>
            @endif

            <flux:checkbox wire:model="requires_acknowledgement" :label="__('Mandatory: students must acknowledge before using the portal')" />

            <flux:input wire:model="survey_url" type="url" :label="__('Form link (optional)')" :description="__('An https:// link, for example a Google Form. Opens in a new tab.')" maxlength="500" />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" wire:click="save">{{ __('Save') }}</flux:button>
            </div>
        </div>
    </flux:modal>

    <flux:modal name="announcement-details" class="md:w-[36rem]">
        @if ($this->detail)
            <div class="flex flex-col gap-4">
                <div class="flex flex-col gap-1">
                    <flux:heading size="lg">{{ $this->detail->title }}</flux:heading>
                    <span class="text-[13px] text-subtle">
                        {{ $this->detail->creator?->name }} · {{ $this->detail->creator?->staffRole()?->label() }} · {{ $this->detail->created_at->format('j M Y') }}
                    </span>
                </div>

                @if ($this->detail->image_path)
                    <img src="{{ route('announcements.image.show', $this->detail) }}" alt="" class="w-full rounded-[10px] border border-border-soft">
                @endif

                <p class="m-0 text-[15px] leading-relaxed whitespace-pre-line text-ink-soft">{{ $this->detail->body }}</p>

                @if ($this->detail->attachment_path && ! $this->detail->trashed())
                    <flux:button :href="route('announcements.attachment.show', $this->detail)" variant="ghost" size="sm" icon="paper-clip" class="self-start">
                        {{ $this->detail->attachment_original_name ?? __('Download attachment') }}
                    </flux:button>
                @endif
            </div>
        @endif
    </flux:modal>

    <flux:modal name="announcement-acknowledgements" class="md:w-[36rem]">
        <div class="flex flex-col gap-4">
            <flux:heading size="lg">{{ __('Acknowledged by :count students', ['count' => $this->acknowledgements->count()]) }}</flux:heading>

            @if ($this->acknowledgements->isEmpty())
                <p class="m-0 text-sm text-subtle">{{ __('No student has acknowledged this announcement yet.') }}</p>
            @else
                <div class="max-h-96 overflow-y-auto">
                    <table class="w-full border-collapse text-sm">
                        <thead>
                            <tr class="text-left text-xs tracking-[0.06em] text-subtle uppercase">
                                <th class="py-2 pe-3 font-semibold">{{ __('Name') }}</th>
                                <th class="px-3 py-2 font-semibold">{{ __('Reg. no.') }}</th>
                                <th class="px-3 py-2 font-semibold">{{ __('Time') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($this->acknowledgements as $acknowledgement)
                                <tr class="border-t border-border-soft transition-colors hover:bg-[#FAF8F9]">
                                    <td class="py-2 pe-3 text-ink">{{ $acknowledgement->user->name }}</td>
                                    <td class="px-3 py-2 whitespace-nowrap text-ink-soft">{{ $acknowledgement->user->student?->registration_no }}</td>
                                    <td class="px-3 py-2 whitespace-nowrap text-ink-soft">{{ $acknowledgement->acknowledged_at->format('j M Y, g:i A') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </flux:modal>
</div>
