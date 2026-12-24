@props(['title' => null, 'workspace', 'signedIn' => false])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="strict-origin-when-cross-origin">
    <meta name="robots" content="noindex">
    <title>{{ $title ? $title.' · ' : '' }}{{ $workspace->name }} customer portal</title>
    <x-theme-script />
    <x-assets />
</head>
<body class="min-h-screen bg-zinc-50 text-zinc-900 antialiased dark:bg-zinc-900 dark:text-zinc-100">
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-2 focus:top-2 focus:z-50 focus:rounded focus:bg-white focus:px-3 focus:py-2 focus:text-zinc-900">Skip to main content</a>
    <header class="border-b border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-800">
        <div class="mx-auto flex max-w-3xl flex-wrap items-center gap-3 px-4 py-3">
            <p class="mr-auto min-w-0 break-words font-semibold">{{ $workspace->name }} <span class="font-normal text-zinc-600 dark:text-zinc-400">customer portal</span></p>
            @if ($signedIn)
                <form method="POST" action="{{ route('portal.leave', $workspace->slug) }}">@csrf<button class="btn-secondary">Sign out</button></form>
            @endif
        </div>
    </header>
    <main id="main" class="mx-auto max-w-3xl px-4 py-6">
        @if ($title)
            <h1 class="mb-4 text-2xl font-semibold break-words">{{ $title }}</h1>
        @endif
        <x-status />
        {{ $slot }}
    </main>
</body>
</html>
