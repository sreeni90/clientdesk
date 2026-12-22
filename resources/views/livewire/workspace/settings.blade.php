<form wire:submit="save" class="card">
    <h2 class="mb-4 text-lg font-semibold">Workspace details</h2>
    @if ($status)
        <div role="status" class="mb-4 rounded-md border border-green-300 bg-green-50 p-3 text-sm text-green-900 dark:border-green-700 dark:bg-green-950 dark:text-green-100">{{ $status }}</div>
    @endif
    <div class="mb-4">
        <label for="ws-name" class="block text-sm font-medium">Name</label>
        <input id="ws-name" wire:model="name" class="field-input" maxlength="120" required>
        @error('name') <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
    </div>
    <div class="mb-4">
        <label for="ws-timezone" class="block text-sm font-medium">Timezone</label>
        <select id="ws-timezone" wire:model="timezone" class="field-input">
            @foreach ($timezones as $tz)
                <option value="{{ $tz }}">{{ $tz }}</option>
            @endforeach
        </select>
        @error('timezone') <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
    </div>
    <div class="mb-4">
        <label for="ws-locale" class="block text-sm font-medium">Language</label>
        <select id="ws-locale" wire:model="locale" class="field-input">
            <option value="en">English</option>
        </select>
    </div>
    <button type="submit" class="btn-primary">Save</button>
</form>
