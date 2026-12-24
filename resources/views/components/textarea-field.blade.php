@props(['name', 'label', 'value' => null, 'help' => null, 'id' => null, 'bag' => 'default', 'rows' => 4])
@php
    $id = $id ?? 'field-'.str_replace(['[', ']', '.'], '-', $name);
    $error = $errors->getBag($bag)->first($name);
    // Old input refills only the form that was sent (see the field component).
    $refill = $bag === 'default'
        ? collect($errors->getBags())->except('default')->every(fn ($b) => $b->isEmpty())
        : $errors->getBag($bag)->any();
    $describedBy = trim(($error ? $id.'-error ' : '').($help ? $id.'-help' : ''));
@endphp
<div class="mb-4">
    <label for="{{ $id }}" class="block text-sm font-medium text-zinc-800 dark:text-zinc-200">{{ $label }}</label>
    <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $rows }}"
        @if ($error) aria-invalid="true" @endif
        @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
        {{ $attributes->merge(['class' => 'field-input']) }}>{{ $refill ? old($name, $value) : $value }}</textarea>
    @if ($help)
        <p id="{{ $id }}-help" class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">{{ $help }}</p>
    @endif
    @if ($error)
        <p id="{{ $id }}-error" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $error }}</p>
    @endif
</div>
