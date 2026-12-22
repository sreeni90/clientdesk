@php($theme = auth()->hasUser() ? (auth()->user()->theme ?? 'system') : 'system')
<script>
    (function () {
        var theme = @json($theme);
        var dark = theme === 'dark' || (theme === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
        document.documentElement.dataset.theme = theme;
        document.documentElement.classList.toggle('dark', dark);
    })();
</script>
