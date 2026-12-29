<?php if (!defined('NIBBLY_DASHBOARD')) { http_response_code(404); exit; } ?>
    // ============================================================
    // IMAGE MANAGER — thin wrappers around NbImageManager (js/image-manager.js)
    // ============================================================

    // Initialize the shared image manager component with dashboard dependencies.
    // (Deferred to end of script where CSRF_TOKEN and t() are defined.)
    window.addEventListener('DOMContentLoaded', function() {
        initDashboardImageManager();
    });

    function initDashboardImageManager() {
        if (!window.NbImageManager) return;
        NbImageManager.init({
            apiUrl: 'api.php',
            csrfToken: CSRF_TOKEN,
            t: function(key, params) {
                let s = NB_LANG[key] || key;
                if (params) {
                    for (const [k, v] of Object.entries(params)) {
                        s = s.replace('{' + k + '}', v);
                    }
                }
                return s;
            },
            showToast: function(msg, type) {
                if (typeof showToast === 'function') showToast(msg, type);
            },
            showConfirm: null,
            canGenerateImages: function() {
                return dashboardAiImageUsable === true;
            },
            openImageGenerator: function(prompt, aspectRatio) {
                openAiImageGenerator(prompt || '', aspectRatio || 'auto');
            },
            itemsPerPage: clampMediaPageSize(currentSettings?.dashboard?.mediaItemsPerPage)
        });
    }

    function browseImageForField(inputEl, previewEl) {
        NbImageManager.open(function(path) {
            inputEl.value = path;
            inputEl.dispatchEvent(new Event('input'));
            if (previewEl) {
                const img = previewEl.querySelector('img');
                if (img) { img.src = path.startsWith('/') ? '..' + path : path; img.style.display = ''; }
            }
            markDirty();
        }, inputEl ? inputEl.value : null, { types: ['image'], type: 'image' });
    }

    // Backward-compat globals (in case any onclick attribute still references them)
    window.openImageManager = function() { NbImageManager.open(null, null, { types: ['image', 'audio', 'video', 'document'] }); };
    window.closeImageManager = function() { NbImageManager.close(); };
    function normalizeOgImageInputPath(path) {
        path = (path || '').trim();
        if (path.startsWith('../assets/images/')) {
            return '/assets/images/' + path.substring('../assets/images/'.length);
        }
        if (path.startsWith('assets/images/')) {
            return '/' + path;
        }
        return path;
    }
    function isSupportedOgImagePath(path) {
        path = normalizeOgImageInputPath(path);
        if (!path) return true;
        var cleanPath = path.split('?')[0].split('#')[0].toLowerCase();
        return /^\/assets\/images\/.+\.(jpe?g|png|webp|gif)$/.test(cleanPath);
    }
    function setOgImageInputValue(input, path) {
        var normalized = normalizeOgImageInputPath(path);
        if (!isSupportedOgImagePath(normalized)) {
            showToast(t('editor.seo_og_image_format'), 'error');
            return false;
        }
        input.value = normalized;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        return true;
    }
    window.browseSeoOgImage = function() {
        const input = document.getElementById('seoOgImage');
        if (!input) return;
        NbImageManager.open(function(path) {
            if (setOgImageInputValue(input, path)) {
                markDirty();
            }
        }, input.value || null, { types: ['image'], type: 'image' });
    };
    window.browseSectionMedia = function(btn, type) {
        type = type || 'image';
        const input = btn.parentElement.querySelector('.section-field');
        const preview = btn.closest('.form-group').querySelector('.ce-image-preview');
        NbImageManager.open(function(path) {
            if (path && input) {
                input.value = path;
                input.dispatchEvent(new Event('input', { bubbles: true }));
                if (type === 'image' && preview) {
                    const src = path.startsWith('/') ? '..' + path : path;
                    preview.innerHTML = '<img src="' + escapeHtml(src) + '" alt="preview" onerror="this.style.display=\'none\'">';
                } else if (type === 'image') {
                    const previewDiv = document.createElement('div');
                    previewDiv.className = 'ce-image-preview';
                    const src = path.startsWith('/') ? '..' + path : path;
                    previewDiv.innerHTML = '<img src="' + escapeHtml(src) + '" alt="preview">';
                    input.parentElement.before(previewDiv);
                }
                markDirty();
            }
        }, input ? input.value : null, { types: [type], type: type });
    };
    window.browseSectionImage = function(btn) {
        window.browseSectionMedia(btn, 'image');
    };

    // One chronological history for fields, rich text and structural edits.
    let isDirty = false;
    const MAX_UNDO = 50;
    let undoStack = [], redoStack = [], historyPresent = null;
    let historyQueued = false, historyRestoring = false, historyGroup = null, historyTime = 0;
    let historyEditorId = 'editorContainer';
    const historyRoot = () => document.getElementById(historyEditorId);
    const historyFields = () => [...historyRoot().querySelectorAll('input, textarea, select, [contenteditable="true"]')];
    function historyFocus() {
        const el = document.activeElement, index = historyFields().indexOf(el);
        if (index < 0) return null;
        if (el.isContentEditable) {
            const selection = getSelection();
            if (!selection.rangeCount || !el.contains(selection.anchorNode)) return {index};
            const range = selection.getRangeAt(0), prefix = range.cloneRange();
            prefix.selectNodeContents(el); prefix.setEnd(range.startContainer, range.startOffset);
            return {index, start:prefix.toString().length, end:prefix.toString().length + range.toString().length, rich:true};
        }
        return {index, start:el.selectionStart, end:el.selectionEnd};
    }
    function restoreHistoryFocus(focus) {
        const el = focus && historyFields()[focus.index];
        if (!el) return;
        el.focus({preventScroll:true});
        if (focus.start == null) return;
        if (!focus.rich) { try { el.setSelectionRange(focus.start, focus.end); } catch (_) {} return; }
        const walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
        const nodes = []; while (walker.nextNode()) nodes.push(walker.currentNode);
        const point = offset => { for (const node of nodes) { if (offset <= node.length) return [node,offset]; offset -= node.length; } return [el,el.childNodes.length]; };
        const range = document.createRange(); range.setStart(...point(focus.start)); range.setEnd(...point(focus.end));
        getSelection().removeAllRanges(); getSelection().addRange(range);
    }
    function historyState() {
        let data;
        if (historyEditorId === 'newsEditorContainer') {
            data = collectNewsPost(true);
        } else {
            collectAllContent();
            data = {...currentContent};
            delete data.lastModified;
        }
        return {data:JSON.stringify(data), focus:historyFocus(),
            modes:[...historyRoot().querySelectorAll('.nb-page-modes input:checked')].map(el=>el.value),
            sections:[...historyRoot().querySelectorAll('.section-item')].map(el=>el.classList.contains('is-open'))};
    }
    function recordEditorHistory() {
        if (historyRestoring || !historyPresent || (historyEditorId === 'editorContainer' && !currentContent)) return;
        const next = historyState();
        if (next.data === historyPresent.data) return;
        const el = document.activeElement;
        const group = el?.matches('input:not([type=checkbox]):not([type=radio]),textarea,[contenteditable="true"]') ? el : null;
        const now = Date.now();
        if (!group || group !== historyGroup || now - historyTime > 750) {
            undoStack.push(historyPresent);
            if (undoStack.length > MAX_UNDO) undoStack.shift();
        }
        historyPresent = next; historyGroup = group; historyTime = now;
        redoStack = []; updateUndoRedoButtons();
    }
    function markDirty() {
        if (historyEditorId === 'editorContainer') isDirty = true;
        if (historyRestoring || historyQueued) return;
        historyQueued = true;
        queueMicrotask(() => { historyQueued = false; recordEditorHistory(); });
    }
    // Called before moving/adding/removing objects; also harmless on field focus.
    function pushUndoSnapshot() {
        recordEditorHistory(); historyGroup = null;
        if (historyPresent) { const {focus,modes,sections} = historyState(); Object.assign(historyPresent,{focus,modes,sections}); }
    }
    function applyEditorHistory(redo = false) {
        recordEditorHistory();
        const from = redo ? redoStack : undoStack, to = redo ? undoStack : redoStack;
        if (!from.length) return;
        to.push(historyPresent);
        const snapshot = from.pop(), scroll = window.scrollY;
        historyRestoring = true;
        try {
            if (historyEditorId === 'newsEditorContainer') {
                showPostEditor(JSON.parse(snapshot.data), true);
            } else {
                const modified = currentContent.lastModified, openPaths = getOpenGroupPaths();
                currentContent = JSON.parse(snapshot.data);
                if (modified !== undefined) currentContent.lastModified = modified;
                renderEditor(); restoreOpenGroupPaths(openPaths);
                historyRoot().querySelectorAll('.section-item').forEach((el,i) => { if (snapshot.sections?.[i]) el.classList.add('is-open'); });
                isDirty = true;
            }
            historyRoot().querySelectorAll('.nb-page-modes').forEach((el,i) => {
                const mode = [...el.querySelectorAll('input')].find(input=>input.value===snapshot.modes?.[i]);
                if (mode && !mode.checked) { mode.checked = true; mode.dispatchEvent(new Event('change',{bubbles:true})); }
            });
            restoreHistoryFocus(snapshot.focus);
            window.scrollTo({top:scroll,behavior:'instant'});
            historyPresent = historyState(); historyGroup = null;
        } finally { historyRestoring = false; }
        updateUndoRedoButtons();
    }
    function editorUndo() { applyEditorHistory(); }
    function editorRedo() { applyEditorHistory(true); }
    function updateUndoRedoButtons() {
        const news = historyEditorId === 'newsEditorContainer';
        const undo = document.getElementById(news ? 'newsUndoBtn' : 'undoBtn'), redo = document.getElementById(news ? 'newsRedoBtn' : 'redoBtn');
        const mac = /Mac|iPhone|iPad/.test(navigator.platform);
        if (undo) { undo.disabled = !undoStack.length; undo.title = t('editor.undo') + (mac ? ' (⌘Z)' : ' (Ctrl+Z)'); }
        if (redo) { redo.disabled = !redoStack.length; redo.title = t('editor.redo') + (mac ? ' (⇧⌘Z)' : ' (Ctrl+Shift+Z / Ctrl+Y)'); }
    }
    function clearUndoHistory(editorId = 'editorContainer') {
        historyEditorId = editorId;
        undoStack = []; redoStack = []; historyPresent = null; historyGroup = null;
        updateUndoRedoButtons();
    }
    function historyEnsurePresent() { if (!historyPresent && typeof historyState === 'function') historyPresent = historyState(); }
    document.addEventListener('beforeinput', event => {
        if (!historyRoot()?.contains(event.target) || event.target.closest('.nb-page-link-panel') || historyRestoring) return;
        if (event.inputType === 'historyUndo' || event.inputType === 'historyRedo') {
            event.preventDefault(); event.inputType === 'historyUndo' ? editorUndo() : editorRedo(); return;
        }
        recordEditorHistory();
        if (!['insertText','insertCompositionText','deleteContentBackward','deleteContentForward'].includes(event.inputType)) historyGroup = null;
        if (historyPresent) { const {focus,modes,sections} = historyState(); Object.assign(historyPresent,{focus,modes,sections}); }
    }, true);
    // Keep the text selection when using a toolbar button with the mouse.
    document.addEventListener('mousedown', event => {
        if (event.target.closest('#undoBtn,#redoBtn,#newsUndoBtn,#newsRedoBtn')) event.preventDefault();
    });

    function isDashboardElementVisible(el) {
        if (!el || el.hidden) return false;
        return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length);
    }

    function submitDashboardForm(form) {
        if (!form) return false;
        const submitter = form.querySelector('button[type="submit"]:not([disabled]), input[type="submit"]:not([disabled])');
        if (typeof form.requestSubmit === 'function') {
            form.requestSubmit(submitter || undefined);
        } else {
            form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
        }
        return true;
    }

    function triggerDashboardSaveShortcut() {
        const pageEditor = document.getElementById('editorContainer');
        if (currentContent && isDashboardElementVisible(pageEditor)) {
            saveContent();
            return true;
        }

        const newsEditor = document.getElementById('newsEditorContainer');
        if (isDashboardElementVisible(newsEditor)) {
            savePost();
            return true;
        }

        const eventEditor = document.getElementById('eventsEditorView');
        if (isDashboardElementVisible(eventEditor)) {
            saveCurrentEvent();
            return true;
        }

        const settingsTab = document.getElementById('settingsTab');
        if (isDashboardElementVisible(settingsTab)) {
            const activePanel = settingsTab.querySelector('.settings-panel.active');
            if (!activePanel) return false;

            if (activePanel.id === 'settingsPanel-menus') {
                const menuSaveBtn = document.getElementById('saveMenuOrderBtn');
                if (menuSaveBtn && !menuSaveBtn.disabled) {
                    menuSaveBtn.click();
                    return true;
                }
                return false;
            }

            return submitDashboardForm(activePanel.querySelector('form.settings-form'));
        }

        const iconsTab = document.getElementById('iconsTab');
        if (isDashboardElementVisible(iconsTab)) {
            return submitDashboardForm(document.getElementById('iconManagerForm'));
        }

        return false;
    }

    // Keyboard shortcuts for save and undo/redo
    document.addEventListener('keydown', function(e) {
        const tag = document.activeElement?.tagName;
        const isTyping = tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || document.activeElement?.isContentEditable;
        if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 's') {
            e.preventDefault();
            triggerDashboardSaveShortcut();
            return;
        }
        if ((e.metaKey || e.ctrlKey) && ['z','y'].includes(e.key.toLowerCase())) {
            const root = historyRoot();
            if (!historyPresent || !isDashboardElementVisible(root) || root.inert || document.querySelector('.nb-page-tools')) return;
            if (isTyping && (!root.contains(document.activeElement) || document.activeElement.closest('.nb-page-link-panel'))) return;
            e.preventDefault();
            if (e.shiftKey || e.key.toLowerCase() === 'y') editorRedo(); else editorUndo();
            return;
        }
        if (!currentContent || isTyping) return;
        if (e.key === '/') {
            const search = document.getElementById('sectionSearchInput');
            if (search) {
                e.preventDefault();
                search.focus();
            }
            return;
        }
        if (e.key === 'j' || e.key === 'k') {
            e.preventDefault();
            const direction = e.key === 'j' ? 1 : -1;
            const next = Math.max(0, Math.min(activeSectionIndex + direction, (currentContent.sections || []).length - 1));
            scrollToSection(next);
            return;
        }
        if (e.altKey && (e.key === 'ArrowUp' || e.key === 'ArrowDown')) {
            e.preventDefault();
            const direction = e.key === 'ArrowDown' ? 1 : -1;
            reorderSection(activeSectionIndex, activeSectionIndex + direction);
        }
    });

    // Array manipulation
    function getNestedValue(obj, path) {
        return path.split('.').reduce((o, k) => (o && o[k] !== undefined) ? o[k] : undefined, obj);
    }

    function setNestedValue(obj, path, value) {
        const keys = path.split('.');
        let current = obj;
        for (let i = 0; i < keys.length - 1; i++) {
            const k = keys[i];
            if (current[k] === undefined) {
                current[k] = isNaN(keys[i + 1]) ? {} : [];
            }
            current = current[k];
        }
        current[keys[keys.length - 1]] = value;
    }

    // Frontend repeaters use numbered objects; keep their storage shape intact.
    let editorListDrag = null;
    function isEditorList(value, path = '') {
        if (Array.isArray(value)) return true;
        if (!value || typeof value !== 'object') return false;
        const keys = Object.keys(value);
        return keys.length ? keys.every((key, i) => key === String(i)) : path.endsWith('.items');
    }

    function storeEditorList(path, original, items) {
        setNestedValue(currentContent, path, Array.isArray(original) ? items : Object.fromEntries(items.map((item, i) => [String(i), item])));
    }

    function reorderEditorList(basePath, from, to) {
        const original = getNestedValue(currentContent, basePath);
        if (!isEditorList(original, basePath) || !Number.isInteger(from) || !Number.isInteger(to)
            || from === to || from < 0 || to < 0 || from >= Object.keys(original).length || to >= Object.keys(original).length) return;
        pushUndoSnapshot(); // Collect pending field edits before moving their item.
        const current = getNestedValue(currentContent, basePath);
        const items = Object.values(current);
        const indices = items.map((_, i) => i);
        items.splice(to, 0, items.splice(from, 1)[0]);
        indices.splice(to, 0, indices.splice(from, 1)[0]);
        const openPaths = new Set([...getOpenGroupPaths()].map(path => {
            if (!path.startsWith(basePath + '.')) return path;
            const parts = path.slice(basePath.length + 1).split('.');
            const oldIndex = Number(parts[0]);
            if (!Number.isInteger(oldIndex) || !indices.includes(oldIndex)) return path;
            parts[0] = String(indices.indexOf(oldIndex));
            return basePath + '.' + parts.join('.');
        }));
        storeEditorList(basePath, current, items);
        renderEditor();
        restoreOpenGroupPaths(openPaths);
        markDirty();
    }

    function addArrayItem(basePath, defaults) {
        pushUndoSnapshot();
        const openPaths = getOpenGroupPaths();
        const original = getNestedValue(currentContent, basePath);
        if (!isEditorList(original, basePath)) return;
        const arr = Object.values(original);

        if (defaults) {
            arr.push(structuredClone(defaults));
        } else if (arr.length > 0 && typeof arr[0] === 'object' && arr[0] !== null) {
            const blank = value => {
                if (value?.type === 'content-reference') return {type:'content-reference',kind:value.kind||'',categories:[...(value.categories||[])],directChildren:value.directChildren===true,pageType:value.pageType||'',target:'',label:''};
                if (Array.isArray(value)) return [];
                if (value && typeof value === 'object') return Object.fromEntries(Object.entries(value).map(([k,v])=>[k,blank(v)]));
                return typeof value === 'boolean' ? false : typeof value === 'number' ? 0 : '';
            };
            arr.push(blank(arr[0]));
        } else {
            arr.push('');
        }
        // Auto-open the new item
        openPaths.add(basePath + '.' + (arr.length - 1));
        storeEditorList(basePath, original, arr);
        renderEditor();
        restoreOpenGroupPaths(openPaths);
        markDirty();
    }

    function removeArrayItem(basePath, index) {
        pushUndoSnapshot();
        const openPaths = getOpenGroupPaths();
        const original = getNestedValue(currentContent, basePath);
        if (!isEditorList(original, basePath)) return;
        const arr = Object.values(original);
        arr.splice(index, 1);
        storeEditorList(basePath, original, arr);
        renderEditor();
        restoreOpenGroupPaths(openPaths);
        markDirty();
    }

    function moveArrayItem(basePath, index, direction) {
        reorderEditorList(basePath, index, index + direction);
    }

    // Collect all content from the form back into currentContent
    function collectAllContent() {
        if(typeof PageDirectory!=='undefined')PageDirectory.collect(currentContent);
        // Collect page settings (title, description, nav, breadcrumb)
        collectPageSettings();

        // The dashboard keeps other editors mounted while the page editor is open.
        const editor = document.getElementById('editorContainer');
        editor.querySelectorAll('input[data-path], select[data-path], textarea[data-path]').forEach(el => {
            const path = el.dataset.path;
            if (el.dataset.defaultValue === el.value && getNestedValue(currentContent, path) === undefined) return;
            let value;
            if (el.dataset.type === 'boolean') {
                value = el.checked;
            } else if (el.dataset.type === 'number') {
                value = Number(el.value);
            } else {
                value = el.value;
            }
            setNestedValue(currentContent, path, value);
        });
        editor.querySelectorAll('[data-icon-playback-path]').forEach(el => {
            const path = el.dataset.iconPlaybackPath.split('.');
            const key = path.pop();
            const owner = path.length ? getNestedValue(currentContent, path.join('.')) : currentContent;
            const playback = el.placement.value;
            if (Object.keys(playback).length) owner[key] = playback;
            else delete owner[key];
        });

        editor.querySelectorAll('[data-content-reference-path]').forEach(el => {
            if(el.nbReference)setNestedValue(currentContent,el.dataset.contentReferencePath,el.nbReference.read());
        });

        // Collect sections (legacy)
        collectSectionData();
    }

    function galleryLayoutFieldsHtml(block) {
        const layout = ['grid', 'natural', 'full'].includes(block.layout) ? block.layout : 'column';
        const layouts = ['column', 'grid', 'natural', 'full'].map(value =>
            `<option value="${value}"${layout === value ? ' selected' : ''}>${escapeHtml(t('news.gallery_layout_' + value))}</option>`
        ).join('');
        const columns = ['5', '4', '3', '2'].map(value =>
            `<option value="${value}"${String(block.columns) === value ? ' selected' : ''}>${value}</option>`
        ).join('');
        return `<div class="nb-gallery-settings">
            <label class="nb-news-gallery-layout">${escapeHtml(t('news.gallery_layout'))}
                <select class="section-field ce-input nb-news-gallery-layout-select" data-key="layout">${layouts}</select>
            </label>
            <label class="nb-news-gallery-layout nb-gallery-columns">${escapeHtml(t('people.columns'))}
                <select class="section-field ce-input" data-key="columns"><option value="">${escapeHtml(t('option.default'))}</option>${columns}</select>
            </label>
        </div>`;
    }

    // Form fields of one block from its registry definition (shared with the news editor, scripts/news.php)
    function sectionFieldsHtml(section, def) {
        if (section.type === 'gallery') return galleryLayoutFieldsHtml(section);
        let content = '';
        if (!def || !def.fields) return content;
        const imageColumns = section.type === 'image' ? { media: [], options: [] } : null;
        for (const field of def.fields) {
        const fieldStart = content.length;
        const val = escapeHtml(section[field.key] ?? '');
        const fieldClass = 'section-field-group section-field-group--' + String(field.key || 'field').replace(/[^a-z0-9_-]/gi, '-').toLowerCase();
        switch (field.type) {
            case 'content-reference':
                content += `<div data-section-reference-key="${escapeHtml(field.key)}"></div>`;
                break;
            case 'input':
            case 'url':
            case 'number':
                content += `<div class="form-group ${fieldClass}">
                    <label>${field.label}</label>
                    <input type="${field.type === 'input' ? 'text' : field.type}" class="section-field" data-key="${field.key}" value="${val}" placeholder="${field.label}...">
                    ${field.hint ? `<small style="color: #666;">${field.hint}</small>` : ''}
                </div>`;
                break;
            case 'textarea':
                content += `<div class="form-group ${fieldClass}">
                    <label>${field.label}</label>
                    <textarea class="section-field" data-key="${field.key}" placeholder="${field.label}...">${val}</textarea>
                </div>`;
                break;
            case 'wysiwyg':
                content += `<div class="form-group html-editor ${fieldClass}">
                    <label>${field.label} (HTML)</label>
                    <textarea class="section-field" data-key="${field.key}">${val}</textarea>
                </div>`;
                break;
            case 'select':
                const opts = (field.options || []).map(o =>
                    `<option value="${o.value}"${section[field.key] === o.value ? ' selected' : ''}>${o.label}</option>`
                ).join('');
                content += `<div class="form-group ${fieldClass}">
                    <label>${field.label}</label>
                    <select class="section-field" data-key="${field.key}">${opts}</select>
                </div>`;
                break;
            case 'checkbox':
                content += `<div class="form-group ${fieldClass}">
                    <label class="checkbox-label"><input type="checkbox" class="section-field" data-key="${field.key}"${section[field.key] ? ' checked' : ''}><span>${field.label}</span></label>
                </div>`;
                break;
            case 'image':
                const imgSrc = val ? (val.startsWith('/') ? '..' + val : val) : '';
                content += `<div class="form-group ${fieldClass}">
                    <label>${field.label}</label>
                    ${imgSrc ? `<div class="ce-image-preview"><img src="${escapeHtml(imgSrc)}" alt="preview" onerror="this.style.display='none'"></div>` : ''}
                    <div class="ce-image-input-row">
                        <input type="text" class="section-field ce-input" data-key="${field.key}" value="${val}" placeholder="Path to image...">
                        <button type="button" class="btn btn-secondary btn-sm" onclick="browseSectionImage(this)">${t('btn.browse')}</button>
                    </div>
                </div>`;
                break;
            case 'audio':
                content += `<div class="form-group ${fieldClass}">
                    <label>${field.label}</label>
                    <div class="ce-image-input-row">
                        <input type="text" class="section-field ce-input" data-key="${field.key}" value="${val}" placeholder="Path to audio file...">
                        <button type="button" class="btn btn-secondary btn-sm" onclick="browseSectionMedia(this, 'audio')">${t('btn.browse')}</button>
                    </div>
                </div>`;
                break;
        }
        if (imageColumns) imageColumns[['src', 'image', 'lightbox'].includes(field.key) ? 'media' : 'options'].push(content.slice(fieldStart));
        }
        if (imageColumns) return `<div class="nb-image-fields-media">${imageColumns.media.join('')}</div><div class="nb-image-fields-options">${imageColumns.options.join('')}</div>`;
        return content;
    }

    // Add section element (registry-driven)
    function addSectionElement(section, index, container) {
        if (!container) container = document.getElementById('sectionsLegacyContainer');
        const div = document.createElement('div');
        div.className = 'section-item is-open';
        div.id = `section-${index}`;
        div.dataset.index = index;
        div.dataset.type = section.type;
        div.dataset.search = getSectionSearchText(section, index);
        div.dataset.editorSectionId = div.id;
        div.dataset.editorSectionKind = 'section';
        div.setAttribute('draggable', 'true');

        const def = window.BlockTypeRegistry?.[section.type];
        const typeLabel = getSectionTypeLabel(section);
        const preview = getSectionPreview(section);
        const fullTitle = getSectionHeading(section, index);
        const issues = getSectionIssues(section, index, currentContent.sections || []);
        const issueLabel = issues.length === 1
            ? t('editor.section_issue', {count: issues.length})
            : t('editor.section_issues', {count: issues.length});

        // Build form fields from registry
        const content = sectionFieldsHtml(section, def);

        div.innerHTML = `
            <div class="section-header">
                <div class="section-heading">
                    <button type="button" class="section-drag-handle" draggable="true" title="${t('editor.drag_section')}" aria-label="${t('editor.drag_section')}">⋮⋮</button>
                    <button type="button" class="section-toggle-btn" onclick="toggleSectionOpen(${index})" aria-expanded="true" title="${t('editor.collapse_section')}" aria-label="${t('editor.collapse_section')}"></button>
                    <span class="section-index-label">${index + 1}</span>
                    <span class="section-type ${section.type}">${typeLabel}</span>
                    <span class="section-title-preview" title="${escapeHtml(fullTitle)}">${preview ? escapeHtml(preview) : 'Section ' + (index + 1)}</span>
                    ${issues.length ? `<span class="section-issue-badge" title="${escapeHtml(issues.join('\n'))}">${escapeHtml(issueLabel)}</span>` : ''}
                </div>
                <div class="section-actions">
                    <button type="button" class="btn btn-sm btn-secondary nb-icon-action" title="${t('news.block_up')}" aria-label="${t('news.block_up')}" onclick="moveSection(${index}, -1)">&#8593;</button>
                    <button type="button" class="btn btn-sm btn-secondary nb-icon-action" title="${t('news.block_down')}" aria-label="${t('news.block_down')}" onclick="moveSection(${index}, 1)">&#8595;</button>
                    <button type="button" class="btn btn-sm btn-secondary nb-icon-action nb-icon-action--danger section-delete-btn" onclick="deleteSection(${index})" title="${t('section.delete')}" aria-label="${t('section.delete')}">${icon('trash', 14)}</button>
                </div>
            </div>
            <div class="section-fields">${content}</div>
        `;
        if (window.NbElements) div.querySelector('.section-actions').prepend(dashboardElementButtons(index));
        // A section without fields (e.g. a divider) has nothing to fold
        if (def?.siteModule && def.itemList) {
            const fields = div.querySelector('.section-fields');
            for (const field of def.layoutFields || []) {
                renderModuleField(fields, field, section, 'sections.' + index);
            }
            const key = def.itemList.key;
            renderArrayField(fields, Object.values(section.data?.[key] || []), 'sections.' + index + '.data.' + key, def);
        } else if (def?.siteModule) {
            const fields = div.querySelector('.section-fields');
            renderObjectFields(fields, section.data || {}, 'sections.' + index + '.data');
        }
        if (!content.trim() && !def?.siteModule) div.querySelector('.section-toggle-btn')?.remove();

        mountSectionReferences(div,section,()=>markDirty());
        container.appendChild(div);
        div.addEventListener('dragstart', e => {
            if (!e.target.closest('.section-drag-handle') && !e.target.closest('.section-header')) {
                e.preventDefault();
                return;
            }
            sectionDragIndex = index;
            e.dataTransfer.effectAllowed = 'move';
            div.classList.add('is-dragging');
        });
        div.addEventListener('dragend', () => {
            sectionDragIndex = null;
            document.querySelectorAll('.is-dragging, .is-drop-target').forEach(el => el.classList.remove('is-dragging', 'is-drop-target'));
        });
        div.addEventListener('dragover', e => {
            e.preventDefault();
            div.classList.add('is-drop-target');
        });
        div.addEventListener('dragleave', () => div.classList.remove('is-drop-target'));
        div.addEventListener('drop', e => {
            e.preventDefault();
            div.classList.remove('is-drop-target');
            reorderSection(sectionDragIndex, index);
        });
        sectionCounter++;
    }

    // Add new section (registry-driven)
    function addSection(type, insertIndex) {
        pushUndoSnapshot();
        if (!currentContent) {
            currentContent = { sections: [] };
        }
        if (!currentContent.sections) {
            currentContent.sections = [];
        }

        const def = window.BlockTypeRegistry?.[type];
        const defaults = def?.defaults ? JSON.parse(JSON.stringify(def.defaults)) : {};
        const newSection = {
            id: 'section_' + Date.now(),
            type: type,
            ...defaults
        };

        const targetIndex = Number.isInteger(insertIndex)
            ? Math.max(0, Math.min(insertIndex, currentContent.sections.length))
            : currentContent.sections.length;
        if (currentContent.editorLayout === 'native') {
            const display = currentContent.sections[Math.max(0,targetIndex-1)]?.display;
            if (display) newSection.display = display;
        }
        currentContent.sections.splice(targetIndex, 0, newSection);
        renderEditor();
        setActiveSection(targetIndex);
        requestAnimationFrame(() => scrollToSection(targetIndex));
        markDirty();
    }

    // Move section
    function moveSection(index, direction) {
        const newIndex = index + direction;
        if (newIndex < 0 || newIndex >= currentContent.sections.length) return;
        reorderSection(index, newIndex);
    }

    // Delete section
    function deleteSection(index) {
        pushUndoSnapshot();
        currentContent.sections.splice(index, 1);
        renderEditor();
        markDirty();
    }

    // Collect form data (registry-driven)
    function collectSectionData() {
        if (!Array.isArray(currentContent.sections)) return;
        getSectionItems().forEach((el, index) => {
            const section = currentContent.sections[index];
            if (!section) return;

            el.querySelectorAll('[data-section-reference-key]').forEach(host=>{if(host.nbReference)section[host.dataset.sectionReferenceKey]=host.nbReference.read();});
            // Read all fields with data-key attributes
            el.querySelectorAll('.section-field').forEach(fieldEl => {
                const key = fieldEl.dataset.key;
                if (!key) return;

                if (section.type === 'gallery' && key === 'columns' && !fieldEl.value) {
                    delete section.columns;
                } else if (fieldEl.type === 'checkbox') {
                    if (fieldEl.checked) {
                        section[key] = fieldEl.checked;
                    } else {
                        delete section[key];
                    }
                } else {
                    section[key] = fieldEl.value || '';
                }
            });
        });
    }

    function mountSectionReferences(container, section, onChange) {
        container.querySelectorAll('[data-section-reference-key]').forEach(host=>{
            NbContentReference.mount(host,{value:section[host.dataset.sectionReferenceKey],apiUrl:'api.php',lang:document.getElementById('langSelect')?.value,onChange,
                chooseImage:(callback,src)=>NbImageManager.open(callback,src,{types:['image'],type:'image'})});
        });
    }
