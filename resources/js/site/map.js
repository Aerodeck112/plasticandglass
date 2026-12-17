// The map iframe is created only after an explicit click: no third-party request before that.
export default function initMap(root) {
    const button = root.querySelector('[data-map-load]');
    const src = root.dataset.embed;
    if (!button || !src) return;

    button.addEventListener(
        'click',
        () => {
            const frame = document.createElement('iframe');
            frame.src = src;
            frame.title = root.dataset.title || '';
            frame.loading = 'lazy';
            frame.referrerPolicy = 'no-referrer-when-downgrade';
            frame.setAttribute('allowfullscreen', '');
            root.querySelector('.pg-map__art')?.replaceWith(frame);
            root.classList.add('is-loaded');
            frame.focus?.();
        },
        { once: true },
    );
}
