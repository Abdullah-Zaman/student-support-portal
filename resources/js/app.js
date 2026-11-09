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

document.addEventListener('livewire:init', () => {
    window.Livewire.interceptRequest(({ onError, onFailure }) => {
        onError(({ response }) => sendReport({ kind: 'livewire', status: response?.status ?? 0 }));
        onFailure(() => sendReport({ kind: 'livewire', status: 0 }));
    });
});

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
