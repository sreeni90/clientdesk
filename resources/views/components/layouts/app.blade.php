@props(['title' => null])
@php
    $user = auth()->user();
    $workspace = $currentWorkspace ?? null;
    $role = $currentRole ?? null;
    $links = [];
    if ($workspace) {
        $links[] = ['Today', route('today', $workspace->slug), request()->routeIs('today')];
        $links[] = ['Contacts', route('contacts.index', $workspace->slug), request()->routeIs('contacts.*', 'companies.*', 'imports.*')];
        $links[] = ['Pipeline', route('pipeline.index', $workspace->slug), request()->routeIs('pipeline.*', 'deals.*')];
        $links[] = ['Reports', route('reports.index', $workspace->slug), request()->routeIs('reports.*')];
        $links[] = ['Overview', route('workspaces.show', $workspace->slug), request()->routeIs('workspaces.show')];
        $links[] = ['Members', route('workspaces.members', $workspace->slug), request()->routeIs('workspaces.members')];
        $links[] = ['Files', route('files.index', $workspace->slug), request()->routeIs('files.*')];
        if ($role && $role->atLeast(\App\Enums\Role::Manager)) {
            $links[] = ['Portal and email', route('connections.show', $workspace->slug), request()->routeIs('connections.*')];
            $links[] = ['Activity', route('activity.index', $workspace->slug), request()->routeIs('activity.*')];
            $links[] = ['Settings', route('workspaces.settings', $workspace->slug), request()->routeIs('workspaces.settings')];
        }
    }
    $workspaces = $user?->workspaces()->get() ?? collect();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ? $title.' · ' : '' }}{{ $workspace ? $workspace->name.' · ' : '' }}{{ config('app.name') }}</title>
    <x-theme-script />
    <x-assets />
</head>
<body class="min-h-screen bg-zinc-50 text-zinc-900 antialiased dark:bg-zinc-900 dark:text-zinc-100">
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-2 focus:top-2 focus:z-50 focus:rounded focus:bg-white focus:px-3 focus:py-2 focus:text-zinc-900">Skip to main content</a>

    <header class="border-b border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-800">
        <div class="mx-auto flex max-w-5xl flex-wrap items-center gap-3 px-4 py-3">
            <a href="{{ route('dashboard') }}" class="mr-auto font-semibold">{{ config('app.name') }}</a>

            {{-- Mobile navigation: a native disclosure works with keyboard and without scripts. --}}
            <details class="w-full sm:hidden" id="mobile-nav">
                <summary class="btn-secondary w-full cursor-pointer list-none">Menu</summary>
                <nav aria-label="Main" class="mt-2 grid gap-1">
                    @foreach ($links as [$label, $href, $active])
                        <a href="{{ $href }}" class="rounded px-3 py-3 {{ $active ? 'bg-zinc-100 font-semibold dark:bg-zinc-700' : '' }}" @if ($active) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                    <a href="{{ route('profile.edit') }}" class="rounded px-3 py-3" @if (request()->routeIs('profile.*')) aria-current="page" @endif>Profile</a>
                    @if ($user?->is_operator)
                        <a href="{{ route('operator.show') }}" class="rounded px-3 py-3" @if (request()->routeIs('operator.*')) aria-current="page" @endif>Installation</a>
                    @endif
                    <form method="POST" action="{{ route('logout') }}">@csrf<button class="w-full rounded px-3 py-3 text-left">Sign out</button></form>
                </nav>
            </details>

            <nav aria-label="Account" class="hidden items-center gap-4 text-sm sm:flex">
                <a href="{{ route('profile.edit') }}" class="hover:underline" @if (request()->routeIs('profile.*')) aria-current="page" @endif>Profile</a>
                @if ($user?->is_operator)
                    <a href="{{ route('operator.show') }}" class="hover:underline" @if (request()->routeIs('operator.*')) aria-current="page" @endif>Installation</a>
                @endif
                <form method="POST" action="{{ route('logout') }}">@csrf<button class="hover:underline">Sign out</button></form>
            </nav>
        </div>

        @if ($workspace)
            <div class="mx-auto hidden max-w-5xl items-center gap-4 px-4 pb-3 sm:flex">
                <nav aria-label="Workspace" class="flex flex-wrap gap-1 text-sm">
                    @foreach ($links as [$label, $href, $active])
                        <a href="{{ $href }}" class="rounded px-3 py-2 {{ $active ? 'bg-zinc-100 font-semibold dark:bg-zinc-700' : 'hover:bg-zinc-50 dark:hover:bg-zinc-700' }}" @if ($active) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                </nav>
            </div>
        @endif
    </header>

    @if ($workspaces->count() > 1 && $workspace)
        <div class="mx-auto max-w-5xl px-4 pt-4">
            <form method="POST" action="{{ route('workspaces.switch') }}" class="flex flex-wrap items-end gap-2">
                @csrf
                <div>
                    <label for="workspace-switch" class="block text-sm font-medium">Workspace</label>
                    <select id="workspace-switch" name="workspace" class="field-input">
                        @foreach ($workspaces as $item)
                            <option value="{{ $item->slug }}" @selected($item->id === $workspace->id)>{{ $item->name }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="btn-secondary">Switch</button>
            </form>
        </div>
    @endif

    <main id="main" class="mx-auto max-w-5xl px-4 py-6">
        @if ($title)
            <h1 class="mb-4 text-2xl font-semibold break-words">{{ $title }}</h1>
        @endif
        <x-status />
        {{ $slot }}
    </main>
</body>
</html>
