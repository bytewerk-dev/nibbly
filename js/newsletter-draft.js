(() => {
    'use strict';
    const ctx = JSON.parse(document.getElementById('draft-context').textContent);
    const apiUrl = new URL('api.php', location.href).href;
    const reader = document.getElementById('draft-reader');
    const pageError = document.getElementById('draft-error');
    const tr = key => t('newsletter.' + key);
    const defaults = {text: {}, heading: {level: 2, align: 'left'}, image: {}, button: {align: 'center'}, divider: {}, spacer: {height: 24}, post: {}};
    let form = null, dirty = () => false, persist = null, saving = false, skipUnload = false;

    window.NbImageManager.init({apiUrl, csrfToken: ctx.csrfToken, t,
        showToast: message => { pageError.textContent = message; },
        showConfirm: (title, message, yes) => { if (confirm(message || title)) yes(); }
    });
    function canLeave() { return !saving && (!dirty() || confirm(tr('unsaved'))); }
    function closeForm() {
        if (!canLeave()) return false;
        form?.remove(); form = persist = null; dirty = () => false;
        return true;
    }
    window.addEventListener('beforeunload', event => {
        if (!skipUnload && (saving || dirty())) { event.preventDefault(); event.returnValue = ''; }
    });
    const create = document.querySelector('button[data-nb-create]');
    create.addEventListener('click', () => window.NibblyCreate.open({
        button: create, apiUrl, csrfToken: ctx.csrfToken, lang: ctx.lang, currentPage: '',
        beforeLeave: async () => !saving,
        isDirty: () => dirty(),
        save: () => persist ? persist(false) : true,
        leaving: () => { skipUnload = true; }
    }));

    async function write(change, focus, reload = true) {
        if (saving) return;
        saving = true;
        if (form) form.inert = true;
        pageError.textContent = '';
        try {
            const response = await fetch(apiUrl, {method: 'POST', body: new URLSearchParams({
                action: 'newsletter-edit-draft', csrf_token: ctx.csrfToken,
                id: ctx.id, revision: ctx.revision, change: JSON.stringify(change)
            })});
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.message || tr('error'));
            if (reload) {
                try { sessionStorage.setItem('newsletter-focus-' + ctx.id, JSON.stringify(focus)); } catch {}
                skipUnload = true;
                location.reload();
            } else {
                // A creation request may still fail or be cancelled after “save and continue”.
                // Keep the current reader and its revision consistent with the successful save.
                const fresh = await fetch(location.href, {cache: 'no-store'});
                const doc = new DOMParser().parseFromString(await fresh.text(), 'text/html');
                const context = doc.getElementById('draft-context');
                if (!context || !doc.getElementById('draft-reader')) { skipUnload = true; location.reload(); return false; }
                Object.assign(ctx, JSON.parse(context.textContent));
                reader.replaceChildren(...doc.getElementById('draft-reader').childNodes);
                document.title = doc.title;
                form = persist = null; dirty = () => false; saving = false;
            }
            return true;
        } catch (error) {
            saving = false;
            if (form) form.inert = false;
            pageError.textContent = error.message || tr('error');
            return false;
        }
    }
    function editor(button, op, index) {
        const insert = op === 'insert';
        const original = op === 'subject' ? {type: 'subject', subject: ctx.subject} : ctx.blocks[index];
        form = document.createElement('form'); form.className = 'nl-draft-form nb-rich-host';
        form.innerHTML = '<h2></h2><div class="nl-draft-kind editor-field"></div><div class="nl-draft-fields"></div><div class="nl-draft-buttons"><button class="nl-draft-btn" type="submit"></button><button class="nl-draft-btn" type="button"></button></div>';
        (button.closest('.nl-draft-tools') || button).after(form);
        form.lang = document.documentElement.lang;
        form.querySelector('h2').textContent = insert ? tr('draft_add') : tr(op === 'subject' ? 'subject' : 'type_' + original.type);
        form.querySelector('[type=submit]').textContent = t('btn.save');
        const cancel = form.querySelector('button[type=button]');
        cancel.textContent = t('btn.cancel'); cancel.onclick = () => { if (closeForm()) button.focus(); };
        const target = form.querySelector('.nl-draft-fields');
        const select = document.createElement('select');
        if (insert) {
            const label = document.createElement('label');
            label.htmlFor = select.id = 'draft-block-type'; label.textContent = tr('draft_type');
            for (const type of Object.keys(defaults)) select.add(new Option(tr('type_' + type), type));
            form.querySelector('.nl-draft-kind').append(label, select);
        } else form.querySelector('.nl-draft-kind').remove();
        let delta, activeType;
        function mountFields(type) {
            activeType = type;
            target.replaceChildren();
            const block = insert ? {type, ...defaults[type]} : original;
            delta = window.NibblyNewsletterFields.mount(target, block, {
                tr, imageWidth: ctx.imageWidth,
                openImageManager: (cb, unused, path) => window.NbImageManager.open(cb, path, {types: ['image']})
            });
            dirty = () => Object.keys(delta()).length > 0 || (insert && activeType !== 'text');
            if (type === 'post') void postPicker(target);
        }
        select.onchange = () => {
            if (Object.keys(delta()).length && !confirm(tr('unsaved'))) { select.value = activeType; return; }
            mountFields(select.value);
        };
        mountFields(insert ? select.value : original.type);
        form.addEventListener('keydown', event => {
            if (event.key === 'Escape' && !event.defaultPrevented && closeForm()) { event.preventDefault(); button.focus(); }
        });
        persist = reload => {
            if (!form.reportValidity()) return false;
            const fields = delta();
            if (insert) return write({op, index, type: activeType, fields}, index, reload);
            if (!Object.keys(fields).length) { closeForm(); button.focus(); return true; }
            if (op === 'subject') return write({op, subject: fields.subject}, 'subject', reload);
            return write({op, index, fields}, index, reload);
        };
        form.onsubmit = event => { event.preventDefault(); void persist(true); };
        form.scrollIntoView({block: 'nearest'});
        (insert ? select : form.querySelector('.nb-page-rich-editor, .editor-field input, .editor-field textarea:not(.section-field), .editor-field select'))?.focus({preventScroll: true});
    }
    async function postPicker(target) {
        const wrapper = document.createElement('div');
        wrapper.className = 'editor-field';
        const label = document.createElement('label'), picker = document.createElement('select');
        label.htmlFor = picker.id = 'draft-post'; label.textContent = tr('post_pick');
        picker.add(new Option(tr('post_choose'), ''));
        wrapper.append(label, picker); target.prepend(wrapper);
        try {
            const url = new URL(apiUrl); url.searchParams.set('action', 'load-newsletter-posts');
            const result = await (await fetch(url)).json();
            if (!result.success || !wrapper.isConnected) return;
            for (const [i, post] of result.data.posts.entries()) picker.add(new Option(post.title, i));
            picker.onchange = () => {
                const post = result.data.posts[picker.value];
                if (!post) return;
                for (const key of ['title','excerpt','url','image']) target.querySelector('#newsletter-draft-' + key).value = post[key] || '';
            };
        } catch { wrapper.remove(); }
    }
    reader.addEventListener('click', event => {
        const button = event.target.closest('button[data-draft-action]');
        if (!button || !closeForm()) return;
        const op = button.dataset.draftAction;
        const index = Number(button.closest('[data-block-index]')?.dataset.blockIndex);
        if (op === 'first' || op === 'insert') return editor(button, 'insert', op === 'first' ? 0 : index + 1);
        if (op === 'edit' || op === 'subject') return editor(button, op, index);
        if (op === 'delete' && confirm(tr('draft_delete'))) return write({op, index}, index);
        if (op === 'up' || op === 'down') {
            const step = op === 'up' ? -1 : 1;
            return write({op: 'move', index, step}, index + step);
        }
    });
    let focus = null;
    try {
        focus = JSON.parse(sessionStorage.getItem('newsletter-focus-' + ctx.id));
        sessionStorage.removeItem('newsletter-focus-' + ctx.id);
    } catch {}
    if (focus !== null) {
        const button = focus === 'subject' ? reader.querySelector('[data-draft-action=subject]')
            : reader.querySelector('[data-block-index="' + Number(focus) + '"] button:not([hidden]):not(:disabled)');
        (button || reader.querySelector('.nl-draft-first')).focus();
    }
})();
