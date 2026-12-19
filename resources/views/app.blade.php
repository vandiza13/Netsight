<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, interactive-widget=resizes-content">
    <meta name="description" content="NETSIGHT — NOC Dynamic Traffic & Latency Inspection System">
    <meta name="theme-color" content="#0f1115">
    <meta name="color-scheme" content="dark light">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Netsight">
    <title>Netsight by Vandiza Tech</title>
    <link rel="icon" type="image/x-icon" href="/favicon.ico">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="apple-touch-icon" href="/icons/icon-192.png">
    <script>
        window.APP_CONFIG = {
            env: '{{ config('app.env') }}',
            showDemoButton: {{ env('SHOW_DEMO_BUTTON', false) ? 'true' : 'false' }}
        };
    </script>
    @vite(['resources/js/app.ts', 'resources/js/assets/main.css'])
</head>
<body>
    <div id="app"></div>
</body>
</html>
