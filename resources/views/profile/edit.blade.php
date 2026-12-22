<x-layouts.app title="Profile">
    <div class="grid max-w-xl gap-6">
        <form method="POST" action="{{ route('profile.update') }}" class="card">
            @csrf
            @method('PUT')
            <h2 class="mb-4 text-lg font-semibold">Your details</h2>
            <x-field name="name" label="Name" :value="$user->name" autocomplete="name" required />
            <x-field name="email" type="email" label="Email" :value="$user->email" autocomplete="email" required />
            <x-field name="current_password" type="password" label="Current password" autocomplete="current-password" help="Needed only when you change your email address." />
            <x-timezone-select :value="$user->timezone" />
            <div class="mb-4">
                <label for="theme" class="block text-sm font-medium">Theme</label>
                <select id="theme" name="theme" class="field-input">
                    @foreach (['system' => 'Follow my device', 'light' => 'Light', 'dark' => 'Dark'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('theme', $user->theme) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <button class="btn-primary">Save profile</button>
        </form>

        <form method="POST" action="{{ route('profile.password') }}" class="card">
            @csrf
            @method('PUT')
            <h2 class="mb-4 text-lg font-semibold">Change password</h2>
            <x-field name="current_password" id="pw-current" type="password" label="Current password" autocomplete="current-password" required bag="password" />
            <x-field name="password" type="password" label="New password" autocomplete="new-password" required help="At least 12 characters." bag="password" />
            <x-field name="password_confirmation" type="password" label="Confirm new password" autocomplete="new-password" required bag="password" />
            <button class="btn-primary">Change password</button>
        </form>
    </div>
</x-layouts.app>
