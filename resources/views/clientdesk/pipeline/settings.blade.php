<x-layouts.app title="Stages and currency">
    <form method="POST" action="{{ route('pipeline.update', $workspace->slug) }}" class="card mb-6 max-w-2xl">
        @csrf
        @method('PUT')
        <x-field name="name" label="Pipeline name" :value="$pipeline->name" required maxlength="80" />
        <x-select-field name="currency" label="Currency for every deal" :value="$pipeline->currency" :options="array_combine($currencies, $currencies)"
            :help="$currencyLocked ? 'Locked: deals already have amounts in '.$pipeline->currency.'.' : 'All amounts and totals use this one currency.'" />
        <button class="btn-primary">Save pipeline</button>
    </form>

    <section class="card mb-6" aria-labelledby="stages-heading">
        <h2 id="stages-heading" class="mb-3 text-lg font-semibold">Stages</h2>
        @error('stage')
            <p role="alert" class="mb-3 text-red-700 dark:text-red-300">{{ $message }}</p>
        @enderror
        <ol class="divide-y divide-zinc-100 dark:divide-zinc-700">
            @foreach ($stages as $stage)
                <li class="py-3">
                    <form method="POST" action="{{ route('stages.update', [$workspace->slug, $stage->id]) }}" class="flex flex-wrap items-end gap-2">
                        @csrf
                        @method('PUT')
                        <div class="min-w-0 flex-1">
                            <label for="stage-label-{{ $stage->id }}" class="block text-sm font-medium">{{ $stage->isOpen() ? 'Open stage' : ucfirst($stage->kind).' outcome' }} · {{ $stage->deals_count }} {{ \Illuminate\Support\Str::plural('deal', $stage->deals_count) }}</label>
                            <input id="stage-label-{{ $stage->id }}" name="label" value="{{ $stage->label }}" required maxlength="60" class="field-input">
                        </div>
                        <button class="btn-secondary" aria-label="Rename {{ $stage->label }}">Rename</button>
                    </form>
                    @if ($stage->isOpen())
                        <div class="mt-2 flex flex-wrap gap-2">
                            @foreach (['up' => 'Move up', 'down' => 'Move down'] as $dir => $label)
                                <form method="POST" action="{{ route('stages.move', [$workspace->slug, $stage->id]) }}">
                                    @csrf
                                    <input type="hidden" name="direction" value="{{ $dir }}">
                                    <button class="btn-secondary" aria-label="{{ $label }}: {{ $stage->label }}">{{ $label }}</button>
                                </form>
                            @endforeach
                            <form method="POST" action="{{ route('stages.destroy', [$workspace->slug, $stage->id]) }}">
                                @csrf
                                @method('DELETE')
                                <button class="btn-secondary" aria-label="Remove {{ $stage->label }}">Remove</button>
                            </form>
                        </div>
                    @endif
                </li>
            @endforeach
        </ol>
    </section>

    <form method="POST" action="{{ route('stages.store', $workspace->slug) }}" class="card max-w-2xl">
        @csrf
        <x-field name="label" id="new-stage" label="New open stage" required maxlength="60" />
        <button class="btn-primary">Add stage</button>
    </form>
</x-layouts.app>
