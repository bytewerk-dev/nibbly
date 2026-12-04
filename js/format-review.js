/* Optional presentation cleanup, not a security sanitizer. Never writes to the server. */
(() => {
    'use strict';
    const t = key => (window.NB_LANG || {})['format_review.' + key] || key;
    const icon = '<svg class="nb-format-icon" xmlns="http://www.w3.org/2000/svg" width="16" height="20" viewBox="0 0 11.7 14.7" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="1" stroke-linecap="round" stroke-linejoin="round" stroke-miterlimit="3" vector-effect="non-scaling-stroke" d="M5.35,14.1H1.913c-0.725,0-1.313-0.588-1.313-1.313V1.913C0.6,1.188,1.188,0.6,1.913,0.6H7.35l3.75,3.75v3"/><circle fill="none" stroke="currentColor" stroke-width="1" stroke-linecap="round" stroke-linejoin="round" stroke-miterlimit="3" vector-effect="non-scaling-stroke" cx="5.948" cy="8.573" r="3.435"/><path fill="none" stroke="currentColor" stroke-width="1" stroke-linecap="round" stroke-linejoin="round" stroke-miterlimit="3" vector-effect="non-scaling-stroke" d="M8.524,11.149l2.576,2.576"/><line fill="none" stroke="currentColor" stroke-width="1" stroke-linecap="round" stroke-linejoin="round" stroke-miterlimit="3" vector-effect="non-scaling-stroke" x1="2.513" y1="3.163" x2="5.339" y2="3.163"/></svg>';
    const registry = new Set();
    const importedClass = /^(?:Mso|Apple-(?:converted-space|style-span)$|wp-(?:block-|container-|element-|image-)|wp-caption(?:-text)?$|align(?:left|right|center|wide|full|none)$|is-(?:stacked-on-mobile|vertically-aligned-\w+|layout-[\w-]+|style-[\w-]+)$|has-(?:(?:[\w-]+-)?(?:color|background|font-size|gradient-background)|media-on-the-right|text-align-\w+)$)/i;
    const blockTags = /^(ADDRESS|ARTICLE|ASIDE|BLOCKQUOTE|CAPTION|DD|DETAILS|DIV|DL|DT|FIGCAPTION|FIGURE|H[1-6]|HR|LI|OL|P|PRE|SECTION|SUMMARY|TABLE|TD|TH|UL)$/;
    function parse(html) { const template = document.createElement('template'); template.innerHTML = html; return template; }
    function affected(el, all = false) {
        return el.hasAttribute('style') || el.tagName === 'FONT'
            || (['FONT','SPAN','DIV','P'].includes(el.tagName) && ['face','color','size'].some(a => el.hasAttribute(a)))
            || [...el.classList].some(c => all || importedClass.test(c));
    }
    function inspect(html, all = false) {
        return [...parse(html).content.querySelectorAll('*')].filter(el => affected(el, all)).length;
    }
    function cleanElements(elements, all) {
        for (const el of [...elements].reverse()) {
            const layout = el.tagName === 'DIV' && (all || [...el.classList].some(c => importedClass.test(c)));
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
            for (const c of [...el.classList]) if (all || importedClass.test(c)) el.classList.remove(c);
            if (!el.getAttribute('class')) el.removeAttribute('class');
            if (['FONT','SPAN','DIV','P'].includes(el.tagName)) for (const a of ['face','color','size']) el.removeAttribute(a);
            if (el.tagName === 'FONT' || (el.tagName === 'SPAN' && !el.attributes.length)) el.replaceWith(...el.childNodes);
            else if (el.tagName === 'DIV' && !el.attributes.length && ![...el.children].some(child=>blockTags.test(child.tagName))) {
                const p = document.createElement('p'); p.append(...el.childNodes); el.replaceWith(p);
            }
            else if (layout && !el.attributes.length) {
                // Preserve paragraph boundaries when a layout mixes blocks and loose text.
                let paragraph = null;
                for (const child of [...el.childNodes]) {
                    if (blockTags.test(child.nodeName)) { paragraph = null; continue; }
                    if (!paragraph && !child.textContent.trim() && child.nodeType === Node.TEXT_NODE) continue;
                    if (!paragraph) { paragraph = document.createElement('p'); child.before(paragraph); }
                    paragraph.append(child);
                }
                el.replaceWith(...el.childNodes);
            }
        }
    }
    function clean(html, all = false) {
        const template = parse(html);
        cleanElements(template.content.querySelectorAll('*'), all);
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
        let accepted = null, forced = false, previous = null, paste = null;
        const notice = document.createElement('div'); notice.className = 'nb-format-notice'; notice.hidden = true;
        notice.setAttribute('role','status'); notice.setAttribute('aria-live','polite');
        const text = document.createElement('span'); text.className = 'nb-format-message';
        const actions = document.createElement('span'); actions.className = 'nb-format-actions';
        const preview = document.createElement('div'); preview.className = 'nb-format-preview'; preview.hidden = true;
        const warning = document.createElement('p'), code = document.createElement('pre');
        function apply(all) {
            if (get() !== previous) { update(); return; }
            const scoped = !!paste;
            const result = scoped ? paste.result(all) : clean(get(), all);
            paste = null; forced = false; accepted = null; preview.hidden = true;
            set(result);
            if (scoped) accepted = get();
            update();
        }
        const cleanup = button('clean', () => apply(false));
        const strict = button('strip', () => {
            if (get() !== previous) { update(); return; }
            const scope = paste ? paste.fragment : get();
            warning.textContent = parse(scope).content.querySelector('.footnote') ? t('footnote_warning') : '';
            warning.hidden = !warning.textContent;
            code.textContent = clean(scope, true);
            preview.hidden = false;
        });
        const keep = button('keep', () => { accepted = get(); forced = false; paste = null; preview.hidden = true; update(); });
        preview.append(warning, code, button('apply_strip', () => apply(true)));
        actions.append(cleanup,strict,keep); notice.append(text,actions,preview); mount.append(notice);
        function update(manual = false) {
            const html = get();
            if (html !== previous || manual) { paste = null; preview.hidden = true; forced = false; previous = html; }
            if (manual) { accepted = null; forced = true; }
            const scope = paste ? paste.fragment : html;
            const count = inspect(scope);
            const hasClasses = !!parse(scope).content.querySelector('[class]');
            notice.hidden = !active() || (!forced && !paste && (!count || accepted === html));
            if (notice.hidden) return;
            text.textContent = t(paste ? 'pasted' : count ? 'detected' : hasClasses ? 'custom' : 'clear');
            cleanup.hidden = !count; strict.hidden = !hasClasses;
            actions.hidden = !count && !hasClasses;
        }
        function offer(fragment, result) {
            previous = get(); accepted = null; forced = false; preview.hidden = true;
            paste = {fragment, result}; update();
        }
        // Capture the exact source slice. Applying cleanup leaves surrounding source bytes intact.
        if (element instanceof HTMLTextAreaElement) element.addEventListener('paste', event => {
            const source = element.value;
            const left = source.slice(0, element.selectionStart), right = source.slice(element.selectionEnd);
            const fragment = event.clipboardData?.getData('text/plain').replace(/\r\n?/g, '\n');
            if (!fragment || !inspect(fragment, true)) return;
            event.preventDefault();
            if (!document.execCommand('insertText', false, fragment)) {
                element.setRangeText(fragment, element.selectionStart, element.selectionEnd, 'end');
                element.dispatchEvent(new Event('input', {bubbles:true}));
            }
            if (element.value === left + fragment + right) offer(fragment, all => left + clean(fragment, all) + right);
        });
        function insertPaste(surface, html, insert, serialize = root => root.innerHTML) {
            if (!inspect(html, true)) { insert(); return; }
            const selection = window.getSelection();
            if (!selection.rangeCount || !surface.contains(selection.getRangeAt(0).commonAncestorContainer)) { insert(); return; }
            // Build the replacement in a detached copy. A browser's native block paste can split a
            // figure from its caption or move its image into the preceding paragraph.
            const copy = surface.cloneNode(true), selected = selection.getRangeAt(0);
            function corresponding(node) {
                if (node === surface) return copy;
                const index = Array.prototype.indexOf.call(node.parentNode.childNodes, node);
                return corresponding(node.parentNode).childNodes[index];
            }
            const range = document.createRange();
            range.setStart(corresponding(selected.startContainer), selected.startOffset);
            range.setEnd(corresponding(selected.endContainer), selected.endOffset);
            range.deleteContents();
            const mark = document.createComment('nb-paste-' + Math.random().toString(36).slice(2));
            range.insertNode(mark);
            if ([...parse(html).content.children].some(el => blockTags.test(el.tagName))) {
                // Lift a block past inline wrappers and the current paragraph, keeping the text
                // on either side in separate paragraphs. Lists and table cells remain in place.
                while (mark.parentNode !== copy && (mark.parentNode.matches('p,h1,h2,h3,h4,h5,h6,pre') ||
                    !mark.parentNode.matches('address,article,aside,blockquote,dd,div,dt,figcaption,figure,li,section,td,th'))) {
                    const left = mark.parentElement, right = left.cloneNode(false);
                    while (mark.nextSibling) right.append(mark.nextSibling);
                    left.after(mark);
                    left.normalize(); right.normalize();
                    if (left.hasChildNodes()) right.removeAttribute('id'); else left.remove();
                    if (right.hasChildNodes()) mark.after(right);
                }
            }
            const [left, right] = serialize(copy).split('<!--' + mark.data + '-->');
            if (right === undefined) { insert(); return; }
            function replace(fragment) {
                return left + fragment + right;
            }
            set(replace(html));
            // Restore the caret at the end of the paste, also when the selection was mid-field.
            const cursorDoc = parse(left + html + '<!--' + mark.data + '-->' + right);
            const walker = document.createTreeWalker(cursorDoc.content, NodeFilter.SHOW_COMMENT);
            let cursor;
            while ((cursor = walker.nextNode()) && cursor.data !== mark.data) {}
            if (cursor) {
                const path = [];
                for (let n = cursor; n !== cursorDoc.content; n = n.parentNode) path.unshift(Array.prototype.indexOf.call(n.parentNode.childNodes, n));
                let parent = surface;
                for (const index of path.slice(0,-1)) parent = parent?.childNodes[index];
                if (parent) {
                    const caret = document.createRange(), offset = path.at(-1), before = cursor.previousSibling;
                    if (before?.nodeType === Node.TEXT_NODE && parent.childNodes[offset-1]?.nodeType === Node.TEXT_NODE) {
                        const text = parent.childNodes[offset-1];
                        caret.setStart(text, Math.min(before.length, text.length));
                    } else caret.setStart(parent, Math.min(offset, parent.childNodes.length));
                    caret.collapse(true); selection.removeAllRanges(); selection.addRange(caret);
                }
            }
            offer(html, all => replace(clean(html, all)));
        }
        const entry = {
            element, notice, update, get, active, insertPaste,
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
            return scope.contains(entry.element) && inspect(entry.get(), true);
        });
    }
    window.NbFormatReview = {icon,t,inspect,clean,attach,scan,button};
})();
