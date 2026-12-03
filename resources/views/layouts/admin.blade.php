@props(['title' => null])

@php
    $staffRole = auth()->user()?->staffRole();
    $isSuperAdmin = $staffRole === \App\Enums\RoleName::SuperAdmin;
    $isReviewer = (bool) $staffRole?->isReviewer();
    $routePrefix = match (true) {
        $isSuperAdmin => 'super-admin.',
        $isReviewer => $staffRole->value.'.',
        default => 'admin.',
    };
    $dashboardRoute = $routePrefix.'dashboard';
    $inboxUnreadCount = ! $isSuperAdmin && auth()->user() ? app(\App\Support\Correspondence\CorrespondenceInbox::class)->unreadCount(auth()->user()) : 0;
    $pendingVerificationCount = (! $isSuperAdmin && ! $isReviewer && auth()->user()?->department_id)
        ? \App\Models\StudentVerification::query()
            ->where('status', \App\Enums\VerificationStatus::NeedsReview)
            ->whereHas('student.user', fn ($query) => $query->where('department_id', auth()->user()->department_id))
            ->count()
        : 0;
    $applicationsNavCount = match (true) {
        $isReviewer && auth()->user() && app()->bound('reviewer.awaiting.'.auth()->id()) => app('reviewer.awaiting.'.auth()->id()),
        $isReviewer && auth()->user() => \App\Models\Application::query()->forwardedTo(auth()->user())->unfinished()
            ->whereDoesntHave('remarks', fn ($query) => $query->where('from_party', $staffRole->value))->count(),
        ! $isSuperAdmin && auth()->user() => \App\Models\Application::query()->where('status', \App\Enums\ApplicationStatus::Submitted)->count(),
        default => 0,
    };
    $criticalAlertCount = $isSuperAdmin ? \App\Models\SystemAlert::query()->unresolved()->where('severity', \App\Enums\AlertSeverity::Critical->value)->count() : 0;
    $hasNavSearch = $isSuperAdmin || $staffRole === \App\Enums\RoleName::AdminOfficer;
    $navItemClass = 'h-9! rounded-lg! px-3! text-white/85! data-current:border-transparent! data-current:bg-white/22! data-current:font-semibold! data-current:text-white! data-current:shadow-[inset_0_0_0_1px_rgb(255_255_255/0.28)] hover:text-white! hover:bg-white/10!';
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-page">
        <x-request-status />
        <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:start-3 focus:top-3 focus:z-[100] focus:rounded-lg focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-plum-link focus:shadow-lg focus:outline-2 focus:outline-plum">{{ __('Skip to main content') }}</a>
        <flux:sidebar collapsible="mobile" sticky class="flex w-64 flex-col gap-4 border-e-0 bg-plum-dark p-4 text-white">
            <div class="flex items-center justify-between gap-2 px-2">
                <a href="{{ route($dashboardRoute) }}" wire:navigate class="flex items-center">
                    <x-superior-logo white class="h-8 w-auto" />
                </a>
                <flux:sidebar.collapse class="text-white/70 hover:text-white lg:hidden" />
            </div>

            <flux:sidebar.nav class="gap-0.5">
                <span class="px-3 pb-1.5 text-[11px] font-semibold tracking-[0.08em] text-white/60 uppercase">{{ __('Workspace') }}</span>

                @if ($hasNavSearch)
                    <x-nav-search />
                @endif

                <flux:sidebar.item icon="layout-grid" :href="route($dashboardRoute)" :current="request()->routeIs($dashboardRoute)" wire:navigate :class="$navItemClass">
                    {{ __('Dashboard') }}
                </flux:sidebar.item>

                @unless ($isSuperAdmin)
                <flux:sidebar.item
                    icon="clipboard-document-list"
                    :href="Route::has($routePrefix.'applications.index') ? route($routePrefix.'applications.index') : '#'"
                    :current="request()->routeIs($routePrefix.'applications.*')"
                    wire:navigate
                    :class="$navItemClass"
                >
                    <span class="flex items-center gap-2">{{ $isReviewer ? __('Forwarded to me') : __('Applications') }}<span class="ms-auto"><x-sidebar-count :count="$applicationsNavCount" /></span></span>
                </flux:sidebar.item>
                @endunless

                @if (! $isReviewer)
                    <flux:sidebar.item
                        icon="envelope-open"
                        :href="route($routePrefix.'email-log')"
                        :current="request()->routeIs($routePrefix.'email-log', $routePrefix.'email-log.*')"
                        wire:navigate
                        :class="$navItemClass"
                        data-test="sidebar-email-log"
                    >
                        {{ __('Email Log') }}
                    </flux:sidebar.item>
                @endif

                @can('view-insights')
                    <flux:sidebar.item
                        icon="chart-bar"
                        :href="route($routePrefix.'insights')"
                        :current="request()->routeIs($routePrefix.'insights')"
                        wire:navigate
                        :class="$navItemClass"
                        data-test="sidebar-insights"
                    >
                        {{ __('Insights') }}
                    </flux:sidebar.item>
                @endcan

                @unless ($isSuperAdmin)
                    <flux:sidebar.item
                        icon="archive-box"
                        :href="route($routePrefix.'closed')"
                        :current="request()->routeIs($routePrefix.'closed')"
                        wire:navigate
                        :class="$navItemClass"
                        data-test="sidebar-closed"
                    >
                        {{ __('Closed') }}
                    </flux:sidebar.item>

                    <flux:sidebar.item
                        icon="inbox"
                        :href="route($routePrefix.'inbox')"
                        :current="request()->routeIs($routePrefix.'inbox')"
                        wire:navigate
                        :class="$navItemClass"
                        data-test="sidebar-inbox"
                    >
                        <span class="flex items-center gap-2">{{ __('Inbox') }}<x-sidebar-count :count="$inboxUnreadCount" /></span>
                    </flux:sidebar.item>

                    @can('use-mailbox')
                        <flux:sidebar.item
                            icon="envelope"
                            :href="route('mailbox.index')"
                            :current="request()->routeIs('mailbox.*')"
                            wire:navigate
                            :class="$navItemClass"
                            data-test="sidebar-mailbox"
                        >
                            {{ __('Mailbox') }}
                        </flux:sidebar.item>
                    @endcan
                @endunless

                @unless ($isReviewer)
                @if ($isSuperAdmin)
                    <flux:sidebar.item
                        icon="user-group"
                        :href="Route::has('super-admin.admins.index') ? route('super-admin.admins.index') : '#'"
                        :current="request()->routeIs('super-admin.admins.*')"
                        wire:navigate
                        :class="$navItemClass"
                    >
                        {{ __('Admin Officers') }}
                    </flux:sidebar.item>

                    <flux:sidebar.item
                        icon="identification"
                        :href="route('super-admin.reviewers.index')"
                        :current="request()->routeIs('super-admin.reviewers.*')"
                        wire:navigate
                        :class="$navItemClass"
                    >
                        {{ __('HODs & Deans') }}
                    </flux:sidebar.item>

                    <flux:sidebar.item
                        icon="lifebuoy"
                        :href="route('super-admin.support.index')"
                        :current="request()->routeIs('super-admin.support.*')"
                        wire:navigate
                        :class="$navItemClass"
                        data-test="sidebar-support-requests"
                    >
                        <livewire:support.sidebar-count :label="__('Support requests')" />
                    </flux:sidebar.item>

                    <flux:sidebar.item
                        icon="heart"
                        :href="route('super-admin.system-health')"
                        :current="request()->routeIs('super-admin.system-health')"
                        wire:navigate
                        :class="$navItemClass"
                        data-test="sidebar-system-health"
                    >
                        <span class="flex items-center gap-2">{{ __('System health') }}@if ($criticalAlertCount > 0)<span class="ms-auto inline-flex min-h-[22px] min-w-[22px] shrink-0 items-center justify-center rounded-full bg-red-600 px-1.5 text-xs font-bold leading-none text-white tabular-nums" data-test="critical-alert-count" aria-label="{{ trans_choice('{1} :count critical alert|[2,*] :count critical alerts', $criticalAlertCount) }}">{{ $criticalAlertCount > 99 ? '99+' : $criticalAlertCount }}</span>@endif</span>
                    </flux:sidebar.item>

                    @can('createTest', \App\Models\User::class)
                        <flux:sidebar.item
                            icon="beaker"
                            :href="route('super-admin.test-users.create')"
                            :current="request()->routeIs('super-admin.test-users.*')"
                            wire:navigate
                            :class="$navItemClass"
                            data-test="sidebar-create-test-user"
                        >
                            {{ __('Create test user') }}
                        </flux:sidebar.item>
                    @endcan
                @endif

                <flux:sidebar.item
                    icon="megaphone"
                    :href="Route::has($routePrefix.'announcements.index') ? route($routePrefix.'announcements.index') : '#'"
                    :current="request()->routeIs($routePrefix.'announcements.*')"
                    wire:navigate
                    :class="$navItemClass"
                >
                    {{ __('Announcements') }}
                </flux:sidebar.item>

                <flux:sidebar.item
                    icon="users"
                    :href="Route::has($routePrefix.'students.index') ? route($routePrefix.'students.index') : '#'"
                    :current="request()->routeIs($routePrefix.'students.*')"
                    wire:navigate
                    :class="$navItemClass"
                >
                    {{ __('Students') }}
                </flux:sidebar.item>

                @if (! $isSuperAdmin && ! $isReviewer)
                    <flux:sidebar.item
                        icon="identification"
                        :href="route($routePrefix.'verifications.index')"
                        :current="request()->routeIs($routePrefix.'verifications.*')"
                        wire:navigate
                        :class="$navItemClass"
                        data-test="sidebar-verifications"
                    >
                        <span class="flex items-center gap-2">{{ __('Student verification') }}<x-sidebar-count :count="$pendingVerificationCount" /></span>
                    </flux:sidebar.item>
                @endif

                @if (! $isSuperAdmin && ! $isReviewer)
                    <flux:sidebar.item
                        icon="tag"
                        :href="route('admin.categories.index')"
                        :current="request()->routeIs('admin.categories.*')"
                        wire:navigate
                        :class="$navItemClass"
                        data-test="sidebar-categories"
                    >
                        {{ __('Categories') }}
                    </flux:sidebar.item>
                @endif

                @if ($isSuperAdmin)
                    <flux:sidebar.item
                        icon="building-library"
                        :href="Route::has('super-admin.faculties.index') ? route('super-admin.faculties.index') : '#'"
                        :current="request()->routeIs('super-admin.faculties.*')"
                        wire:navigate
                        :class="$navItemClass"
                    >
                        {{ __('Faculties') }}
                    </flux:sidebar.item>

                    <flux:sidebar.item
                        icon="building-office"
                        :href="Route::has('super-admin.departments.index') ? route('super-admin.departments.index') : '#'"
                        :current="request()->routeIs('super-admin.departments.*')"
                        wire:navigate
                        :class="$navItemClass"
                    >
                        {{ __('Departments') }}
                    </flux:sidebar.item>

                    <flux:sidebar.item
                        icon="academic-cap"
                        :href="Route::has('super-admin.programs.index') ? route('super-admin.programs.index') : '#'"
                        :current="request()->routeIs('super-admin.programs.*')"
                        wire:navigate
                        :class="$navItemClass"
                    >
                        {{ __('Programs') }}
                    </flux:sidebar.item>

                    <flux:sidebar.item
                        icon="identification"
                        :href="route('super-admin.registration-formats.index')"
                        :current="request()->routeIs('super-admin.registration-formats.*')"
                        wire:navigate
                        :class="$navItemClass"
                        data-test="sidebar-registration-formats"
                    >
                        {{ __('Registration formats') }}
                    </flux:sidebar.item>
                @endif

                @can('viewAny', \App\Models\Office::class)
                    <flux:sidebar.item
                        icon="building-office-2"
                        :href="route('admin.offices.index')"
                        :current="request()->routeIs('admin.offices.*')"
                        wire:navigate
                        :class="$navItemClass"
                        data-test="sidebar-offices"
                    >
                        {{ __('Offices') }}
                    </flux:sidebar.item>
                @endcan

                <flux:sidebar.item
                    icon="calendar-days"
                    :href="route($routePrefix.'timetable.index')"
                    :current="request()->routeIs($routePrefix.'timetable.*')"
                    wire:navigate
                    :class="$navItemClass"
                >
                    {{ __('Timetable') }}
                </flux:sidebar.item>

                @can('viewAny', \App\Models\CounselingSchedule::class)
                    <flux:sidebar.item
                        icon="clock"
                        :href="route('admin.counseling-hours.index')"
                        :current="request()->routeIs('admin.counseling-hours.*')"
                        wire:navigate
                        :class="$navItemClass"
                        data-test="sidebar-counseling-hours"
                    >
                        {{ __('Counseling hours') }}
                    </flux:sidebar.item>
                @endcan

                @can('manage-student-emails')
                    <flux:sidebar.item
                        icon="envelope"
                        :href="route('admin.student-emails')"
                        :current="request()->routeIs('admin.student-emails')"
                        wire:navigate
                        :class="$navItemClass"
                        data-test="sidebar-student-emails"
                    >
                        {{ __('Student emails') }}
                    </flux:sidebar.item>
                @endcan

                    <flux:sidebar.item
                        icon="arrow-top-right-on-square"
                        :href="route('admin.registrar-settings')"
                        :current="request()->routeIs('admin.registrar-settings')"
                        wire:navigate
                        :class="$navItemClass"
                        data-test="sidebar-registrar-settings"
                    >
                        {{ __('Registrar') }}
                    </flux:sidebar.item>

                @endunless

                @if ($isReviewer)
                    <flux:sidebar.item
                        icon="megaphone"
                        :href="route($routePrefix.'announcements.index')"
                        :current="request()->routeIs($routePrefix.'announcements.*')"
                        wire:navigate
                        :class="$navItemClass"
                        data-test="sidebar-announcements"
                    >
                        {{ __('Announcements') }}
                    </flux:sidebar.item>
                @endif

                @if ($isReviewer)
                    <flux:sidebar.item
                        icon="calendar-days"
                        :href="route($staffRole->value.'.timetable.index')"
                        :current="request()->routeIs($staffRole->value.'.timetable.*')"
                        wire:navigate
                        :class="$navItemClass"
                        data-test="sidebar-timetable"
                    >
                        {{ __('Timetable') }}
                    </flux:sidebar.item>
                @endif

                <flux:sidebar.item
                    icon="bell"
                    :href="Route::has($routePrefix.'notifications.index') ? route($routePrefix.'notifications.index') : '#'"
                    :current="request()->routeIs($routePrefix.'notifications.*')"
                    wire:navigate
                    :class="$navItemClass"
                >
                    <span class="flex items-center gap-2">{{ __('Notifications') }}<livewire:notifications.sidebar-count /></span>
                </flux:sidebar.item>

                @if ($isSuperAdmin)
                    <flux:sidebar.item
                        icon="shield-check"
                        :href="Route::has('super-admin.audit-log.index') ? route('super-admin.audit-log.index') : '#'"
                        :current="request()->routeIs('super-admin.audit-log.*')"
                        wire:navigate
                        :class="$navItemClass"
                    >
                        {{ __('Audit Log') }}
                    </flux:sidebar.item>
                @endif

                @if (! $isSuperAdmin && ! $isReviewer)
                    <flux:sidebar.item
                        icon="cog"
                        :href="route('admin.settings.edit')"
                        :current="request()->routeIs('admin.settings.*')"
                        wire:navigate
                        :class="$navItemClass"
                        data-test="sidebar-settings"
                    >
                        {{ __('Settings') }}
                    </flux:sidebar.item>
                @endif

                @unless ($isSuperAdmin)
                    <flux:sidebar.item
                        icon="lifebuoy"
                        :href="route('support.index')"
                        :current="request()->routeIs('support.*')"
                        wire:navigate
                        :class="$navItemClass"
                        data-test="sidebar-contact-super-admin"
                    >
                        <livewire:support.sidebar-count :label="__('Help & Support')" />
                    </flux:sidebar.item>
                @endunless
            </flux:sidebar.nav>

            <flux:spacer />

            <x-staff-user-menu />
        </flux:sidebar>

        <flux:header class="border-b border-border bg-white">
            <flux:sidebar.toggle class="text-ink lg:hidden" icon="bars-2" />

            @unless ($isReviewer || $isSuperAdmin)
            <form
                action="{{ Route::has($routePrefix.'applications.index') ? route($routePrefix.'applications.index') : '#' }}"
                method="GET"
                class="ms-2 flex h-11 flex-1 basis-80 items-center gap-2.5 rounded-xl border border-border-input bg-[#FAF8F9] px-3.5 text-subtle sm:max-w-[520px]"
            >
                <flux:icon icon="magnifying-glass" variant="outline" class="size-4.5" />
                <label class="sr-only" for="admin-top-search">{{ __('Search') }}</label>
                <input
                    id="admin-top-search"
                    type="search"
                    name="search"
                    placeholder="{{ __('Search by application ID, student name or reg. no.') }}"
                    class="min-w-0 flex-1 border-0 bg-transparent font-sans text-sm text-ink outline-none placeholder:text-placeholder"
                />
            </form>
            @endunless

            <flux:spacer />

            <livewire:notifications.bell variant="light" />
        </flux:header>

        <flux:main container id="main-content" tabindex="-1">
            @if (auth()->user()?->googleAccount?->needs_reconnect)
                <div class="mb-5 flex flex-wrap items-center gap-3 rounded-[14px] border border-[#F2D49B] bg-[#FFF1D6] px-4 py-3 text-sm text-[#7A4A00]" role="alert" data-test="gmail-reconnect-banner">
                    <flux:icon icon="exclamation-triangle" variant="mini" class="size-5 shrink-0" />
                    <span class="flex-1">{{ __('Reconnect your Gmail. Google no longer accepts the portal\'s access, so your correspondence is saved but not emailed until you reconnect.') }}</span>
                    <flux:button size="sm" :href="route('google.connect')">{{ __('Reconnect Gmail') }}</flux:button>
                </div>
            @endif

            {{ $slot }}
        </flux:main>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts(["nonce" => Vite::cspNonce()])
    </body>
</html>
