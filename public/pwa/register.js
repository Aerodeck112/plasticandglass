/* Plastic and Glass CRM – service worker registration + controlled update prompt. */
(function () {
    'use strict';

    if (!('serviceWorker' in navigator)) {
        return;
    }

    var script = document.currentScript || document.querySelector('script[data-pg-sw]');
    var swUrl = script ? script.getAttribute('data-pg-sw') : '/admin/sw.js';
    var message = (script && script.getAttribute('data-message')) || 'Versiune nouă disponibilă';
    var action = (script && script.getAttribute('data-action')) || 'Actualizează';
    var reloading = false;

    function prompt(worker) {
        if (document.getElementById('pg-sw-update')) {
            return;
        }

        var bar = document.createElement('div');
        bar.id = 'pg-sw-update';
        bar.setAttribute('role', 'status');
        bar.className = 'pg-sw-update';

        var text = document.createElement('span');
        text.textContent = message;

        var button = document.createElement('button');
        button.type = 'button';
        button.textContent = action;
        button.addEventListener('click', function () {
            button.disabled = true;
            worker.postMessage({ type: 'SKIP_WAITING' });
        });

        bar.appendChild(text);
        bar.appendChild(button);
        document.body.appendChild(bar);
    }

    navigator.serviceWorker.addEventListener('controllerchange', function () {
        if (reloading) {
            return;
        }

        reloading = true;
        window.location.reload();
    });

    window.addEventListener('load', function () {
        navigator.serviceWorker.register(swUrl, { scope: '/admin' }).then(function (registration) {
            if (registration.waiting && navigator.serviceWorker.controller) {
                prompt(registration.waiting);
            }

            registration.addEventListener('updatefound', function () {
                var worker = registration.installing;

                if (!worker) {
                    return;
                }

                worker.addEventListener('statechange', function () {
                    // "installed" while another worker controls the page = an update is waiting.
                    if (worker.state === 'installed' && navigator.serviceWorker.controller) {
                        prompt(worker);
                    }
                });
            });

            // Look for a new version when the app comes back to the foreground.
            document.addEventListener('visibilitychange', function () {
                if (document.visibilityState === 'visible') {
                    registration.update().catch(function () {});
                }
            });
        }).catch(function () { /* registration is optional */ });
    });
})();
