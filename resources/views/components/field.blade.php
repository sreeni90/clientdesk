@props(['name', 'label', 'type' => 'text', 'value' => null, 'help' => null, 'id' => null, 'bag' => 'default'])
@php
    $id = $id ?? 'field-'.str_replace(['[', ']', '.'], '-', $name);
    // A page with two forms keeps each form's errors in its own bag, so a
    // message shows only beside the field that caused it.
    $error = $errors->getBag($bag)->first($name);
    // Old input belongs to the form that was sent: a form with its own bag
    // refills only when that bag has errors, the default bag only when no
    // named bag does.
    $refill = $bag === 'default'
        ? collect($errors->getBags())->except('default')->every(fn ($b) => $b->isEmpty())
        : $errors->getBag($bag)->any();
    $describedBy = trim(($error ? $id.'-error ' : '').($help ? $id.'-help' : ''));
@endphp
<div class="mb-4">
    <label for="{{ $id }}" class="block text-sm font-medium text-zinc-800 dark:text-zinc-200">{{ $label }}</label>
    <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}"
        @if ($type !== 'password') value="{{ $refill ? old($name, $value) : $value }}" @endif
        @if ($error) aria-invalid="true" @endif
        @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
        {{ $attributes->merge(['class' => 'field-input']) }}>
    @if ($help)
        <p id="{{ $id }}-help" class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">{{ $help }}</p>
    @endif
    @if ($error)
        <p id="{{ $id }}-error" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $error }}</p>
    @endif
</div>
