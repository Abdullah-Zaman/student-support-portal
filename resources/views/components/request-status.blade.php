<div
    x-data="{
        offline: ! navigator.onLine,
        toast: null,
        timer: null,
        show(kind) {
            this.toast = kind;
            clearTimeout(this.timer);
            this.timer = setTimeout(() => (this.toast = null), 15000);
        },
        retry() {
            this.toast = null;
            window.retryLastAction();
        },
    }"
    x-on:online.window="offline = false"
    x-on:offline.window="offline = true"
    x-on:request-failed.window="show($event.detail?.kind ?? 'server')"
    x-on:request-expired.window="show('expired')"
    data-request-toast
>
    <div
        x-show="offline"
        x-cloak
        role="alert"
        class="fixed inset-x-0 top-0 z-[60] bg-amber-100 px-4 py-2 text-center text-sm font-semibold text-amber-900"
    >
        {{ __('You are offline. Your changes are kept on this page. We will be back as soon as your connection returns.') }}
    </div>

    <div
        x-show="toast"
        x-cloak
        x-transition
        role="alert"
        aria-live="assertive"
        class="fixed inset-x-4 bottom-4 z-[60] mx-auto flex max-w-md flex-col gap-3 rounded-[14px] border border-[#E7E2E5] bg-white p-4 shadow-lg sm:flex-row sm:items-center"
    >
        <p class="m-0 flex-1 text-sm text-ink-soft" x-show="toast === 'offline'">
            {{ __('You\'re offline. Your changes are still here.') }}
        </p>
        <p class="m-0 flex-1 text-sm text-ink-soft" x-show="toast === 'server'">
            {{ __('Something went wrong on our side. Your changes are still here. We\'ve been notified.') }}
        </p>
        <p class="m-0 flex-1 text-sm text-ink-soft" x-show="toast === 'expired'">
            {{ __('This page expired. Refresh to continue.') }}
        </p>
        <div class="flex gap-2">
            <button type="button" x-show="toast === 'offline' || toast === 'server'" x-on:click="retry()" class="rounded-lg bg-plum px-3.5 py-2 text-sm font-semibold text-white">
                {{ __('Retry') }}
            </button>
            <button type="button" x-show="toast === 'expired'" x-on:click="window.location.reload()" class="rounded-lg bg-plum px-3.5 py-2 text-sm font-semibold text-white">
                {{ __('Refresh') }}
            </button>
            <button type="button" x-on:click="toast = null" class="rounded-lg px-3 py-2 text-sm font-semibold text-muted">
                {{ __('Dismiss') }}
            </button>
        </div>
    </div>
</div>
