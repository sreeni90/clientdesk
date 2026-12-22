@if (session('status'))
    <div role="status" class="mb-4 rounded-md border border-green-300 bg-green-50 p-3 text-sm text-green-900 dark:border-green-700 dark:bg-green-950 dark:text-green-100">
        {{ session('status') }}
    </div>
@endif
@php($messages = collect($errors->getBags())->flatMap(fn ($bag) => $bag->all())->unique())
@if ($messages->isNotEmpty())
    <div role="alert" class="mb-4 rounded-md border border-red-300 bg-red-50 p-3 text-sm text-red-900 dark:border-red-700 dark:bg-red-950 dark:text-red-100">
        <p class="font-semibold">Please check the form.</p>
        <ul class="mt-1 list-disc pl-5">
            @foreach ($messages as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
