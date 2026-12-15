{{-- BO-Settings: one long page; the settings menu follows the section in view. --}}
<x-filament-panels::page>
    {{ $this->content }}

    <script>
        (() => {
            const ids = @js(array_keys(\App\Filament\Office\Pages\BusinessSettings::SECTIONS));
            let current = ids.includes(location.hash.slice(1)) ? location.hash.slice(1) : ids[0];
            const mark = () => document.querySelectorAll('.fi-page-sub-navigation-sidebar a[href*="#"], .fi-page-sub-navigation-select option').forEach((el) => {
                if (el.tagName === 'A') {
                    const on = el.hash === '#' + current;
                    el.closest('li')?.classList.toggle('fi-active', on);
                    on ? el.setAttribute('aria-current', 'location') : el.removeAttribute('aria-current');
                }
            });
            const observer = new IntersectionObserver((entries) => {
                const seen = entries.filter((e) => e.isIntersecting).sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top)[0];
                if (seen) { current = seen.target.id; mark(); }
            }, { rootMargin: '-15% 0px -70% 0px' });
            const watch = () => ids.forEach((id) => { const el = document.getElementById(id); if (el) observer.observe(el); });
            document.addEventListener('click', (e) => {
                const a = e.target.closest?.('.fi-page-sub-navigation-sidebar a[href*="#"]');
                if (a && a.pathname === location.pathname) { current = a.hash.slice(1); mark(); }
            });
            const hook = () => window.Livewire?.hook('morphed', () => { mark(); watch(); });
            window.Livewire ? hook() : document.addEventListener('livewire:init', hook, { once: true });
            watch(); mark();
        })();
    </script>
</x-filament-panels::page>
