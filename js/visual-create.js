/* Create editorial drafts from any authenticated frontend toolbar. */
(() => {
    'use strict';
    const tr = key => window.NB_LANG?.[key] || key;
    function element(tag, value) {
        const node = document.createElement(tag);
        if (value) node.textContent = value;
        return node;
    }
    function button(label, action, primary = false) {
        const node = element('button', label);
        node.type = 'button';
        node.className = primary ? 'nb-btn nb-btn--primary nb-create-primary' : 'nb-create-secondary';
        node.onclick = action;
        return node;
    }
    function backButton(action) {
        const node = button(tr('create.back'), action);
        node.className = 'nb-btn nb-create-back';
        return node;
    }
    function segment(title) {
        return title.toLowerCase().replace(/ß/g, 'ss').normalize('NFKD').replace(/[\u0300-\u036f]/g, '')
            .replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
    }

    async function open(context) {
        if (document.querySelector('.nb-create-dialog')) return;
        const api = new URL(context.apiUrl, location.href);
        const dialog = element('dialog');
        dialog.className = 'nb-create-dialog';
        context.theme?.(dialog);
        dialog.setAttribute('aria-labelledby', 'nb-create-heading');
        const header = element('div'), heading = element('h2', tr('create.heading'));
        header.className = 'nb-create-header';
        heading.id = 'nb-create-heading';
        const close = button('×', () => dialog.close());
        close.setAttribute('aria-label', tr('cancel'));
        header.append(heading, close);
        const form = element('form'), fields = element('div'), footer = element('div'), error = element('p');
        footer.className = 'nb-create-footer';
        fields.className = 'nb-create-fields';
        error.className = 'nb-create-error';
        error.setAttribute('role', 'alert');
        form.append(fields, error, footer);
        dialog.append(header, form);
        // A modal enters the browser's top layer but inherits tokens from its DOM parent.
        (context.themeHost || document.body).append(dialog);
        let busy = false, options, selection, pending, lastBody, requestId;
        const setBusy = value => {
            busy = value;
            form.inert = value;
            close.disabled = value;
            dialog.setAttribute('aria-busy', String(value));
        };
        dialog.addEventListener('cancel', e => { if (busy) e.preventDefault(); });
        dialog.addEventListener('close', () => { dialog.remove(); context.button?.focus(); }, {once: true});
        dialog.showModal();
        function reset(title) {
            heading.textContent = title;
            fields.replaceChildren();
            footer.replaceChildren();
            error.textContent = '';
        }
        function choose() {
            reset(tr('create.heading'));
            selection = null;
            for (const [key, type] of Object.entries(options.types)) {
                const choice = button(type.label, () => details(key));
                choice.className = 'nb-create-choice';
                fields.append(choice);
            }
            footer.append(button(tr('cancel'), () => dialog.close()));
            fields.querySelector('button')?.focus();
        }
        function field(key, label, input) {
            const row = element('label');
            row.append(element('span', tr(label)), input);
            input.name = key;
            fields.append(row);
            return input;
        }
        function select(list) {
            const input = element('select');
            Object.entries(list).forEach(([value, name]) => input.add(new Option(name, value)));
            return input;
        }
        function details(key) {
            selection = key;
            const type = options.types[key];
            reset(type.label);
            if (type.kind === 'editor') {
                fields.append(element('p', tr('create.specialist')));
            } else {
                const title = field('title', ({newsletter:'newsletter.subject', people:'people.name'})[type.kind] || 'modal.new_page_title', element('input'));
                title.required = true;
                title.maxLength = type.kind === 'newsletter' ? 200 : 240;
                let lang = options.defaultLang;
                if (Object.hasOwn(options.languages, context.lang)) lang = context.lang;
                let language;
                if (['page','news','events'].includes(type.kind) && Object.keys(options.languages).length > 1) {
                    language = field('lang', 'settings.language', select(options.languages));
                    language.value = lang;
                }
                if (type.kind === 'page') {
                    const parent = field('parentId', 'modal.page_parent', select({}));
                    const pageType = field('contentType', 'directory.type', select(options.pageTypes));
                    const slug = field('segment', 'modal.new_page_slug', element('input'));
                    slug.required = true; slug.pattern = '[a-z0-9]+(-[a-z0-9]+)*';
                    const address = element('output');
                    fields.append(address);
                    let edited = false, nodes = [];
                    const selectedParent = () => nodes.find(n => n.id === parent.value);
                    const updateAddress = () => {
                        const path = selectedParent()?.slug;
                        address.textContent = '/' + [lang !== options.defaultLang && lang, path !== 'home' && path, slug.value].filter(Boolean).join('/');
                    };
                    const updateParent = () => {
                        pageType.value = selectedParent()?.childType || 'page';
                        updateAddress();
                    };
                    function parents() {
                        lang = language?.value || lang;
                        nodes = options.directory.filter(n => n.lang === lang);
                        parent.replaceChildren(new Option(tr('directory.no_parent'), ''));
                        nodes.filter(n => n.slug !== 'home').forEach(n => parent.add(new Option(n.label + '  (/' + n.slug + ')', n.id)));
                        const current = nodes.find(n => n.page === context.currentPage);
                        if (current && current.slug !== 'home') {
                            parent.value = current.contentType === 'section' || nodes.some(n => n.parent === current.id) ? current.id : current.parent || '';
                        }
                        updateParent();
                    }
                    parents();
                    if (language) language.onchange = parents;
                    parent.onchange = updateParent;
                    slug.oninput = () => { edited = !!slug.value; updateAddress(); };
                    title.oninput = () => { if (!edited) slug.value = segment(title.value); updateAddress(); };
                }
                if (type.kind === 'news' && !type.category && options.categories.length) {
                    field('category', 'settings.news_categories', select(Object.fromEntries([['','—'], ...options.categories.map(c => [c.slug, c.name])])));
                }
                if (type.kind === 'events') {
                    const date = field('date', 'event.start_date', element('input'));
                    date.type = 'date'; date.required = true;
                }
                if (type.kind === 'people') fields.append(element('p', tr('create.profile_hint')));
                title.focus();
            }
            footer.append(backButton(choose));
            const submit = button(tr(type.kind === 'editor' ? 'create.open_editor' : 'create.draft'), null, true);
            submit.type = 'submit';
            footer.append(submit);
            if (type.kind === 'editor') submit.focus();
        }
        async function create(saveCurrent = false) {
            if (busy) return;
            error.textContent = '';
            setBusy(true);
            try {
                if (context.beforeLeave && await context.beforeLeave() === false) return;
                if (saveCurrent && !await context.save()) throw Error(tr('create.save_failed'));
                const type = options.types[selection];
                let destination;
                if (type.kind === 'editor') {
                    destination = new URL(type.href, api);
                } else {
                    const body = new URLSearchParams(pending);
                    const signature = body.toString();
                    if (signature !== lastBody) {
                        requestId = Array.from(crypto.getRandomValues(new Uint8Array(16)), x => x.toString(16).padStart(2, '0')).join('');
                        lastBody = signature;
                    }
                    body.set('action', 'create-visual-draft');
                    body.set('csrf_token', context.csrfToken);
                    body.set('requestId', requestId);
                    const response = await fetch(api, {method: 'POST', body});
                    const result = await response.json();
                    if (!result.success) throw Error(result.message || tr('create.save_failed'));
                    const {admin, url} = result.data;
                    destination = admin ? new URL(admin, api) : new URL('..' + url, api);
                    if (type.kind === 'page' || type.kind === 'news') sessionStorage.setItem('site-edit-mode', 'true');
                }
                context.leaving?.();
                location.assign(destination.href);
            } catch (e) {
                error.textContent = e.message;
            } finally { setBusy(false); }
        }
        form.onsubmit = e => {
            e.preventDefault();
            if (busy || !selection) return;
            pending = new URLSearchParams(new FormData(form));
            pending.set('type', selection);
            if (!pending.has('lang')) pending.set('lang', Object.hasOwn(options.languages, context.lang) ? context.lang : options.defaultLang);
            if (footer.dataset.confirming) return;
            if (!context.isDirty?.()) { void create(); return; }
            // Keep the filled fields while asking what to do with the current document.
            footer.dataset.confirming = 'true';
            fields.inert = true;
            const original = [...footer.children];
            error.textContent = tr('create.unsaved');
            footer.replaceChildren(backButton(() => {
                delete footer.dataset.confirming;
                fields.inert = false;
                footer.replaceChildren(...original);
                error.textContent = '';
                footer.lastElementChild.focus();
            }),
                button(tr('create.discard'), () => create(false)), button(tr('create.save_continue'), () => create(true), true));
            footer.firstChild.focus();
        };
        try {
            const url = new URL(api);
            url.searchParams.set('action', 'load-create-options');
            const result = await (await fetch(url, {cache:'no-store'})).json();
            if (!result.success) throw Error(result.message);
            options = result.data;
            if (dialog.open) choose();
        } catch (e) { error.textContent = e.message; }
    }

    window.NibblyCreate = {open};
})();
