@props(['name' => 'timezone', 'label' => 'Timezone', 'value' => 'UTC', 'id' => null])
@php($id = $id ?? 'field-'.$name)
<div class="mb-4">
    <label for="{{ $id }}" class="block text-sm font-medium text-zinc-800 dark:text-zinc-200">{{ $label }}</label>
    <select id="{{ $id }}" name="{{ $name }}" {{ $attributes->merge(['class' => 'field-input']) }}>
        @foreach (\DateTimeZone::listIdentifiers() as $tz)
            <option value="{{ $tz }}" @selected(old($name, $value) === $tz)>{{ $tz }}</option>
        @endforeach
    </select>
    @error($name)
        <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
    @enderror
</div>
