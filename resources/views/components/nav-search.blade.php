<div
    class="mb-1.5 px-1"
    x-data="{
        query: '',
        mac: /Mac|iPhone|iPad/.test(navigator.platform),
        items() {
            return [...($root.closest('ui-sidebar') ?? document).querySelectorAll('[data-flux-sidebar-item]')];
        },
        wrapper(item) {
            return item.closest('ui-tooltip') ?? item;
        },
        filter() {
            const term = this.query.trim().toLowerCase();
            this.items().forEach((item) => {
                this.wrapper(item).style.display = term !== '' && !item.textContent.toLowerCase().includes(term) ? 'none' : '';
            });
        },
        openFirst() {
            if (this.query.trim() === '') {
                return;
            }
            const match = this.items().find((item) => this.wrapper(item).style.display !== 'none');
            if (match) {
                match.click();
            }
        },
        close() {
            this.query = '';
            this.filter();
            $refs.input.blur();
        },
        focusSearch() {
            if (! $refs.input.offsetParent) {
                window.dispatchEvent(new CustomEvent('flux-sidebar-toggle'));
            }
            setTimeout(() => {
                $refs.input.focus();
                $refs.input.select();
            }, 60);
        },
    }"
    x-on:keydown.window="if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') { event.preventDefault(); focusSearch(); }"
    data-test="nav-search"
>
    <label class="sr-only" for="nav-search-input">{{ __('Search the menu') }}</label>
    <div class="flex h-9 items-center gap-2 rounded-lg bg-white/10 px-2.5 text-white/70 focus-within:bg-white/15 focus-within:ring-1 focus-within:ring-white/40">
        <flux:icon icon="magnifying-glass" variant="micro" class="size-4 shrink-0" />
        <input
            id="nav-search-input"
            x-ref="input"
            x-model="query"
            x-on:input="filter()"
            x-on:keydown.enter.prevent="openFirst()"
            x-on:keydown.escape="close()"
            type="search"
            autocomplete="off"
            placeholder="{{ __('Search menu') }}"
            class="min-w-0 flex-1 border-0 bg-transparent p-0 font-sans text-sm text-white outline-none placeholder:text-white/60 focus:ring-0"
        />
        <kbd class="hidden shrink-0 rounded border border-white/25 px-1.5 text-[11px] leading-5 text-white/60 sm:inline" x-text="mac ? '⌘K' : 'Ctrl K'">Ctrl K</kbd>
    </div>
</div>
