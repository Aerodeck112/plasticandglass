// 404 page: filter the list of services by name.
const fold = (text) =>
    text
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '');

export default function initServiceSearch(root) {
    const box = root.querySelector('[data-search-box]');
    const input = root.querySelector('[data-search-input]');
    const empty = root.querySelector('[data-search-empty]');
    const items = Array.from(root.querySelectorAll('[data-search-item]')).map((el) => ({ el, text: fold(el.textContent) }));
    if (!box || !input) return;

    box.hidden = false;
    input.addEventListener('input', () => {
        const term = fold(input.value.trim());
        let shown = 0;
        items.forEach(({ el, text }) => {
            el.hidden = term !== '' && !text.includes(term);
            if (!el.hidden) shown += 1;
        });
        if (empty) empty.hidden = shown !== 0;
    });
}
