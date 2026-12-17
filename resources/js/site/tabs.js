// WAI-ARIA tabs with automatic activation (arrow keys, Home/End).
export default function initTabs(root) {
    const tabs = Array.from(root.querySelectorAll('[role="tab"]'));
    const panels = tabs.map((tab) => document.getElementById(tab.getAttribute('aria-controls')));

    function select(i, focus = true) {
        tabs.forEach((tab, n) => {
            const on = n === i;
            tab.setAttribute('aria-selected', String(on));
            tab.tabIndex = on ? 0 : -1;
            if (panels[n]) panels[n].hidden = !on;
        });
        if (focus) tabs[i].focus();
        tabs[i].scrollIntoView({ block: 'nearest', inline: 'nearest' });
        // newly revealed panels may hold lazily booted modules
        panels[i]?.dispatchEvent(new CustomEvent('pg:scan', { bubbles: true }));
    }

    tabs.forEach((tab, i) => {
        tab.addEventListener('click', () => select(i, false));
        tab.addEventListener('keydown', (event) => {
            const last = tabs.length - 1;
            const next = { ArrowRight: i === last ? 0 : i + 1, ArrowLeft: i === 0 ? last : i - 1, Home: 0, End: last }[event.key];
            if (next === undefined) return;
            event.preventDefault();
            select(next);
        });
    });
}
