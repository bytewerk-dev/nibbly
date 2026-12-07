// Native field controls shared by the draft preview and site newsletter readers.
(() => {
    'use strict';
    const fields = {
        subject: {subject: 'subject'},
        heading: {text: 'block_heading', level: 'size', align: 'align'},
        text: {html: 'block_text'},
        image: {src: 'image_path', alt: 'image_alt', link: 'image_link', width: 'image_width'},
        button: {label: 'button_label', url: 'button_url', align: 'align'},
        spacer: {height: 'spacer_height'},
        post: {title: 'post_title', excerpt: 'post_excerpt', url: 'post_url', label: 'post_label', image: 'image_path'}
    };
    const fieldOptions = {
        align: [['left', 'align_left'], ['center', 'align_center']],
        level: [[1, 'size_large'], [2, 'size_medium'], [3, 'size_small']]
    };

    function mount(container, block, {tr, openImageManager, imageWidth = false, prefix = 'newsletter-draft'}) {
        const inputs = new Map();
        if (block.type === 'divider') {
            const hint = document.createElement('p');
            hint.textContent = tr('divider_hint');
            container.append(hint);
        }
        for (const [name, labelKey] of Object.entries(fields[block.type] || {})) {
            if (name === 'width' && !imageWidth) continue;
            const row = document.createElement('div');
            row.className = 'editor-field';
            const label = document.createElement('label');
            label.textContent = tr(labelKey);
            const input = document.createElement(fieldOptions[name] ? 'select' : ['html', 'excerpt'].includes(name) ? 'textarea' : 'input');
            label.htmlFor = input.id = prefix + '-' + name;
            if (fieldOptions[name]) {
                for (const [value, label] of fieldOptions[name]) input.add(new Option(tr(label), value));
            } else if (['width', 'height'].includes(name)) {
                input.type = 'number';
                input.min = name === 'width' ? 16 : 8;
                input.max = name === 'width' ? 1200 : 80;
            } else if (input.tagName === 'INPUT') input.type = 'text';
            if (name === 'subject') { input.required = true; input.maxLength = 200; }
            input.value = block[name] ?? '';
            inputs.set(name, {input, original: input.value});
            row.append(label, input); container.append(row);
            if (name === 'html') {
                row.classList.add('html-editor');
                input.classList.add('section-field'); input.dataset.key = 'html';
                window.NbRichEditor.richEditor(row, prefix, {markDirty() {}, pushUndoSnapshot() {}});
            }
            if (name === 'src' || name === 'image') {
                const choose = document.createElement('button');
                choose.type = 'button'; choose.className = 'editor-btn editor-btn-secondary';
                choose.textContent = tr('choose_image');
                choose.onclick = () => openImageManager(path => { input.value = path.startsWith('assets/') ? '/' + path : path; }, null, input.value);
                row.append(choose);
            }
        }
        return () => {
            const delta = {};
            for (const [name, {input, original}] of inputs) if (input.value !== original) delta[name] = input.value;
            return delta;
        };
    }
    window.NibblyNewsletterFields = {mount, supports: type => Object.hasOwn(fields, type)};
})();
