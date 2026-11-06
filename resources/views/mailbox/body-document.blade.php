<!DOCTYPE html>
<html lang="en">
<head>
    {{-- Tells the development browser-log injector to leave this untrusted-content frame alone. --}}
    <meta name="browser-logger-active" content="skip">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <meta name="color-scheme" content="light">
    <title>{{ __('Email') }}</title>
    <style>
        :root { color-scheme: light; }
        body { margin: 0; padding: 4px; font: 14px/1.55 'Plus Jakarta Sans', system-ui, sans-serif; color: #1F1A1E; background: #fff; overflow-wrap: anywhere; }
        a { color: #875A7B; }
        img { max-width: 100%; height: auto; }
        table { max-width: 100%; }
        blockquote { margin: 0 0 0 4px; padding-left: 12px; border-left: 3px solid #E7E2E5; color: #5F5660; }
        pre { white-space: pre-wrap; font: inherit; margin: 0; }
        .note { color: #5F5660; }
    </style>
</head>
<body>{!! $body !!}
@if ($nonce)
<script nonce="{{ $nonce }}">
    (function () {
        var last = 0;
        function report() {
            var height = Math.ceil(document.body.getBoundingClientRect().height);
            if (height !== last) {
                last = height;
                parent.postMessage({ type: 'mailbox-height', height: height }, '*');
            }
        }
        window.addEventListener('load', report);
        window.addEventListener('resize', report);
        if (window.ResizeObserver) { new ResizeObserver(report).observe(document.body); }
        report();
    })();
</script>
@endif
</body>
</html>
