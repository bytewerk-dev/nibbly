/* Dashboard and visual editor notifications share the signed-in account's history. */
(() => {
    'use strict';
    const {api, token, lang} = document.currentScript.dataset;
    const channel = typeof BroadcastChannel === 'function'
        ? new BroadcastChannel('nibbly-notifications:' + new URL(api, document.baseURI).pathname) : null;
    const pending = new Map();
    const writing = new Set();
    const marking = new Set();
    const removing = new Set();
    const maxEntries = 50;
    const maxAge = 24 * 60 * 60 * 1000;
    let entries = [], revision = -1, lastTime = 0;
    let bell, panel, list, empty, deleteError, closePanel, surface, layer, dismissToast, expiryTimer;
    let ended = false;
    let clearButton, clearing = false;
    const label = key => window.NB_LANG[key] || key;
    const types = ['success', 'info', 'warning', 'error'];

    function element(tag, className, text) {
        const node = document.createElement(tag);
        node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }

    const iconPaths = {
        success: '<path d="m4 12 5 5L20 6"/>',
        info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-9h.01"/>',
        warning: '<path d="m12 3 10 17H2L12 3Zm0 6v4m0 3h.01"/>',
        error: '<circle cx="12" cy="12" r="9"/><path d="m9 9 6 6m0-6-6 6"/>'
    };

    function categoryIcon(type) {
        if (type === 'success' && surface?.successIcon) return surface.successIcon;
        return '<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + (iconPaths[type] || iconPaths.info) + '</svg>';
    }

    async function request(fields = {}) {
        if (ended) return false;
        const body = new FormData();
        body.set('action', 'notifications');
        body.set('csrf_token', token);
        for (const [key, value] of Object.entries(fields)) {
            if (Array.isArray(value)) value.forEach(id => body.append(key + '[]', id));
            else body.set(key, value);
        }
        try {
            const response = await fetch(api, {method: 'POST', body, keepalive: true, cache: 'no-store'});
            if (response.status === 401 || response.status === 403) {
                ended = true;
                clearTimeout(expiryTimer);
                entries = [];
                pending.clear();
                dismissToast?.();
                if (panel) { panel.hidden = true; list.replaceChildren(); }
                if (bell) { bell.hidden = true; bell.setAttribute('aria-expanded', 'false'); }
                return false;
            }
            const result = await response.json();
            if (ended || !result.success) return false;
            if (fields.id) pending.delete(fields.id);
            if (fields.remove) pending.delete(fields.remove);
            if (fields.clear) fields.pending.forEach(id => pending.delete(id));
            if (result.data.revision >= revision) {
                revision = result.data.revision;
                entries = result.data.entries;
            }
            render();
            if (fields.id || fields.seen || fields.remove || fields.clear) channel?.postMessage(revision);
            return true;
        } catch {
            // Keep unsent entries available in the current page and retry when connectivity returns.
            return false;
        }
    }

    function send(entry) {
        if (writing.has(entry.id) || removing.has(entry.id)) return;
        writing.add(entry.id);
        request(entry).finally(() => writing.delete(entry.id));
    }

    function refresh() {
        if (!bell || ended) return;
        render();
        pending.forEach(send);
        request();
    }

    function record(message, type = 'success', source = surface?.source()) {
        if (ended || !message) return;
        const time = lastTime = Math.max(Date.now(), lastTime + 1);
        const id = time.toString(36) + '-' + Array.from(crypto.getRandomValues(new Uint32Array(2))).join('-');
        const entry = {id, time, revision, type: types.includes(type) ? type : 'info',
            message: String(message).slice(0, 12000), source: String(source || '').slice(0, 240)};
        pending.set(id, entry);
        if (pending.size > maxEntries) pending.delete(pending.keys().next().value);
        render();
        send(entry);
    }

    function render() {
        if (!bell || ended) return;
        clearTimeout(expiryTimer);
        const now = Date.now();
        const cutoff = now - maxAge;
        for (const [id, entry] of pending) {
            if (entry.time <= cutoff) pending.delete(id);
        }
        entries = entries.filter(entry => entry.time > cutoff);
        const byId = new Map(entries.map(entry => [entry.id, entry]));
        pending.forEach((entry, id) => { if (!byId.has(id)) byId.set(id, entry); });
        const recent = [...byId.values()].sort((a, b) => b.time - a.time || b.id.localeCompare(a.id)).slice(0, maxEntries);
        if (recent.length) {
            const expiresIn = recent[recent.length - 1].time + maxAge - now;
            expiryTimer = setTimeout(render, Math.min(maxAge, expiresIn));
        }
        const unread = recent.filter(e => e.unread ?? (e.type === 'error' || e.type === 'warning'));
        bell.classList.toggle('has-unread', unread.length > 0);
        bell.setAttribute('aria-label', label(unread.length ? 'notifications.unread' : 'notifications.title'));
        if (panel.hidden) return;
        if (!recent.length && document.activeElement === clearButton) closePanel.focus({preventScroll: true});
        clearButton.disabled = recent.length === 0;
        clearButton.setAttribute('aria-disabled', String(clearing || clearButton.disabled));
        const focusedButton = document.activeElement?.closest('.nb-notice-delete');
        const focusedRow = focusedButton?.closest('li');
        const focusIndex = focusedRow ? Array.from(list.children).indexOf(focusedRow) : -1;
        empty.hidden = recent.length > 0;
        list.replaceChildren(...recent.map(entry => {
            const row = element('li', 'nb-notice-entry');
            row.dataset.id = entry.id;
            row.dataset.type = entry.type;
            const meta = element('div', 'nb-notice-meta');
            const date = new Date(entry.time);
            const time = element('time', '', date.toLocaleTimeString(lang, {hour: '2-digit', minute: '2-digit'}));
            time.dateTime = date.toISOString();
            time.title = date.toLocaleString(lang);
            const kind = element('span', 'nb-notice-kind');
            kind.title = label('notifications.' + entry.type);
            kind.setAttribute('role', 'img');
            kind.setAttribute('aria-label', kind.title);
            kind.innerHTML = categoryIcon(entry.type);
            const text = element('p', 'nb-notice-text', entry.message);
            text.id = 'nb-notice-text-' + entry.id;
            const remove = element('button', 'nb-notice-delete');
            remove.type = 'button';
            remove.title = label('notifications.delete');
            remove.setAttribute('aria-label', remove.title);
            remove.setAttribute('aria-describedby', text.id);
            if (removing.has(entry.id)) remove.setAttribute('aria-disabled', 'true');
            remove.innerHTML = '<svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18M9 6V3h6v3m4 0-1 14H6L5 6m5 4v6m4-6v6"/></svg>';
            meta.append(kind, element('span', 'nb-notice-source', entry.source), time, remove);
            row.append(meta, text);
            return row;
        }));
        if (focusIndex >= 0) {
            const row = Array.from(list.children).find(row => row.dataset.id === focusedRow.dataset.id)
                || list.children[focusIndex] || list.lastElementChild;
            (row?.querySelector('button') || closePanel).focus({preventScroll: true});
        }
        // Acknowledge only records already saved and displayed in this panel.
        const seen = unread.filter(e => e.unread && !marking.has(e.id)).map(e => e.id);
        if (seen.length && !document.hidden) {
            seen.forEach(id => marking.add(id));
            request({seen}).finally(() => seen.forEach(id => marking.delete(id)));
        }
    }

    function position() {
        if (!panel || panel.hidden) return;
        const rect = bell.getBoundingClientRect();
        const top = Math.max(8, Math.min(rect.bottom + 8, innerHeight - 80));
        panel.style.setProperty('--nb-notice-top', top + 'px');
        const width = document.documentElement.clientWidth;
        panel.style.right = Math.max(8, Math.min(width - rect.right, width - panel.offsetWidth - 8)) + 'px';
    }

    function toggle(open, restoreFocus = true) {
        panel.hidden = !open;
        bell.setAttribute('aria-expanded', String(open));
        if (open) {
            dismissToast?.();
            deleteError.hidden = true;
            refresh();
            position();
            closePanel.focus({preventScroll: true});
        } else if (restoreFocus) bell.focus({preventScroll: true});
    }

    function closeButton(className) {
        const button = element('button', className);
        button.type = 'button';
        button.innerHTML = '<svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m6 6 12 12M18 6 6 18"/></svg>';
        button.setAttribute('aria-label', label('btn.close'));
        button.title = label('btn.close');
        return button;
    }

    function mount(host, options) {
        if (!host) return;
        if (bell) { host.prepend(bell); return; }
        surface = options;
        layer = document.body;
        if (options.theme) {
            layer = element('div', 'nb-notice-layer');
            options.theme(layer);
            document.body.append(layer);
        }
        bell = element('button', 'nb-notice-bell');
        bell.type = 'button';
        bell.title = label('notifications.title');
        bell.setAttribute('aria-haspopup', 'dialog');
        bell.setAttribute('aria-controls', 'nb-notice-panel');
        bell.setAttribute('aria-expanded', 'false');
        bell.innerHTML = '<svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9ZM10 20a2 2 0 0 0 4 0"/></svg>';
        host.prepend(bell);
        panel = element('section', 'nb-notice-panel');
        panel.id = 'nb-notice-panel';
        panel.hidden = true;
        panel.setAttribute('role', 'dialog');
        panel.setAttribute('aria-labelledby', 'nb-notice-title');
        const heading = element('div', 'nb-notice-heading');
        const title = element('h2', '', label('notifications.title'));
        title.id = 'nb-notice-title';
        closePanel = closeButton('nb-notice-close');
        heading.append(title, closePanel);
        empty = element('p', 'nb-notice-empty', label('notifications.empty'));
        list = element('ol', 'nb-notice-list');
        list.tabIndex = 0;
        list.setAttribute('aria-labelledby', title.id);
        deleteError = element('p', 'nb-notice-error', label('toast.error_deleting'));
        deleteError.setAttribute('role', 'alert');
        deleteError.hidden = true;
        const footer = element('div', 'nb-notice-footer');
        clearButton = element('button', 'nb-notice-clear', label('notifications.clear'));
        clearButton.type = 'button';
        footer.append(clearButton);
        panel.append(heading, deleteError, empty, list, footer);
        layer.append(panel);
        clearButton.addEventListener('click', async () => {
            if (clearing || clearButton.disabled) return;
            clearing = true;
            clearButton.setAttribute('aria-disabled', 'true');
            deleteError.hidden = true;
            const success = await request({clear: '1', revision, pending: [...pending.keys()]});
            clearing = false;
            if (!success && !ended) deleteError.hidden = false;
            render();
        });
        list.addEventListener('click', async event => {
            const button = event.target.closest('.nb-notice-delete');
            if (!button) return;
            const id = button.closest('li').dataset.id;
            if (removing.has(id)) return;
            removing.add(id);
            button.setAttribute('aria-disabled', 'true');
            deleteError.hidden = true;
            const success = await request({remove: id});
            removing.delete(id);
            if (!success && !ended) {
                deleteError.hidden = false;
                render();
            }
        });
        bell.addEventListener('click', () => toggle(panel.hidden));
        closePanel.addEventListener('click', () => toggle(false));
        document.addEventListener('pointerdown', e => {
            if (!panel.hidden && !panel.contains(e.target) && !bell.contains(e.target)) toggle(false, false);
        });
        document.addEventListener('focusin', e => {
            if (!panel.hidden && !panel.contains(e.target) && e.target !== bell) toggle(false, false);
        });
        document.addEventListener('keydown', e => {
            if (!panel.hidden && e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); toggle(false); }
        }, true);
        window.addEventListener('resize', position);
        window.addEventListener('scroll', position, {passive: true});
        refresh();
    }

    function show(message, type = 'success', icon = '') {
        record(message, type);
        dismissToast?.();
        if (ended || (panel && !panel.hidden)) return;
        const toast = element('div', surface?.editor ? 'editor-toast editor-toast-' + type : 'toast ' + type);
        toast.classList.add('nb-notice-toast');
        const text = element('span', 'toast-message', message);
        text.setAttribute('role', type === 'error' ? 'alert' : 'status');
        toast.dataset.type = type;
        toast.insertAdjacentHTML('afterbegin', icon || categoryIcon(type));
        const close = closeButton('nb-notice-close');
        toast.append(text, close);
        (layer || document.body).append(toast);
        let remaining = 6000, started, timer;
        const dismiss = () => {
            clearTimeout(timer);
            if (toast.contains(document.activeElement)) bell?.focus({preventScroll: true});
            toast.remove();
            dismissToast = null;
        };
        function pause() {
            if (timer === null) return;
            clearTimeout(timer);
            remaining -= performance.now() - started;
            timer = null;
        }
        function resume() {
            if (timer !== null || toast.matches(':hover, :focus-within')) return;
            started = performance.now();
            timer = setTimeout(dismiss, Math.max(0, remaining));
        }
        timer = null;
        dismissToast = dismiss;
        close.addEventListener('click', dismiss);
        toast.addEventListener('pointerenter', pause);
        toast.addEventListener('pointerleave', resume);
        toast.addEventListener('focusin', pause);
        toast.addEventListener('focusout', () => queueMicrotask(resume));
        resume();
    }

    let syncTimer;
    channel?.addEventListener('message', e => {
        if (e.data <= revision) return;
        clearTimeout(syncTimer);
        syncTimer = setTimeout(refresh, 60);
    });
    window.addEventListener('pageshow', e => { if (e.persisted) refresh(); });
    window.addEventListener('online', refresh);
    window.addEventListener('focus', refresh);
    window.NibblyNotifications = {mount, show, record};
})();
