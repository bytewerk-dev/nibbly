/* Optional presentation cleanup, not a security sanitizer. Never writes to the server. */
(() => {
    'use strict';
    const t = key => (window.NB_LANG || {})['format_review.' + key] || key;
    const icon = '<svg class="nb-format-icon" xmlns="http://www.w3.org/2000/svg" width="16" height="20" viewBox="0 0 11.7 14.7" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="1" stroke-linecap="round" stroke-linejoin="round" stroke-miterlimit="3" vector-effect="non-scaling-stroke" d="M5.35,14.1H1.913c-0.725,0-1.313-0.588-1.313-1.313V1.913C0.6,1.188,1.188,0.6,1.913,0.6H7.35l3.75,3.75v3"/><circle fill="none" stroke="currentColor" stroke-width="1" stroke-linecap="round" stroke-linejoin="round" stroke-miterlimit="3" vector-effect="non-scaling-stroke" cx="5.948" cy="8.573" r="3.435"/><path fill="none" stroke="currentColor" stroke-width="1" stroke-linecap="round" stroke-linejoin="round" stroke-miterlimit="3" vector-effect="non-scaling-stroke" d="M8.524,11.149l2.576,2.576"/><line fill="none" stroke="currentColor" stroke-width="1" stroke-linecap="round" stroke-linejoin="round" stroke-miterlimit="3" vector-effect="non-scaling-stroke" x1="2.513" y1="3.163" x2="5.339" y2="3.163"/></svg>';
    const registry = new Set();
    const wordClass = /^(Mso|Apple-converted-space|Apple-style-span)/i;
    const blockTags = /^(ADDRESS|ARTICLE|ASIDE|BLOCKQUOTE|DIV|DL|FIGURE|H[1-6]|HR|OL|P|PRE|SECTION|TABLE|UL)$/;
    function parse(html) { const template = document.createElement('template'); template.innerHTML = html; return template; }
    function inspect(html) {
        const template = parse(html), affected = [];
        template.content.querySelectorAll('*').forEach(el => {
            if (el.hasAttribute('style') || el.tagName === 'FONT' || ['face','color','size'].some(a=>el.hasAttribute(a) && ['FONT','SPAN','DIV','P'].includes(el.tagName)) || [...el.classList].some(c=>wordClass.test(c))) affected.push(el);
        });
        return affected.length;
    }
    function clean(html) {
        const template = parse(html);
        // Work from leaves up so converting wrappers cannot lose nested content or paragraph boundaries.
        [...template.content.querySelectorAll('*')].reverse().forEach(el => {
            const weight = el.style.fontWeight, italic = el.style.fontStyle === 'italic';
            const bold = /^(bold|bolder)$/.test(weight) || Number(weight) >= 600;
            if (bold || italic) {
                const wrap = node => {
                    if (node.nodeType === Node.ELEMENT_NODE && /^(SCRIPT|STYLE|PRE|CODE)$/.test(node.tagName)) return;
                    if (node.nodeType === Node.TEXT_NODE && node.textContent.trim()) {
                        let content = node;
                        for (const tag of [bold && 'strong', italic && 'em'].filter(Boolean)) {
                            if (node.parentElement?.closest(tag === 'strong' ? 'b,strong' : 'i,em')) continue;
                            const wrapper = document.createElement(tag); content.replaceWith(wrapper); wrapper.append(content); content = wrapper;
                        }
                    } else for (const child of [...node.childNodes]) wrap(child);
                };
                wrap(el);
            }
            el.removeAttribute('style');
            for (const c of [...el.classList]) if (wordClass.test(c)) el.classList.remove(c);
            if (!el.getAttribute('class')) el.removeAttribute('class');
            if (['FONT','SPAN','DIV','P'].includes(el.tagName)) for (const a of ['face','color','size']) el.removeAttribute(a);
            if (el.tagName === 'FONT' || (el.tagName === 'SPAN' && !el.attributes.length)) el.replaceWith(...el.childNodes);
            else if (el.tagName === 'DIV' && !el.attributes.length && ![...el.children].some(child=>blockTags.test(child.tagName))) {
                const p = document.createElement('p'); p.append(...el.childNodes); el.replaceWith(p);
            }
        });
        return template.innerHTML;
    }
    function button(label, fn, withIcon = false) {
        const b = document.createElement('button'); b.type = 'button'; b.className = 'nb-format-button';
        if (withIcon) b.innerHTML = icon;
        b.append(document.createTextNode(t(label))); b.addEventListener('click', fn); return b;
    }
    function reveal(el) {
        for (let parent = el.parentElement; parent; parent = parent.parentElement) {
            if (parent.matches('details')) parent.open = true;
            if (parent.matches('.section-item,.ce-array-item')) parent.classList.add('is-open');
        }
        el.scrollIntoView({block:'center',behavior:'smooth'});
    }
    function attach(options) {
        const {element, get, set, mount, focus, active = () => true} = options;
        for (const entry of registry) if (!entry.element.isConnected) registry.delete(entry);
        if (element._nbFormatReview) return element._nbFormatReview;
        let accepted = null, forced = false, previous = null;
        const notice = document.createElement('div'); notice.className = 'nb-format-notice'; notice.hidden = true;
        notice.setAttribute('role','status'); notice.setAttribute('aria-live','polite');
        const text = document.createElement('span'); text.className = 'nb-format-message';
        const actions = document.createElement('span'); actions.className = 'nb-format-actions';
        const cleanup = button('clean', () => { const html = get(); if (!inspect(html)) return; set(clean(html)); forced = false; accepted = null; update(); });
        const keep = button('keep', () => { accepted = get(); forced = false; update(); });
        actions.append(cleanup,keep); notice.append(text,actions); mount.append(notice);
        function update(manual = false) {
            const html = get();
            if (html !== previous) { forced = false; previous = html; }
            if (manual) { accepted = null; forced = true; }
            const count = inspect(html), show = active() && ((count && accepted !== html) || forced);
            notice.hidden = !show;
            if (show) { text.textContent = t(count ? 'detected' : 'clear'); actions.hidden = !count; }
        }
        const entry = {
            element, notice, update, get, active,
            label: options.label || (() => t('field')),
            focus() { reveal(element); focus(); update(true); },
            destroy() { registry.delete(entry); notice.remove(); delete element._nbFormatReview; }
        };
        element._nbFormatReview = entry; registry.add(entry);
        for (const toolbar of options.toolbars || []) {
            const b = button('check', () => update(true), true); b.className = 'nb-format-check';
            b.title = t('check'); b.setAttribute('aria-label',t('check'));
            // Icon only in compact text toolbars, with native tooltip and accessible label.
            b.lastChild.remove(); toolbar.append(b);
        }
        update(); return entry;
    }
    function scan(scope = document) {
        return [...registry].filter(entry => {
            if (!entry.element.isConnected) { registry.delete(entry); return false; }
            return scope.contains(entry.element) && inspect(entry.get());
        });
    }
    window.NbFormatReview = {icon,t,inspect,clean,attach,scan,button};
})();
