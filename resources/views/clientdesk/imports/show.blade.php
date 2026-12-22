@php
    $labels = ['insert' => 'Will be added', 'skip' => 'Will be skipped', 'reject' => 'Rejected', 'inserted' => 'Added', 'skipped' => 'Skipped', 'rejected' => 'Rejected'];
    $preview = $import->preview_json;
    $result = $import->result_json;
@endphp
<x-layouts.app :title="'Import: '.$import->original_name">
    @error('import')
        <div role="alert" class="mb-4 rounded-md border border-red-300 bg-red-50 p-3 text-sm text-red-900 dark:border-red-700 dark:bg-red-950 dark:text-red-100">{{ $message }}</div>
    @enderror

    @if ($import->status === 'applied')
        <section class="card mb-6" aria-labelledby="result-heading">
            <h2 id="result-heading" class="mb-3 text-lg font-semibold">Result</h2>
            <dl class="mb-4 grid grid-cols-2 gap-4 sm:grid-cols-4">
                @foreach (['inserted' => 'Added', 'skipped' => 'Skipped', 'rejected' => 'Rejected', 'total' => 'Rows in file'] as $key => $label)
                    <div><dt class="text-sm text-zinc-600 dark:text-zinc-400">{{ $label }}</dt><dd class="text-2xl font-semibold">{{ $result['counts'][$key] }}</dd></div>
                @endforeach
            </dl>
            <p class="mb-3 text-sm">Applied {{ $import->applied_at->timezone(auth()->user()->timezone ?: 'UTC')->format('j M Y, H:i') }}. The uploaded file has been deleted.</p>
            <ol class="divide-y divide-zinc-100 dark:divide-zinc-700">
                @foreach ($result['rows'] as $row)
                    <li class="py-2 break-words">
                        <span class="text-sm text-zinc-600 dark:text-zinc-400">Row {{ $row['line'] }} · {{ $labels[$row['outcome']] }}</span><br>
                        @if (! empty($row['contact_id']))
                            <a class="link" href="{{ route('contacts.show', [$workspace->slug, $row['contact_id']]) }}">{{ $row['name'] }}</a>
                        @else
                            {{ $row['name'] ?: '(no name)' }}
                        @endif
                        <span class="break-all">{{ $row['email'] }}</span>
                        @if ($row['reason']) <span class="block text-sm">{{ $row['reason'] }}</span> @endif
                    </li>
                @endforeach
            </ol>
        </section>
    @elseif ($import->status !== 'previewed' || $import->isExpired())
        <section class="card">
            <p class="mb-3">This preview {{ $import->status === 'rejected' ? 'was stopped because the file changed after it was previewed' : 'has expired' }}. The uploaded file has been deleted.</p>
            <a class="btn-primary" href="{{ route('imports.create', $workspace->slug) }}">Upload the file again</a>
        </section>
    @else
        <form method="POST" action="{{ route('imports.mapping', [$workspace->slug, $import->id]) }}" class="card mb-6">
            @csrf
            @method('PUT')
            <h2 class="mb-3 text-lg font-semibold">1. Match the columns</h2>
            @foreach ($preview['mapping_errors'] as $problem)
                <p class="mb-2 text-red-700 dark:text-red-300">{{ $problem }}</p>
            @endforeach
            <div class="grid gap-x-4 sm:grid-cols-2">
                @foreach ($fields as $field => $label)
                    <x-select-field :name="'mapping['.$field.']'" :id="'map-'.$field" :label="$label.(in_array($field, ['name', 'email']) ? '' : ' (optional)')"
                        :value="$import->mapping_json[$field] ?? ''" placeholder="Not in this file"
                        :options="collect($preview['header'])->mapWithKeys(fn ($h, $i) => [$i => $h !== '' ? $h : 'Column '.($i + 1)])->all()" />
                @endforeach
                <x-select-field name="assign_to_id" label="Owner of the new contacts" :value="$import->assign_to_id" :options="$members->pluck('name', 'id')->all()" />
            </div>
            <button class="btn-secondary">Update preview</button>
        </form>

        <form method="POST" action="{{ route('imports.apply', [$workspace->slug, $import->id]) }}" class="card">
            @csrf
            <input type="hidden" name="token" value="{{ $import->previewToken() }}">
            <h2 class="mb-3 text-lg font-semibold">2. Check the preview</h2>
            <dl class="mb-4 grid grid-cols-2 gap-4 sm:grid-cols-4">
                @foreach (['insert' => 'To add', 'skip' => 'To skip', 'reject' => 'Rejected', 'total' => 'Rows in file'] as $key => $label)
                    <div><dt class="text-sm text-zinc-600 dark:text-zinc-400">{{ $label }}</dt><dd class="text-2xl font-semibold">{{ $preview['counts'][$key] }}</dd></div>
                @endforeach
            </dl>
            <p class="mb-3 text-sm">Tick "Leave out" on any row you do not want. Duplicates are checked again when you confirm. This preview expires {{ $import->expires_at->diffForHumans() }}.</p>
            <ol class="mb-4 divide-y divide-zinc-100 dark:divide-zinc-700">
                @foreach ($preview['rows'] as $row)
                    <li class="py-2 break-words">
                        <span class="text-sm text-zinc-600 dark:text-zinc-400">Row {{ $row['line'] }} · {{ $labels[$row['outcome']] }}</span><br>
                        {{ $row['name'] ?: '(no name)' }} <span class="break-all">{{ $row['email'] ?: '(no email)' }}</span>
                        @if ($row['company']) · {{ $row['company'] }} @endif
                        @if ($row['reason']) <span class="block text-sm font-medium">{{ $row['reason'] }}</span> @endif
                        @if ($row['outcome'] === 'insert')
                            <span class="mt-1 flex items-center gap-2">
                                <input type="checkbox" id="skip-{{ $row['line'] }}" name="skip[]" value="{{ $row['line'] }}" class="h-5 w-5">
                                <label for="skip-{{ $row['line'] }}" class="text-sm">Leave out row {{ $row['line'] }}</label>
                            </span>
                        @endif
                    </li>
                @endforeach
            </ol>
            <button class="btn-primary" @disabled($preview['mapping_errors'] !== [] || $preview['counts']['insert'] === 0)>Confirm the preview</button>
        </form>
    @endif
</x-layouts.app>
