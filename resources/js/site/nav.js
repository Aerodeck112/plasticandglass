// Header behaviour: desktop sub-menus (click / keyboard) and the mobile drawer (<details>).
export function initNav() {
    const toggles = Array.from(document.querySelectorAll('[data-pg-submenu]'));

    const close = (toggle) => {
        toggle.setAttribute('aria-expanded', 'false');
        toggle.closest('.pg-nav__item')?.classList.remove('is-open');
    };

    toggles.forEach((toggle) => {
        const item = toggle.closest('.pg-nav__item');

        toggle.addEventListener('click', () => {
            const open = toggle.getAttribute('aria-expanded') !== 'true';
            toggles.forEach(close);
            if (open) {
                toggle.setAttribute('aria-expanded', 'true');
                item.classList.add('is-open');
            }
        });

        item.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && item.classList.contains('is-open')) {
                close(toggle);
                toggle.focus();
            }
        });

        item.addEventListener('focusout', (event) => {
            if (!item.contains(event.relatedTarget)) close(toggle);
        });
    });

    document.addEventListener('click', (event) => {
        toggles.forEach((toggle) => {
            if (!toggle.closest('.pg-nav__item').contains(event.target)) close(toggle);
        });
    });

    const drawer = document.querySelector('[data-pg-drawer]');
    if (!drawer) return;

    const summary = drawer.querySelector('summary');
    drawer.addEventListener('toggle', () => {
        document.documentElement.classList.toggle('pg-lock', drawer.open);
    });
    drawer.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && drawer.open) {
            drawer.open = false;
            summary.focus();
        }
    });
    drawer.querySelectorAll('a').forEach((link) => link.addEventListener('click', () => (drawer.open = false)));
    window.matchMedia('(min-width: 77em)').addEventListener('change', (event) => {
        if (event.matches) drawer.open = false;
    });
}
