    // The generator only sees saved styles. Keep unsaved settings in a separate draft.
    const aiStyles = (function() {
        const picker = document.getElementById('aiStylePicker');
        const choices = document.getElementById('aiStyleChoices');
        const editor = document.getElementById('aiStyleEditor');
        const add = document.getElementById('aiStyleAdd');
        const prompt = document.getElementById('aiImagePrompt');
        const format = document.getElementById('aiImageFormat');
        const outputs = { transparent: 'ai.style_alpha', trim: 'ai.style_trim', webp: 'ai.style_webp' };
        let saved = [], draft, selected = '', typed = '', originalFormat = '';
        const shortcut = /(?<![\p{L}\p{N}_@.\/-])@([a-z0-9-]+)(?![\p{L}\p{N}_-])/giu;

        function element(tag, parent, cls, text) {
            const node = document.createElement(tag);
            if (cls) node.className = cls;
            if (text) node.textContent = text;
            if (tag === 'button') node.type = 'button';
            parent.append(node);
            return node;
        }
        function thumb(parent, path) {
            if (!path) {
                element('span', parent, 'ai-style-thumb ai-style-empty').setAttribute('aria-hidden', 'true');
                return;
            }
            const img = element('img', parent, 'ai-style-thumb');
            img.alt = '';
            img.src = '..' + path;
        }
        function current() {
            return saved.find(style => style.id === (typed || selected));
        }
        function separate(text) {
            let id = '';
            const subject = text.replace(shortcut, (match, key) => {
                if (!saved.some(style => style.id === key.toLowerCase())) return match;
                id = key.toLowerCase();
                return '';
            });
            return { id, subject: subject.trim() };
        }
        function sync(refresh = true) {
            const style = current();
            choices?.querySelectorAll('button').forEach(button => {
                button.setAttribute('aria-pressed', String(button.dataset.styleId === (style?.id || '')));
            });
            const info = document.getElementById('aiStyleOutput');
            if (info) {
                info.replaceChildren();
                if (style?.references.length) {
                    const refs = element('span', info, 'ai-style-samples');
                    for (const path of style.references) {
                        thumb(refs, path);
                        refs.lastChild.title = refs.lastChild.alt = path.split('/').pop();
                    }
                }
                const text = Object.keys(outputs).filter(key => style?.[key]).map(key => t(outputs[key])).join(' · ');
                if (text) element('span', info, '', text);
                info.hidden = !info.childElementCount;
            }
            if (format) {
                if (originalFormat) format.value = originalFormat;
                originalFormat = '';
                if (style?.webp || style?.transparent) {
                    originalFormat = format.value;
                    if (style.webp) format.value = 'webp';
                    else if (format.value === 'jpeg') format.value = 'png';
                }
                for (const option of format.options) {
                    option.disabled = style?.webp ? option.value !== 'webp' : !!style?.transparent && option.value === 'jpeg';
                }
            }
            if (refresh && typeof updateAiImageReferences === 'function') updateAiImageReferences();
        }
        function readPrompt(reset = false) {
            const id = separate(prompt?.value || '').id;
            if (!reset && id === typed) return;
            if (reset || id) selected = '';
            typed = id;
            sync();
        }
        prompt?.addEventListener('input', () => readPrompt());
        function renderPicker() {
            if (!picker || !choices) return;
            picker.hidden = !saved.length;
            choices.replaceChildren();
            if (!saved.some(s => s.id === selected)) selected = '';
            typed = separate(prompt.value).id;
            for (const style of [{ id: '', name: t('ai.style_default'), references: [] }, ...saved]) {
                const button = element('button', choices, 'ai-style-choice');
                button.dataset.styleId = style.id;
                thumb(button, style.references[0]);
                const label = element('span', button, '', style.name);
                if (style.id) element('small', label, '', '@' + style.id);
                button.addEventListener('click', () => {
                    if (typed) prompt.value = separate(prompt.value).subject;
                    typed = '';
                    selected = style.id;
                    sync();
                });
            }
            sync(false);
        }

        function renderEditor(openIndex = -1) {
            if (!editor || !add) return;
            editor.replaceChildren();
            add.disabled = draft.length >= 24;
            draft.forEach((style, index) => {
                const box = element('details', editor, 'ai-style-definition');
                box.open = index === openIndex;
                const header = element('summary', box);
                const preview = element('span', header);
                const title = element('strong', header);
                const tag = element('span', header, 'form-hint');
                const body = element('div', box, 'ai-style-body');
                const fields = element('div', body, 'ai-style-fields');
                function field(parent, key, label, max) {
                    const wrap = element('label', parent, 'form-group');
                    element('span', wrap, '', t(label));
                    const input = element(key === 'instructions' ? 'textarea' : 'input', wrap);
                    if (key === 'instructions') input.rows = 6;
                    else input.type = 'text';
                    input.dataset.styleField = key;
                    input.maxLength = max;
                    input.value = style[key];
                    input.required = true;
                    input.addEventListener('input', () => {
                        style[key] = input.value.trim();
                        updateTitle();
                    });
                    return input;
                }
                const name = field(fields, 'name', 'ai.style_name', 60);
                const id = field(fields, 'id', 'ai.style_id', 48);
                id.pattern = '[a-z0-9]+(?:-[a-z0-9]+)*';
                id.placeholder = 'ink';
                let autoId = !style.id;
                id.addEventListener('input', () => { autoId = !id.value; });
                name.addEventListener('input', () => {
                    if (!autoId) return;
                    id.value = style.id = style.name.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '')
                        .replace(/[^a-z0-9]+/g, '-').slice(0, 48).replace(/^-|-$/g, '');
                    updateTitle();
                });
                function updateTitle() {
                    title.textContent = style.name || t('ai.style_add');
                    tag.textContent = style.id ? '@' + style.id : '';
                }
                updateTitle();
                field(body, 'instructions', 'ai.style_instructions', 3000);
                const refs = element('div', body);
                element('span', refs, 'form-hint', t('ai.style_refs'));
                const strip = element('div', refs, 'ai-style-strip');
                function renderRefs() {
                    preview.replaceChildren();
                    thumb(preview, style.references[0]);
                    strip.replaceChildren();
                    style.references.forEach((path, i) => {
                        const item = element('div', strip, 'ai-style-reference');
                        const pin = element('button', item, 'ai-style-pin');
                        thumb(pin, path);
                        pin.title = t('ai.style_preview');
                        pin.setAttribute('aria-label', pin.title + ' · ' + path.split('/').pop());
                        pin.setAttribute('aria-pressed', String(!i));
                        pin.onclick = () => {
                            style.references.unshift(style.references.splice(i, 1)[0]);
                            renderRefs();
                        };
                        const remove = element('button', item, 'ai-reference-chip__remove', '×');
                        remove.setAttribute('aria-label', t('ai.image_reference_remove') + ' · ' + path.split('/').pop());
                        remove.onclick = () => {
                            style.references.splice(i, 1);
                            renderRefs();
                        };
                    });
                    const choose = element('button', strip, 'btn btn-secondary btn-sm', t('ai.image_reference_library'));
                    choose.onclick = () => {
                        NbImageManager.open(paths => {
                            const list = Array.from(new Set([].concat(paths).filter(Boolean).map(path => path.replace(/^\.\.\//, '/'))));
                            if (list.length > 6) return showToast(t('ai.style_refs'), 'warning');
                            style.references = list;
                            renderRefs();
                        }, style.references.slice(), { types: ['image'], type: 'image', multiple: true });
                    };
                }
                renderRefs();
                const options = element('div', body, 'ai-style-strip');
                for (const key of Object.keys(outputs)) {
                    const row = element('label', options, 'ai-style-flag');
                    const input = element('input', row);
                    input.type = 'checkbox';
                    input.checked = !!style[key];
                    input.dataset.styleField = key;
                    input.onchange = () => { style[key] = input.checked; };
                    element('span', row, '', t(outputs[key]));
                }
                element('small', body, 'form-hint', t('ai.style_alpha_hint'));
                const remove = element('button', body, 'btn btn-secondary btn-sm', t('btn.delete'));
                remove.onclick = () => {
                    if (style.name && !window.confirm(t('ai.style_delete') + ' ' + style.name)) return;
                    draft.splice(index, 1);
                    renderEditor();
                    add.focus();
                };
                if (box.open) name.focus();
            });
        }
        add?.addEventListener('click', () => {
            if (!draft) return;
            draft.push({ name: '', id: '', instructions: '', references: [], transparent: false, trim: false, webp: false });
            renderEditor(draft.length - 1);
        });
        return {
            load(styles) {
                saved = Array.isArray(styles) ? styles : [];
                draft = saved.map(s => ({ ...s, references: s.references.slice() }));
                renderEditor();
                renderPicker();
            },
            draft: () => draft && JSON.stringify(draft) !== JSON.stringify(saved) ? draft : undefined,
            id: () => current()?.id || '',
            refs: () => current()?.references.filter(path => !aiImageReferences?.some(ref => ref.path === path)).length || 0,
            readPrompt, separate
        };
    })();
