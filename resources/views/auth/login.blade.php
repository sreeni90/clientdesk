<x-layouts.guest title="Sign in">
    <form method="POST" action="{{ route('login.store') }}" class="card">
        @csrf
        <x-field name="email" type="email" label="Email" autocomplete="username" required autofocus />
        <x-field name="password" type="password" label="Password" autocomplete="current-password" required />
        <div class="mb-4 flex items-center gap-2">
            <input id="remember" name="remember" type="checkbox" value="1" class="h-5 w-5">
            <label for="remember" class="text-sm">Keep me signed in on this device</label>
        </div>
        <button class="btn-primary w-full">Sign in</button>
        <p class="mt-4 text-sm"><a class="link" href="{{ route('password.request') }}">Forgot your password?</a></p>
    </form>
</x-layouts.guest>
