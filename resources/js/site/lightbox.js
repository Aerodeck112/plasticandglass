// Accessible gallery lightbox built on <dialog>: focus is trapped and restored by the browser, Esc closes,
// ←/→ navigate, swipe on touch. Images load only when opened.
import '../../css/site/feature-lightbox.css';

let dialog;
let parts;
let set = [];
let at = 0;
let opener = null;

function build(labels) {
    dialog = document.createElement('dialog');
    dialog.className = 'pg-lightbox pg-theme-dark';
    dialog.setAttribute('aria-label', labels.dialog);

    const button = (cls, label, icon) => {
        const el = document.createElement('button');
        el.type = 'button';
        el.className = `pg-iconbtn ${cls}`;
        el.setAttribute('aria-label', label);
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('class', 'pg-icon');
        svg.setAttribute('aria-hidden', 'true');
        const use = document.createElementNS('http://www.w3.org/2000/svg', 'use');
        use.setAttribute('href', `${labels.sprite}#${icon}`);
        svg.append(use);
        el.append(svg);
        return el;
    };

    const figure = document.createElement('figure');
    figure.className = 'pg-lightbox__figure';
    const img = document.createElement('img');
    img.className = 'pg-lightbox__img';
    img.decoding = 'async';
    const caption = document.createElement('figcaption');
    caption.className = 'pg-lightbox__caption';
    const text = document.createElement('span');
    const counter = document.createElement('span');
    counter.className = 'pg-data';
    counter.setAttribute('aria-live', 'polite');
    caption.append(text, counter);
    figure.append(img, caption);

    const close = button('pg-lightbox__close', labels.close, 'close');
    const prev = button('pg-lightbox__prev', labels.prev, 'arrow-left');
    const next = button('pg-lightbox__next', labels.next, 'arrow-right');
    dialog.append(close, prev, figure, next);
    document.body.append(dialog);

    close.addEventListener('click', () => dialog.close());
    prev.addEventListener('click', () => show(at - 1));
    next.addEventListener('click', () => show(at + 1));
    dialog.addEventListener('click', (event) => event.target === dialog && dialog.close());
    dialog.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowRight') show(at + 1);
        else if (event.key === 'ArrowLeft') show(at - 1);
        else return;
        event.preventDefault();
    });
    dialog.addEventListener('close', () => {
        document.documentElement.classList.remove('pg-lock');
        img.removeAttribute('src');
        opener?.focus();
    });

    let x0 = null;
    figure.addEventListener('pointerdown', (event) => (x0 = event.pointerType === 'mouse' ? null : event.clientX));
    figure.addEventListener('pointerup', (event) => {
        if (x0 === null) return;
        const dx = event.clientX - x0;
        x0 = null;
        if (Math.abs(dx) > 48) show(at + (dx < 0 ? 1 : -1));
    });

    parts = { img, text, counter, prev, next, labels };
}

function show(index) {
    at = (index + set.length) % set.length;
    const link = set[at];
    const { img, text, counter, prev, next, labels } = parts;
    img.alt = link.dataset.caption || link.querySelector('img')?.alt || '';
    if (link.dataset.w && link.dataset.h) {
        img.width = Number(link.dataset.w);
        img.height = Number(link.dataset.h);
    }
    img.src = link.href;
    text.textContent = link.dataset.caption || '';
    counter.textContent = labels.counter.replace(':n', String(at + 1)).replace(':total', String(set.length));
    prev.hidden = next.hidden = set.length < 2;
    // warm the neighbour
    if (set.length > 1) new Image().src = set[(at + 1) % set.length].href;
}

export default function initLightbox(root) {
    const links = Array.from(root.querySelectorAll('[data-lightbox]'));
    if (!links.length || typeof HTMLDialogElement === 'undefined') return;

    links.forEach((link, i) =>
        link.addEventListener('click', (event) => {
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.button === 1) return;
            event.preventDefault();
            if (!dialog) build({ ...root.dataset });
            parts.labels = { ...root.dataset };
            dialog.setAttribute('aria-label', root.dataset.dialog || '');
            set = links;
            opener = link;
            show(i);
            document.documentElement.classList.add('pg-lock');
            dialog.showModal();
        }),
    );
}
