// Public site entry. Small, dependency-free core; features are separate chunks loaded when their markup nears the viewport.
import { initNav } from './site/nav.js';

const doc = document.documentElement;
doc.classList.replace('no-js', 'js');

const loaders = {
    slider: () => import('./site/slider.js'),
    tabs: () => import('./site/tabs.js'),
    stepper: () => import('./site/stepper.js'),
    diagnostic: () => import('./site/diagnostic.js'),
    'before-after': () => import('./site/before-after.js'),
    lightbox: () => import('./site/lightbox.js'),
    map: () => import('./site/map.js'),
    'faq-search': () => import('./site/faq-search.js'),
    'service-search': () => import('./site/service-search.js'),
};

// Above-the-fold / cheap modules start right away; the rest wait until they are close to the viewport.
const eager = new Set(['slider', 'tabs', 'faq-search', 'service-search', 'map']);

function boot(el) {
    const name = el.dataset.pgModule;
    if (!loaders[name] || el.dataset.pgBooted) return;
    el.dataset.pgBooted = '1';
    loaders[name]()
        .then((mod) => mod.default(el))
        .catch((error) => {
            delete el.dataset.pgBooted;
            console.error(`[site] module "${name}" failed`, error);
        });
}

function scan(root = document) {
    const nodes = root.querySelectorAll('[data-pg-module]:not([data-pg-booted])');
    if (!nodes.length) return;

    const lazy = 'IntersectionObserver' in window
        ? new IntersectionObserver(
              (entries, observer) => {
                  entries.forEach((entry) => {
                      if (entry.isIntersecting) {
                          observer.unobserve(entry.target);
                          boot(entry.target);
                      }
                  });
              },
              { rootMargin: '400px 0px' },
          )
        : null;

    nodes.forEach((el) => {
        if (eager.has(el.dataset.pgModule) || !lazy) boot(el);
        else lazy.observe(el);
    });
}

function init() {
    initNav();
    scan();

    document.querySelectorAll('[data-pg-print]').forEach((button) => {
        button.hidden = false;
        button.addEventListener('click', () => window.print());
    });
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, { once: true });
else init();

// Other modules (forms, AI widget) may inject markup and ask for a re-scan.
window.addEventListener('pg:scan', (event) => scan(event.target instanceof Element ? event.target : document));
