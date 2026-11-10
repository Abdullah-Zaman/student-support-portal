// Reports uncaught JavaScript errors and failed Livewire requests to the
// portal so the Super Admin can see them. Only the message, the file path
// and the page path are sent, at most five reports per page view.
const reportEndpoint = '/monitoring/browser-report';
let reportsSent = 0;

function sendReport(payload) {
    if (reportsSent >= 5) {
        return;
    }

    reportsSent++;

    try {
        fetch(reportEndpoint, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ ...payload, page: window.location.pathname }),
            keepalive: true,
            credentials: 'same-origin',
        }).catch(() => {});
    } catch {
        // Reporting must never cause an error of its own.
    }
}

window.addEventListener('error', (event) => {
    sendReport({ kind: 'js', message: event.message, source: event.filename });
});

window.addEventListener('unhandledrejection', (event) => {
    sendReport({ kind: 'js', message: String(event.reason?.message ?? event.reason ?? ''), source: '' });
});

// Failed Livewire requests never show the framework's error dialog. A
// friendly toast is shown instead; the form on the page is left untouched
// so nothing the person typed is lost, and Retry repeats the last action.
let lastActionElement = null;

document.addEventListener(
    'click',
    (event) => {
        const target = event.target instanceof Element ? event.target.closest('button, a, [wire\\:click]') : null;

        if (target && !target.closest('[data-request-toast]')) {
            lastActionElement = target;
        }
    },
    true,
);

document.addEventListener('livewire:init', () => {
    window.Livewire.interceptRequest(({ onError, onFailure }) => {
        onError(({ response, preventDefault }) => {
            sendReport({ kind: 'livewire', status: response?.status ?? 0 });

            if (response?.status === 419) {
                window.dispatchEvent(new CustomEvent('request-expired'));
            } else {
                window.dispatchEvent(new CustomEvent('request-failed', { detail: { kind: navigator.onLine ? 'server' : 'offline' } }));
            }

            preventDefault();
        });
        onFailure(() => {
            sendReport({ kind: 'livewire', status: 0 });
            window.dispatchEvent(new CustomEvent('request-failed', { detail: { kind: 'offline' } }));
        });
    });
});

window.retryLastAction = () => {
    if (lastActionElement && lastActionElement.isConnected) {
        lastActionElement.click();
    }
};

// In-app back links go to the parent list, not to browser history. Just
// before the person leaves a page, its query string (filters, search, page)
// is remembered per page path, and every back link that points at that page
// gets it appended again.
const listStateKey = (path) => `list-state:${path}`;

function rememberListState() {
    try {
        if (window.location.search === '') {
            sessionStorage.removeItem(listStateKey(window.location.pathname));
        } else {
            sessionStorage.setItem(listStateKey(window.location.pathname), window.location.search);
        }
    } catch {
        // Session storage may be blocked; the link then opens the plain list.
    }
}

function restoreBackLinks() {
    document.querySelectorAll('a[data-back-link]').forEach((link) => {
        try {
            const url = new URL(link.getAttribute('data-base-href') ?? link.href, window.location.origin);
            link.setAttribute('data-base-href', url.pathname);
            const saved = sessionStorage.getItem(listStateKey(url.pathname));

            link.href = url.pathname + (saved ?? '');
        } catch {
            // Keep the plain link.
        }
    });
}

document.addEventListener('livewire:navigate', rememberListState);
document.addEventListener('livewire:navigated', restoreBackLinks);
document.addEventListener('DOMContentLoaded', restoreBackLinks);

// Live password checklist and strength meter for every form that sets a
// password. The two checks mirror the server rules (length and no name or
// email inside the password); the strength meter is only guidance. The
// "breached password" check can only run on the server.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('passwordGuard', (config = {}) => ({
        password: '',
        name: config.name ?? '',
        email: config.email ?? '',
        optional: config.optional ?? false,
        minimumLength: 10,

        init() {
            this.read();
        },

        read() {
            const value = (selector) => this.$root.querySelector(selector)?.value;

            this.password = value('[data-pw-password]') ?? this.password;
            this.name = value('[data-pw-name]') ?? this.name;
            this.email = value('[data-pw-email]') ?? this.email;
        },

        get hasPassword() {
            return this.password !== '';
        },

        get lengthOk() {
            return this.password.length >= this.minimumLength;
        },

        get identityOk() {
            if (!this.hasPassword) {
                return false;
            }

            const password = this.password.toLowerCase();
            const email = this.email.trim().toLowerCase();
            const parts = [email, email.split('@')[0], ...this.name.trim().toLowerCase().split(/\s+/)];

            return !parts.some((part) => part.length >= 3 && password.includes(part));
        },

        get canSubmit() {
            return (this.lengthOk && this.identityOk) || (this.optional && !this.hasPassword);
        },

        get score() {
            const password = this.password;

            return [
                password.length >= this.minimumLength,
                password.length >= 14,
                /[a-z]/.test(password) && /[A-Z]/.test(password),
                /\d/.test(password),
                /[^A-Za-z0-9]/.test(password),
            ].filter(Boolean).length;
        },

        get strengthLabel() {
            return this.score >= 4 ? 'Strong' : this.score === 3 ? 'Fair' : 'Weak';
        },

        get strengthColor() {
            return this.score >= 4 ? 'bg-green-600' : this.score === 3 ? 'bg-amber-500' : 'bg-red-500';
        },

        get strengthBars() {
            return this.score >= 4 ? 3 : this.score === 3 ? 2 : 1;
        },
    }));
});

// Mobile drawer (the Flux sidebar below the lg breakpoint): focus moves into
// the drawer when it opens, Escape closes it, and focus returns to the menu
// button that opened it. Flux reflects its state in data attributes.
let drawerWasOpen = false;
let drawerOpener = null;
let leavingPage = false;

const openDrawerSelector = 'ui-sidebar[data-flux-sidebar-on-mobile]:not([data-flux-sidebar-collapsed-mobile])';

document.addEventListener(
    'click',
    (event) => {
        const toggle = event.target instanceof Element ? event.target.closest('[data-flux-sidebar-toggle]') : null;

        if (toggle) {
            drawerOpener = toggle;
        }
    },
    true,
);

document.addEventListener('livewire:navigate', () => {
    leavingPage = true;
});

document.addEventListener('livewire:navigated', () => {
    leavingPage = false;
    drawerWasOpen = false;
});

function syncDrawerFocus() {
    const drawer = document.querySelector(openDrawerSelector);
    const isOpen = drawer !== null;

    if (isOpen === drawerWasOpen) {
        return;
    }

    drawerWasOpen = isOpen;

    if (isOpen) {
        drawerOpener = drawerOpener ?? document.activeElement;
        const target = drawer.querySelector('a[href], button:not([disabled]), input:not([disabled])');

        (target ?? drawer).focus?.({ preventScroll: true });

        return;
    }

    if (leavingPage) {
        return;
    }

    const opener = drawerOpener?.isConnected ? drawerOpener : document.querySelector('[data-flux-sidebar-toggle]');

    opener?.focus?.({ preventScroll: true });
}

new MutationObserver(syncDrawerFocus).observe(document.documentElement, {
    attributes: true,
    attributeFilter: ['data-flux-sidebar-collapsed-mobile', 'data-flux-sidebar-on-mobile'],
    subtree: true,
});

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && document.querySelector(openDrawerSelector)) {
        event.preventDefault();
        document.dispatchEvent(new CustomEvent('flux-sidebar-toggle'));
    }
});
