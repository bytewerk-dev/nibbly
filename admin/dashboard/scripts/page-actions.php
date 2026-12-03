<?php if (!defined('NIBBLY_DASHBOARD')) { http_response_code(404); exit; } ?>
    // Save content
    async function saveContent() {
        collectAllContent();

        currentContent.page = currentPage;
        currentContent.lang = document.getElementById('langSelect').value;

        try {
            const formData = new FormData();
            formData.append('action', 'save');
            formData.append('page', currentPage);
            formData.append('content', JSON.stringify(currentContent));
            // The menu checkboxes show the managed menus' state, so they decide there.
            if (document.querySelector('[data-nav-location]')) formData.append('nav_sync', '1');
            formData.append('csrf_token', CSRF_TOKEN);

            const response = await fetch('api.php', {
                method: 'POST',
                body: formData
            });

            const result = await response.json();

            if (result.success) {
                showToast(t('toast.saved'), 'success');
                isDirty = false;
                currentContent.lastModified = result.data.lastModified;
                if (result.data.seoHealth) {
                    const lang = document.getElementById('langSelect').value;
                    const page = document.getElementById('pageSelect').value;
                    currentSeoHealth = result.data.seoHealth;
                    setPageSeoHealth(lang, page, result.data.seoHealth);
                    updateEditorSeoHealth(result.data.seoHealth);
                }
                document.getElementById('lastModified').textContent =
                    t('editor.last_saved', {date: formatDateShort(result.data.lastModified)});
                loadBackups();
                return true;
            }
            showToast(result.message, 'error');
        } catch (error) {
            showToast(t('toast.error_saving', {message: error.message}), 'error');
        }
        return false;
    }

    // Load backups
    async function loadBackups() {
        const page = currentPage;
        try {
            const response = await fetch(`api.php?action=backups&page=${encodeURIComponent(page)}`);
            const result = await response.json();

            if (!result.success) throw new Error(result.message);
            if (page === currentPage) renderBackups(result.data);
        } catch (error) {
            if (page === currentPage) document.getElementById('backupList').textContent = error.message;
        }
    }

    function renderBackups(backups) {
        const container = document.getElementById('backupList');

        if (backups.length === 0) {
            container.innerHTML = '<p style="color: #666;">' + t('backups.no_backups') + '</p>';
            return;
        }

        container.innerHTML = backups.map(backup => `
            <div class="backup-item">
                <div class="backup-info">
                    <span class="backup-date">${backup.date}</span>
                    <span class="backup-time">${backup.time}</span>
                    ${backup.pinned ? '<strong class="backup-pin-label">' + escapeHtml(backup.label || t('history.protected')) + '</strong>' : ''}
                </div>
                ${renderBackupActions(backup.filename, 'previewBackup', 'restoreBackup', 'deleteBackup', backup)}
            </div>
        `).join('');
        container.querySelectorAll('[data-backup-protection]').forEach((button, i) => {
            button.onclick = () => editBackupProtection(currentPage, backups[i]);
        });
    }

    function editBackupProtection(page, backup) {
        const title = t(backup.pinned ? 'history.edit' : 'history.pin');
        const update = async pin => {
            const label = document.getElementById('backupPinLabel').value;
            const body = new URLSearchParams({action: 'protect-page-backup', csrf_token: CSRF_TOKEN,
                page, backup: backup.filename, pin: pin ? '1' : '0', label});
            try {
                const result = await (await fetch('api.php', {method: 'POST', body})).json();
                if (!result.success) throw new Error(result.message);
                closeModal();
                showToast(t('toast.saved'), 'success');
                await loadBackups();
            } catch (error) {
                showToast(error.message, 'error');
            }
        };
        showModal(title, '<label for="backupPinLabel">' + escapeHtml(t('history.label')) + '</label>' +
            '<input type="text" id="backupPinLabel" maxlength="120">', () => update(true), {
                html: true, confirmClass: 'btn btn-primary', confirmText: t('btn.save'), focusSelector: '#backupPinLabel',
                altText: backup.pinned ? t('history.unpin') : '', onAlt: () => update(false)
            });
        document.getElementById('backupPinLabel').value = backup.label || '';
    }

    // Icon buttons of a backup entry (pages and posts alike): view, restore and, set apart, delete
    // in the quiet red style of the section delete button. The handlers get the backup's filename.
    function renderBackupActions(filename, viewFn, restoreFn, deleteFn, pageBackup = null) {
        const file = escapeHtml(filename);
        const button = (fn, cls, iconName, label) => `<button type="button" class="btn btn-sm btn-secondary ${cls}" onclick="${fn}('${file}')" title="${escapeHtml(label)}" aria-label="${escapeHtml(label)}">${icon(iconName, 14)}</button>`;
        const protectionLabel = pageBackup ? t(pageBackup.pinned ? 'history.edit' : 'history.pin') : '';
        return `<div class="backup-actions">
            ${button(viewFn, 'backup-view-btn', 'eye', t('backups.view'))}
            ${button(restoreFn, 'backup-restore-btn', 'restore', t('backups.restore'))}
            ${pageBackup ? `<button type="button" class="btn btn-sm btn-secondary" data-backup-protection aria-pressed="${pageBackup.pinned}" aria-label="${protectionLabel}" title="${protectionLabel}">${icon('bookmark', 14)}</button>` : ''}
            ${pageBackup?.pinned ? '' : button(deleteFn, 'section-delete-btn', 'trash', t('backups.delete'))}
        </div>`;
    }

    async function previewBackup(filename) {
        try {
            const response = await fetch(`api.php?action=preview-backup&backup=${filename}`);
            const result = await response.json();

            if (result.success) {
                showModal(
                    t('backups.view'),
                    renderBackupPreview(result.data),
                    closeModal,
                    {
                        html: true,
                        modalClass: 'modal-backup-preview',
                        confirmText: t('btn.close'),
                        confirmClass: 'btn btn-primary'
                    }
                );
            } else {
                showToast(result.message, 'error');
            }
        } catch (error) {
            showToast(t('toast.error_generic', {message: error.message}), 'error');
        }
    }

    function flattenBackupPreviewFields(value, prefix, rows) {
        if (Array.isArray(value)) {
            if (value.length === 0) {
                rows.push({ name: prefix || '[]', value: '[]' });
                return;
            }
            var allScalar = value.every(function(item) {
                return item === null || typeof item !== 'object';
            });
            if (allScalar) {
                rows.push({
                    name: prefix || '[]',
                    value: value.map(formatBackupPreviewValue).join(', ')
                });
                return;
            }
            value.forEach(function(item, index) {
                flattenBackupPreviewFields(item, (prefix ? prefix : '') + '[' + index + ']', rows);
            });
            return;
        }

        if (value && typeof value === 'object') {
            var keys = Object.keys(value);
            if (keys.length === 0) {
                rows.push({ name: prefix || '{}', value: '{}' });
                return;
            }
            keys.forEach(function(key) {
                flattenBackupPreviewFields(value[key], prefix ? prefix + '.' + key : key, rows);
            });
            return;
        }

        rows.push({ name: prefix || 'value', value: formatBackupPreviewValue(value) });
    }

    function formatBackupPreviewValue(value) {
        if (value === null) return 'null';
        if (value === undefined) return '';
        if (typeof value === 'boolean') return value ? 'true' : 'false';
        if (typeof value === 'number') return String(value);
        var text = String(value);
        return text === '' ? '—' : text;
    }

    function renderBackupPreview(data) {
        var rows = [];
        flattenBackupPreviewFields(data, '', rows);
        if (!rows.length) {
            return '<div class="backup-preview-modal"><p class="backup-preview-empty">Keine Inhalte im Backup gefunden.</p></div>';
        }
        return '<div class="backup-preview-modal">' + rows.map(function(row) {
            return '<article class="backup-preview-field">' +
                '<div class="backup-preview-field__name" title="' + escapeHtml(row.name) + '">' + escapeHtml(row.name) + '</div>' +
                '<div class="backup-preview-field__value">' + escapeHtml(row.value) + '</div>' +
            '</article>';
        }).join('') + '</div>';
    }

    function restoreBackup(filename) {
        showModal(t('modal.restore_backup'),
            t('modal.restore_backup_confirm'),
            async () => {
                try {
                    const formData = new FormData();
                    formData.append('action', 'restore');
                    formData.append('backup', filename);
                    formData.append('csrf_token', CSRF_TOKEN);

                    const response = await fetch('api.php', {
                        method: 'POST',
                        body: formData
                    });

                    const result = await response.json();

                    if (result.success) {
                        showToast(t('toast.backup_restored'), 'success');
                        closeModal();
                        loadContent();
                    } else {
                        showToast(result.message, 'error');
                    }
                } catch (error) {
                    showToast(t('toast.error_generic', {message: error.message}), 'error');
                }
            }
        );
    }

    function deleteBackup(filename) {
        showModal(t('modal.delete_backup'),
            t('modal.delete_backup_confirm'),
            async () => {
                try {
                    const formData = new FormData();
                    formData.append('action', 'delete-backup');
                    formData.append('backup', filename);
                    formData.append('csrf_token', CSRF_TOKEN);

                    const response = await fetch('api.php', {
                        method: 'POST',
                        body: formData
                    });

                    const result = await response.json();

                    if (result.success) {
                        showToast(t('toast.backup_deleted'), 'success');
                        closeModal();
                        loadBackups();
                    } else {
                        showToast(result.message, 'error');
                    }
                } catch (error) {
                    showToast(t('toast.error_generic', {message: error.message}), 'error');
                }
            }
        );
    }

    // Modal
    function closeAllComboboxes() {
        document.querySelectorAll('.nb-combobox__list:not([hidden])').forEach(function(list) {
            list.hidden = true;
            var root = list.closest('.nb-combobox');
            if (root) {
                var input = root.querySelector('input[role="combobox"]');
                if (input) input.setAttribute('aria-expanded', 'false');
            }
        });
    }

    function showModal(title, text, onConfirm, options) {
        options = options || {};
        closeAllComboboxes();
        var modalEl = document.querySelector('#modalOverlay .modal');
        if (modalEl) {
            modalEl.className = 'modal' + (options.modalClass ? ' ' + options.modalClass : '');
        }
        document.getElementById('modalTitle').textContent = title;
        var modalText = document.getElementById('modalText');
        if (options.html) {
            modalText.innerHTML = text;
        } else {
            modalText.textContent = text;
        }
        document.getElementById('modalOverlay').style.display = 'flex';
        document.getElementById('modalOverlay').setAttribute('aria-hidden', 'false');
        var confirmBtn = document.getElementById('modalConfirm');
        confirmBtn.onclick = onConfirm || closeModal;
        if (options.confirmText) confirmBtn.textContent = options.confirmText;
        if (options.confirmClass) confirmBtn.className = options.confirmClass;
        if (options.hideConfirm) confirmBtn.style.display = 'none';
        // Optional third choice between Cancel and Confirm
        var altBtn = document.getElementById('modalAlt');
        if (altBtn && options.altText) {
            altBtn.textContent = options.altText;
            altBtn.onclick = options.onAlt || closeModal;
            altBtn.style.display = '';
        }
        setTimeout(() => {
            var focusTarget = options.focusSelector ? document.querySelector(options.focusSelector) : confirmBtn;
            (focusTarget || confirmBtn).focus();
        }, 0);
    }

    function closeModal() {
        const overlay = document.getElementById('modalOverlay');
        overlay.style.display = 'none';
        overlay.setAttribute('aria-hidden', 'true');
        const modalEl = overlay.querySelector('.modal');
        if (modalEl) modalEl.className = 'modal';
        // Reset confirm button to default state
        const btn = document.getElementById('modalConfirm');
        btn.textContent = t('btn.confirm');
        btn.className = 'btn btn-danger';
        btn.disabled = false;
        btn.style.display = '';
        const alt = document.getElementById('modalAlt');
        if (alt) { alt.style.display = 'none'; alt.onclick = null; }
    }

    // Before leaving an editor with unsaved changes (e.g. switching to another language version):
    // save and continue, continue without saving, or cancel. Without changes it continues at once.
    function continueWithUnsaved(hasChanges, save, proceed) {
        if (!hasChanges()) return proceed();
        showModal(t('editor.view_unsaved_title'), t('editor.switch_unsaved_text'), async function() {
            closeModal();
            if (await save()) proceed();
        }, {
            confirmText: t('editor.switch_save_and_continue'),
            confirmClass: 'btn btn-primary',
            altText: t('editor.switch_discard'),
            onAlt() { closeModal(); proceed(); }
        });
    }

    // A missing language version: with AI text generation set up, ask whether to translate it right away
    function chooseVersionCreation(langLabel, proceed) {
        if (!dashboardAiTextUsable) return proceed(false);
        showModal(t('editor.create_version_title', { lang: langLabel }), t('editor.create_version_text'), function() { closeModal(); proceed(true); }, {
            confirmText: t('editor.create_version_ai'),
            confirmClass: 'btn btn-primary',
            altText: t('editor.create_version_copy'),
            onAlt() { closeModal(); proceed(false); }
        });
    }

    // "View" opens the saved page in a new tab. With unsaved changes it first offers to save,
    // so nothing typed in the editor is lost and the tab shows what the editor shows.
    function viewWithUnsavedCheck(event, link, hasChanges, save) {
        if (!hasChanges()) return;
        event.preventDefault();
        const url = link.href;
        const openTab = () => { const tab = window.open('about:blank', '_blank'); if (tab) tab.opener = null; return tab; };
        showModal(t('editor.view_unsaved_title'), t('editor.view_unsaved_text'), async function() {
            // Open the tab inside the click, otherwise pop-up blockers stop it after the save
            const tab = openTab();
            closeModal();
            if (await save()) {
                // Saving can change a post's slug/date and therefore its public URL.
                const savedUrl = link.href || url;
                if (tab) tab.location.href = savedUrl; else window.open(savedUrl, '_blank', 'noopener');
            } else if (tab) {
                tab.close();
            }
        }, {
            confirmText: t('editor.view_save_and_view'),
            confirmClass: 'btn btn-primary',
            altText: t('editor.view_saved_version'),
            onAlt() { closeModal(); window.open(url, '_blank', 'noopener'); }
        });
    }

    // Resolve only the visible editor. Hidden buffers must not leave a stale topbar link.
    function dashboardViewContext() {
        const visible = id => isDashboardElementVisible(document.getElementById(id));
        if (visible('editorContainer') && currentPage && currentContent) {
            const globalElement = /^(?:[a-z]{2}_)?(?:header|footer|sidebar)$/.test(currentPage);
            return { label: currentContent.contentType === 'event' ? 'nav.view_event' : 'nav.view_page', link: globalElement ? null : document.getElementById('editorViewBtn'), dirty: () => isDirty, save: saveContent };
        }
        if (visible('newsEditorContainer')) {
            return { label: 'nav.view_post', link: editingPostId ? document.getElementById('newsViewBtn') : null, dirty: newsHasUnsavedChanges, save: savePost };
        }
        if (visible('eventsEditorView') && currentEventIndex !== null) {
            return { label: 'nav.view_event', link: eventsData?.events[currentEventIndex]?.id ? document.getElementById('eventViewBtn') : null, dirty: eventHasUnsavedChanges, save: saveCurrentEvent };
        }
        return null;
    }

    function syncDashboardViewLink() {
        const link = document.getElementById('topbarContentView');
        if (!link) return;
        const context = dashboardViewContext();
        link.hidden = !context?.link;
        const websiteLink = document.getElementById('topbarWebsiteView');
        if (websiteLink) websiteLink.hidden = !!context?.link;
        if (context?.link) {
            link.href = context.link.href;
            link.querySelector('span').textContent = t(context.label);
        } else {
            link.removeAttribute('href');
        }
    }

    // Visibility changes cover list/editor switches and routing; href changes cover saves.
    // Observe only these state attributes, not the editor's large content subtree.
    const dashboardViewObserver = new MutationObserver(syncDashboardViewLink);
    ['contentTab', 'newsTab', 'eventsTab', 'editorContainer', 'newsEditorContainer', 'eventsEditorView',
        'editorViewBtn', 'newsViewBtn', 'eventViewBtn'].forEach(id => {
        const node = document.getElementById(id);
        if (node) dashboardViewObserver.observe(node, {attributes: true, attributeFilter: ['style', 'hidden', 'href']});
    });
    queueMicrotask(syncDashboardViewLink);
    document.getElementById('topbarContentView')?.addEventListener('click', event => {
        const context = dashboardViewContext();
        if (!context?.link) { event.preventDefault(); return; }
        // Refresh synchronously too, including a save which just changed the destination.
        event.currentTarget.href = context.link.href;
        viewWithUnsavedCheck(event, context.link, context.dirty, context.save);
    });

    let dashboardConfirmedLeave = false;
    document.getElementById('topbarWebsiteView')?.addEventListener('click', event => {
        const context = dashboardViewContext();
        if (!context?.dirty()) return;
        if (event.ctrlKey || event.metaKey || event.shiftKey) {
            viewWithUnsavedCheck(event, event.currentTarget, context.dirty, context.save);
            return;
        }
        event.preventDefault();
        const url = event.currentTarget.href;
        showModal(t('editor.view_unsaved_title'), t('editor.leave_for_website'), () => {
            closeModal();
            dashboardConfirmedLeave = true;
            window.location.assign(url);
        }, {confirmText: t('editor.leave_without_saving'), confirmClass: 'btn btn-primary'});
    });
    // Middle-click opens a new tab too; it must show the same unsaved-change choice.
    document.addEventListener('auxclick', event => {
        if (event.button !== 1) return;
        const link = event.target.closest('#topbarContentView, #topbarWebsiteView, #editorViewBtn, #newsViewBtn, #eventViewBtn');
        const context = link && dashboardViewContext();
        if (context) viewWithUnsavedCheck(event, link.id === 'topbarContentView' ? context.link : link, context.dirty, context.save);
    });
    window.addEventListener('beforeunload', event => {
        if (!dashboardConfirmedLeave && dashboardViewContext()?.dirty()) {
            event.preventDefault();
            event.returnValue = '';
        }
    });

    // Format date without seconds
    function formatDateShort(dateStr) {
        const d = new Date(dateStr);
        return nbFormatDate(d, 'datetime');
    }

    // Toast
    function showToast(message, type = 'success') {
        const existing = document.querySelector('.toast');
        if (existing) existing.remove();

        const toast = document.createElement('div');
        toast.className = `toast ${type}`;
        toast.setAttribute('role', type === 'error' ? 'alert' : 'status');
        toast.setAttribute('aria-live', type === 'error' ? 'assertive' : 'polite');
        toast.setAttribute('aria-atomic', 'true');
        toast.textContent = message;
        if (type === 'success') toast.insertAdjacentHTML('afterbegin', icon('check', 18, '2.5'));
        document.body.appendChild(toast);

        const duration = type === 'error' ? 6000 : 4000;
        setTimeout(() => {
            toast.classList.add('toast-fade-out');
            toast.addEventListener('animationend', () => toast.remove());
        }, duration);
    }

    // HTML escape
    function escapeHtml(str) {
        if (!str) return '';
        const div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    }

    // Init
    document.getElementById('langSelect').addEventListener('change', function() {
        onTopbarLanguageChanged();
        const m = document.getElementById('langSelectMobile');
        if (m) m.value = this.value;
    });
    const langMobile = document.getElementById('langSelectMobile');
    if (langMobile) {
        langMobile.addEventListener('change', function() {
            document.getElementById('langSelect').value = this.value;
            onTopbarLanguageChanged();
        });
    }
    const pageMobile = document.getElementById('pageSelectMobile');
    if (pageMobile) {
        pageMobile.addEventListener('change', function() {
            document.getElementById('pageSelect').value = this.value;
        });
    }
    document.getElementById('pageSelect').addEventListener('change', function() {
        if (pageMobile) pageMobile.value = this.value;
    });

    const DASHBOARD_PATH = window.location.pathname.replace(/\/dashboard\.php$/, '/dashboard');
