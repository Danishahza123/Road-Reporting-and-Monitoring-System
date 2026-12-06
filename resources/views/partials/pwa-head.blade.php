{{-- Progressive Web App: manifest, icons, theme colour and service worker. --}}
{{-- use-credentials: InfinityFree's visitor check needs its cookie on the manifest request. --}}
<link rel="manifest" href="{{ asset('manifest.json') }}" crossorigin="use-credentials">
<meta name="theme-color" content="#11182a">
<meta name="application-name" content="Road Report">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Road Report">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
<link rel="icon" href="{{ asset('icons/icon.svg') }}" type="image/svg+xml">
<link rel="apple-touch-icon" href="{{ asset('icons/apple-touch-icon.png') }}">
<script src="{{ asset('pwa.js') }}?v={{ filemtime(public_path('pwa.js')) }}" data-sw="{{ asset('sw.js') }}" defer></script>
