/** Keep an authenticated editing session alive only while the person is active.
 * Shared by dashboard and visual editor; no interval runs on an idle tab.
 */
(() => {
    'use strict';
    if (window.NibblySessionActivity) return;
    const script = document.currentScript;
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    if (!script?.dataset.api || !csrf) return;
    const api = new URL(script.dataset.api, location.href);
    if (api.origin !== location.origin) return;
    const lifetime = Number(script.dataset.lifetime) || 3600;
    const interval = Math.max(1000, Math.min(30000, lifetime * 250));
    let lastSent = -Infinity, timer = null, pending = false, inFlight = false, stopped = false;
    window.NibblySessionActivity = true;

    async function flush() {
        timer = null;
        if (stopped || !pending || inFlight || document.visibilityState !== 'visible') return;
        pending = false;
        inFlight = true;
        lastSent = Date.now();
        try {
            // Do not route a background heartbeat through editor fetch wrappers which
            // redirect on 401: an expired session must not discard unsaved writing.
            const response = await heartbeatFetch(api.href, {
                method: 'POST', credentials: 'same-origin', cache: 'no-store',
                body: new URLSearchParams({action: 'keepalive', csrf_token: csrf}),
            });
            if (response.status === 401 || response.status === 403) stopped = true;
        } catch (_) {
            // Offline: keep the writing intact and retry on the next real action.
        } finally {
            inFlight = false;
            if (pending && !stopped && document.visibilityState === 'visible') schedule();
        }
    }
    function schedule() {
        if (timer !== null || inFlight || stopped) return;
        const delay = Math.max(0, interval - (Date.now() - lastSent));
        if (delay === 0) void flush();
        else timer = setTimeout(flush, delay);
    }
    function activity(event) {
        if (!event.isTrusted || stopped || document.visibilityState !== 'visible') return;
        pending = true;
        schedule();
    }
    const heartbeatFetch = window.fetch.bind(window);
    ['pointerdown', 'keydown', 'input', 'scroll'].forEach(name =>
        document.addEventListener(name, activity, {capture: true, passive: true}));
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState !== 'visible') {
            clearTimeout(timer); timer = null; pending = false;
        }
    });
})();
