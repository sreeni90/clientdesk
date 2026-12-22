// Livewire bundles Alpine; no other client framework is loaded.
// Keep the theme in sync with the system setting when the user chose "system".
const media = window.matchMedia('(prefers-color-scheme: dark)');
media.addEventListener('change', () => {
    if (document.documentElement.dataset.theme === 'system') {
        document.documentElement.classList.toggle('dark', media.matches);
    }
});
