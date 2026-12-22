@props(['title' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="strict-origin-when-cross-origin">
    <title>{{ $title ? $title.' · ' : '' }}{{ config('app.name') }}</title>
    <x-theme-script />
    <x-assets />
</head>
<body class="min-h-screen bg-zinc-50 text-zinc-900 antialiased dark:bg-zinc-900 dark:text-zinc-100">
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-2 focus:top-2 focus:z-50 focus:rounded focus:bg-white focus:px-3 focus:py-2 focus:text-zinc-900">Skip to main content</a>
    <header class="mx-auto flex max-w-md items-center justify-between px-4 pt-8">
        <a href="{{ url('/') }}" class="text-lg font-semibold">{{ config('app.name') }}</a>
    </header>
    <main id="main" class="mx-auto max-w-md px-4 py-8">
        @if ($title)
            <h1 class="mb-6 text-2xl font-semibold break-words">{{ $title }}</h1>
        @endif
        <x-status />
        {{ $slot }}
    </main>
</body>
</html>
