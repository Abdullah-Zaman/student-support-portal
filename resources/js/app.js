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
