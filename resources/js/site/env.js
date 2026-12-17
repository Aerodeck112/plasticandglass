// Capability hints shared by the interactive modules.
const mq = (query) => (window.matchMedia ? window.matchMedia(query) : { matches: false, addEventListener() {} });

export const reducedMotion = mq('(prefers-reduced-motion: reduce)');

const connection = navigator.connection || navigator.mozConnection || navigator.webkitConnection;

// Low-end heuristic: data saver on, ≤2 GB RAM or ≤2 logical cores → static fallbacks, no autoplay.
export const lowEnd =
    Boolean(connection && connection.saveData) ||
    (typeof navigator.deviceMemory === 'number' && navigator.deviceMemory <= 2) ||
    (typeof navigator.hardwareConcurrency === 'number' && navigator.hardwareConcurrency <= 2);

export const calm = () => reducedMotion.matches || lowEnd;

export const clamp = (value, min, max) => Math.min(max, Math.max(min, value));
