<!DOCTYPE html>
<html lang="id" class="h-full bg-[#F7F8FA] text-[#18181B]">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#202127">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <link rel="icon" type="image/png" href="{{ asset('images/gayuhnet-icon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/gayuhnet-icon.png') }}">
    <link rel="manifest" href="/manifest.json">

    <title>{{ $title ?? config('app.name', 'ISP Auto-PSB') }}</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="min-h-full bg-[#F7F8FA] text-[#18181B] antialiased selection:bg-[#393681] selection:text-white">
    <a
        href="#main-content"
        class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-md focus:bg-[#393681] focus:px-4 focus:py-2.5 focus:text-xs focus:font-medium focus:text-white focus:shadow-lg">
        Lewati ke konten utama
    </a>

    <div id="main-content">
        @yield('content')
    </div>

    @stack('scripts')
</body>

</html>
