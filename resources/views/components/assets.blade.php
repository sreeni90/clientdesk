{{-- Pages still render (unstyled) if compiled assets are missing, so the installer can report it. --}}
@if (app()->runningUnitTests() || is_file(public_path('hot')) || is_file(public_path('build/manifest.json')))
    @vite(['resources/css/app.css', 'resources/js/app.js'])
@endif
