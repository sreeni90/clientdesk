<x-layouts.portal title="Sign in" :workspace="$workspace">
    @if ($settings->portal_welcome)
        <p class="card mb-6 whitespace-pre-line break-words">{{ $settings->portal_welcome }}</p>
    @endif
    <form method="POST" action="{{ route('portal.link', $workspace->slug) }}" class="card max-w-md">
        @csrf
        <p class="mb-4">Enter the email address {{ $workspace->name }} has for you. We will email you a link that signs you in once. There is no password.</p>
        <x-field name="email" label="Email" type="email" required maxlength="254" autocomplete="email" />
        <button class="btn-primary">Email me a sign-in link</button>
    </form>
</x-layouts.portal>
