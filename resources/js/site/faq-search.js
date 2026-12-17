// Client-side FAQ filter (diacritics-insensitive). Without JS the full grouped list stays visible.
const fold = (text) =>
    text
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '');

export default function initFaqSearch(root) {
    const box = root.querySelector('[data-faq-searchbox]');
    const input = root.querySelector('[data-faq-input]');
    const count = root.querySelector('[data-faq-count]');
    const empty = root.querySelector('[data-faq-empty]');
    const groups = Array.from(root.querySelectorAll('[data-faq-group]'));
    const items = Array.from(root.querySelectorAll('[data-faq-item]')).map((el) => ({ el, text: fold(el.textContent) }));
    if (!box || !input) return;

    box.hidden = false;

    function apply() {
        const terms = fold(input.value).split(/\s+/).filter(Boolean);
        let shown = 0;
        items.forEach(({ el, text }) => {
            const match = terms.every((term) => text.includes(term));
            el.hidden = !match;
            if (match) shown += 1;
        });
        groups.forEach((group) => (group.hidden = !group.querySelector('[data-faq-item]:not([hidden])')));
        if (empty) empty.hidden = shown !== 0;
        if (count) {
            count.textContent = !terms.length
                ? count.dataset.all
                : shown
                  ? count.dataset.some.replace(':n', String(shown))
                  : count.dataset.none;
        }
    }

    let timer;
    input.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(apply, 120);
    });
}
