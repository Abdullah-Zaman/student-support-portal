<x-layouts::admin :title="__('Super Admin Dashboard')">
    <div class="flex flex-col gap-6 py-7">
        <x-dashboard-banner :support="$stats['applications'] > 0 ? trans_choice('{1} :count application across all departments.|[2,*] :count applications across all departments.', $stats['applications']) : null" :tiles="[
            ['href' => route('super-admin.applications.index'), 'label' => __('All applications'), 'value' => $stats['applications'], 'main' => true],
            ['href' => route('super-admin.students.index'), 'label' => __('Departments'), 'value' => $stats['departments']],
            ['href' => route('super-admin.admins.index'), 'label' => __('Admin Officers'), 'value' => $stats['admin_officers']],
            ['href' => route('super-admin.students.index'), 'label' => __('Students'), 'value' => $stats['students']],
        ]" />

        <div class="flex flex-wrap items-start gap-6">
            <x-panel :title="__('Recent activity')" class="min-w-0 flex-[999_1_640px]">
                @forelse ($recentActivity as $event)
                    <div class="flex gap-3 border-t border-border-soft px-[22px] py-3.5 first:border-t-0">
                        <span class="mt-1.5 size-2 shrink-0 rounded-full bg-plum"></span>
                        <div class="flex flex-col gap-0.5">
                            <span class="text-sm leading-relaxed text-ink-soft">{{ $event->description() }}</span>
                            <span class="text-[13px] text-subtle">{{ $event->created_at->diffForHumans() }}</span>
                        </div>
                    </div>
                @empty
                    <x-empty-note>{{ __('No recent activity.') }}</x-empty-note>
                @endforelse
            </x-panel>

            <aside class="flex min-w-0 flex-1 basis-72 flex-col gap-6">
                @if ($recentAnnouncements->isEmpty())
                    <x-empty-state
                        icon="megaphone"
                        :title="__('No announcements yet')"
                        :description="__('Announcements from every department will appear here.')"
                    />
                @else
                    <x-panel :title="__('Recent announcements')">
                        @foreach ($recentAnnouncements as $announcement)
                            <div class="flex flex-col gap-0.5 border-t border-border-soft px-[22px] py-3.5 first:border-t-0">
                                <span class="text-sm font-semibold text-ink">{{ $announcement->title }}</span>
                                <span class="text-[13px] text-subtle">{{ $announcement->department->name }} &middot; {{ $announcement->created_at->diffForHumans() }}</span>
                            </div>
                        @endforeach
                    </x-panel>
                @endif
            </aside>
        </div>
    </div>
</x-layouts::admin>
