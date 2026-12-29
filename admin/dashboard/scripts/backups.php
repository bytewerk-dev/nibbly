<?php if (!defined('NIBBLY_DASHBOARD')) { http_response_code(404); exit; } ?>
    // ============================================================
    // SITE BACKUP
    // ============================================================

    function restoreUploadHelp() {
        return t('backup.restore_upload_help', { list: t('settings.backup_list_title') });
    }

    async function readRestoreResponse(response, uploaded) {
        if (uploaded && response.status === 413) throw new Error(restoreUploadHelp());
        try {
            return await response.json();
        } catch {
            throw new Error(t('backup.restore_response_error', { status: response.status }));
        }
    }

    function showRestoreResult(message, result) {
        var warnings = result.warnings || [];
        var archiveNotes = result.archiveNotes || [];
        if (!warnings.length && !archiveNotes.length) {
            showToast(message, 'success');
            setTimeout(function() { location.reload(); }, 2000);
            return;
        }

        showModal(message, '', function() {
            closeModal();
            location.reload();
        }, { modalClass: 'modal-restore-result', confirmText: t('btn.close'), confirmClass: 'btn btn-primary' });
        var body = document.getElementById('modalText');
        function appendList(notes) {
            var list = document.createElement('ul');
            notes.forEach(function(note) {
                var item = document.createElement('li');
                item.textContent = note;
                list.appendChild(item);
            });
            body.appendChild(list);
        }
        if (warnings.length) appendList(warnings);
        if (archiveNotes.length) {
            var heading = document.createElement('h4');
            heading.textContent = t('backup.archive_notes');
            body.appendChild(heading);
            appendList(archiveNotes);
        }
    }

    function backupLabel(entry) {
        return entry.profile === 'editorial'
            ? t('backup.editorial') + ' · ' + t(entry.include_media ? 'backup.media' : 'backup.text')
            : t('backup.full');
    }

    async function backupRequest(form, action) {
        form.set('action', action);
        form.set('csrf_token', CSRF_TOKEN);
        const response = await fetch('api.php', {method:'POST', body:form});
        const result = await readRestoreResponse(response, form.has('backup_zip'));
        if (!result.success) throw new Error(result.message);
        return result.data;
    }

    function backupReview(title, data, confirm, label, exactPreview) {
        showModal(title, '', confirm || closeModal, {
            modalClass:'modal-backup-review', confirmText:confirm ? label : t('btn.close'),
            confirmClass:data.exact ? 'btn btn-danger' : 'btn btn-primary',
            altText:exactPreview ? t('backup.exact_preview') : '',
            onAlt:exactPreview
        });
        const body = document.getElementById('modalText');
        function line(text, parent = body) {
            const p = document.createElement('p');
            p.textContent = text;
            parent.appendChild(p);
        }
        for (const [key, group] of Object.entries(data.groups || {})) {
            line(t('backup.' + key) + ' · ' + t('backup.files', {count:group.count}) + ' · ' + group.bytes.toLocaleString() + ' B');
        }
        for (const note of data.warnings || []) line(note);
        if (data.profile === 'editorial') line(t(data.exact ? 'backup.exact_warning' : 'backup.replace'));
        for (const key of ['conflicts','missing','remove','replace_shared','new','changed','same_files','only']) {
            const files = data[key === 'same_files' ? 'same' : key] || [];
            if (!files.length) continue;
            const section = document.createElement('details');
            section.open = ['conflicts','missing','remove','replace_shared'].includes(key);
            const heading = document.createElement('summary');
            heading.textContent = t('backup.' + key) + ' (' + files.length + ')';
            section.appendChild(heading);
            line(files.join('\n'), section);
            body.appendChild(section);
        }
        if (data.profile && !confirm && !data.conflicts.length) line(t('backup.same'));
        if (data.exact && data.confirmation) {
            const consent = document.createElement('label');
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.id = 'confirmExact';
            const button = document.getElementById('modalConfirm');
            button.disabled = true;
            checkbox.onchange = () => { button.disabled = !checkbox.checked; };
            consent.append(checkbox, ' ' + t('backup.exact_confirm'));
            body.appendChild(consent);
        }
        if (data.confirmation) {
            // Invalidate the server review on Cancel, Escape or an overlay click.
            const overlay = document.getElementById('modalOverlay');
            const observer = new MutationObserver(() => {
                if (overlay.getAttribute('aria-hidden') !== 'true') return;
                observer.disconnect();
                if (data.confirmation) backupRequest(new FormData(), 'backup-restore-cancel').catch(() => {});
            });
            observer.observe(overlay, {attributes:true, attributeFilter:['aria-hidden']});
        }
    }

    async function reviewRestore(source, exact = false) {
        const form = new FormData();
        form.set(typeof source === 'string' ? 'pool_file' : 'backup_zip', source);
        if (exact) form.set('restore_strategy','exact');
        const data = await backupRequest(form, 'backup-restore-preview');
        if (data.profile === 'full') return false;
        backupReview(backupLabel(data), data, data.confirmation ? async () => {
            if (data.exact) {
                if (!document.getElementById('confirmExact')?.checked) return;
                form.set('confirm_exact','1');
            }
            form.set('restore_mode', 'editorial');
            form.set('confirmation', data.confirmation);
            data.confirmation = null;
            closeModal();
            showToast(t('settings.restore_title'));
            try {
                const restored = await backupRequest(form, 'restore-site-backup');
                restored.warnings.push(...restored.missing);
                restored.warnings.unshift(t('backup.copy') + ' · ' + restored.safety);
                showRestoreResult(t('backup.files', {count:restored.extracted}), restored);
            } catch (error) {
                showToast(error.message, 'error');
            }
        } : null, t('backups.restore'), exact ? null : async () => {
            data.confirmation = null;
            closeModal();
            try { await reviewRestore(source, true); }
            catch (error) { showToast(error.message, 'error'); }
        });
        return true;
    }


    (function() {
        var btn = document.getElementById('createSiteBackupBtn');
        var progress = document.getElementById('backupProgress');
        var progressText = document.getElementById('backupProgressText');

        const profile = document.getElementById('backupProfile');
        const media = document.getElementById('backupMedia');
        function updateScope() {
            const full = profile.value === 'full';
            document.getElementById('backupMediaOption').hidden = full;
            document.getElementById('backupScope').textContent = full ? t('settings.backup_site_desc')
                : t('backup.scope') + (media.checked ? '' : ' ' + t('backup.need_media'));
        }
        profile.onchange = media.onchange = updateScope;
        updateScope();
        btn.addEventListener('click', async function() {
            btn.disabled = true;
            const form = new FormData();
            form.set('profile', profile.value);
            if (profile.value === 'editorial') form.set('include_media', media.checked);
            const title = backupLabel({profile:profile.value, include_media:media.checked});
            try {
                const preview = await backupRequest(form, 'backup-preview');
                form.set('preview_revision', preview.revision);
                backupReview(title, preview, () => create(form), t('settings.backup_create'));
            } catch (err) {
                showToast(err.message, 'error');
            } finally { btn.disabled = false; }
        });

        async function create(formData) {
            closeModal();
            btn.disabled = true;
            btn.style.display = 'none';
            progress.style.display = 'flex';

            try {
                formData.set('action', 'create-site-backup');

                var response = await fetch('api.php', { method: 'POST', body: formData });
                var result = await response.json();

                if (result.success) {
                    progressText.textContent = t('settings.backup_downloading');

                    var downloadUrl = 'api.php?action=download-site-backup'
                        + '&token=' + encodeURIComponent(result.data.token)
                        + '&csrf_token=' + encodeURIComponent(CSRF_TOKEN)
                        + '&filename=' + encodeURIComponent(result.data.filename);

                    var a = document.createElement('a');
                    a.href = downloadUrl;
                    a.download = result.data.filename;
                    document.body.appendChild(a);
                    a.click();
                    document.body.removeChild(a);

                    showToast(t('toast.backup_site_created') + ' · ' + result.data.size.toLocaleString() + ' B', 'success');
                    btn.dispatchEvent(new Event('created'));
                } else {
                    showToast(t('toast.backup_site_failed', {message: result.message}), 'error');
                }
            } catch (error) {
                showToast(t('toast.backup_site_failed', {message: error.message}), 'error');
            }

            setTimeout(function() {
                btn.disabled = false;
                btn.style.display = '';
                progress.style.display = 'none';
                progressText.textContent = t('settings.backup_creating');
            }, 2000);
        }
    })();

    // ============================================================
    // RESTORE FROM BACKUP
    // ============================================================

    (function() {
        var fileInput = document.getElementById('restoreFileInput');
        var selectBtn = document.getElementById('restoreSelectBtn');
        var limitHint = document.getElementById('restoreLimitHint');
        var filenameEl = document.getElementById('restoreFilename');
        var modeSelector = document.getElementById('restoreModeSelector');
        var actionsEl = document.getElementById('restoreActions');
        var restoreBtn = document.getElementById('restoreBtn');
        var progress = document.getElementById('restoreProgress');
        var progressText = document.getElementById('restoreProgressText');

        selectBtn.addEventListener('click', function() {
            fileInput.click();
        });

        fileInput.addEventListener('change', async function() {
            var file = fileInput.files[0];
            var limit = Number(fileInput.dataset.uploadLimit);
            var tooLarge = file && file.size > limit;
            limitHint.hidden = !tooLarge;
            limitHint.textContent = tooLarge
                ? t('media.server_limit', { max: limit / 1048576 }) + '. ' + restoreUploadHelp()
                : '';
            if (file) {
                filenameEl.textContent = file.name + ' (' + (file.size / 1024 / 1024).toFixed(1) + ' MB)';
                filenameEl.style.display = '';
                selectBtn.querySelector('span').textContent = t('settings.restore_change_file');
                modeSelector.style.display = actionsEl.style.display = 'none';
                if (tooLarge) return;
                selectBtn.disabled = true;
                actionsEl.style.display = '';
                restoreBtn.style.display = 'none';
                progress.style.display = 'flex';
                try {
                    if (await reviewRestore(file)) fileInput.value = '';
                    else modeSelector.style.display = actionsEl.style.display = '';
                } catch (error) {
                    fileInput.value = '';
                    limitHint.hidden = false;
                    limitHint.textContent = error.message;
                } finally {
                    progress.style.display = 'none';
                    restoreBtn.style.display = '';
                    if (!fileInput.value) actionsEl.style.display = 'none';
                    selectBtn.disabled = false;
                }
            } else {
                filenameEl.style.display = 'none';
                selectBtn.querySelector('span').textContent = t('settings.restore_select_file');
                modeSelector.style.display = 'none';
                actionsEl.style.display = 'none';
            }
        });

        restoreBtn.addEventListener('click', function() {
            var file = fileInput.files[0];
            if (!file) return;

            var mode = document.querySelector('input[name="restore_mode"]:checked').value;
            var warningKey = mode === 'full' ? 'settings.restore_warning_full' : 'settings.restore_warning_content';

            showModal(t('settings.restore_title'), t(warningKey), async function() {
                closeModal();
                restoreBtn.disabled = true;
                restoreBtn.style.display = 'none';
                progress.style.display = 'flex';

                try {
                    var formData = new FormData();
                    formData.append('action', 'restore-site-backup');
                    formData.append('csrf_token', CSRF_TOKEN);
                    formData.append('restore_mode', mode);
                    formData.append('backup_zip', file);

                    var response = await fetch('api.php', { method: 'POST', body: formData });
                    var result = await readRestoreResponse(response, true);

                    if (result.success) {
                        var toastKey = mode === 'full' ? 'toast.restore_success_full' : 'toast.restore_success_content';
                        showRestoreResult(t(toastKey, {extracted: result.data.extracted}), result.data);
                    } else {
                        showToast(t('toast.restore_failed', {message: result.message}), 'error');
                        restoreBtn.disabled = false;
                        restoreBtn.style.display = '';
                        progress.style.display = 'none';
                    }
                } catch (error) {
                    showToast(t('toast.restore_failed', {message: error.message}), 'error');
                    restoreBtn.disabled = false;
                    restoreBtn.style.display = '';
                    progress.style.display = 'none';
                }
            });
        });
    })();

    (function () {
        const panel = document.getElementById('pageHistoryPolicy');
        if (!panel) return;
        const form = document.getElementById('pageHistoryForm');
        const mode = document.getElementById('historyMode');
        const ruleHint = document.getElementById('historyRuleHint');
        const page = document.getElementById('historyPage');
        const status = document.getElementById('historyStatus');
        const list = document.getElementById('historyPreview');
        const save = form.querySelector('button[type="submit"]');
        let savedMode = '';
        let countHint = '';
        let request = 0;

        async function api(url, options) {
            const result = await (await fetch(url, options)).json();
            if (!result.success) throw new Error(result.message);
            return result.data;
        }

        function summary(items) {
            if (!items.length) return t('history.no_versions');
            const keep = items.filter(item => item.keep).length;
            const remove = items.length - keep;
            if (remove) return t('history.summary', {keep, remove});
            return keep === 1 ? t('history.keep_one') : t('history.keep_all', {keep});
        }

        function versionRow(item) {
            const row = document.createElement('li');
            const time = document.createElement('time');
            const date = new Date(item.timestamp * 1000);
            time.dateTime = date.toISOString();
            time.textContent = nbFormatDate(date, 'datetime');
            const decision = item.pinned ? 'protected' : item.keep ? 'keep' : 'remove';
            const badge = document.createElement('span');
            badge.className = 'history-decision history-decision--' + decision;
            badge.textContent = t('history.' + decision);
            row.append(time, badge);
            if (item.label) {
                const label = document.createElement('span');
                label.className = 'backup-pin-label';
                label.textContent = item.label;
                row.appendChild(label);
            }
            return row;
        }

        async function preview() {
            const id = ++request;
            ruleHint.textContent = mode.value === 'tiered' ? t('history.rules') : countHint;
            list.replaceChildren();
            save.disabled = true;
            status.textContent = t('menus.loading');
            try {
                const query = new URLSearchParams({action: 'get-page-history-preview', page: page.value, mode: mode.value});
                const items = page.value ? await api('api.php?' + query) : [];
                if (id !== request) return;
                status.textContent = summary(items);
                list.replaceChildren(...items.map(versionRow));
                list.scrollTop = 0;
                save.disabled = mode.value === savedMode;
            } catch (error) {
                if (id === request) status.textContent = error.message;
            }
        }

        panel.addEventListener('toggle', async () => {
            const id = ++request;
            if (!panel.open) return;
            mode.disabled = page.disabled = save.disabled = true;
            status.textContent = t('menus.loading');
            list.replaceChildren();
            try {
                const data = await api('api.php?action=get-page-history-policy');
                if (id !== request) return;
                savedMode = data.mode;
                countHint = t('history.count_hint', {count: data.limit});
                mode.options[0].textContent = t('history.count', {count: data.limit});
                mode.value = savedMode;
                page.replaceChildren(...data.pages.map(key => new Option(key.replace(/^([a-z]{2})_/, '$1 / ').replaceAll('__', '/'), key)));
                mode.disabled = false;
                page.disabled = !data.pages.length;
                await preview();
            } catch (error) {
                if (id === request) status.textContent = error.message;
            }
        });
        mode.addEventListener('change', preview);
        page.addEventListener('change', preview);
        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (save.disabled) return;
            save.disabled = page.disabled = mode.disabled = true;
            const selected = mode.value;
            try {
                await api('api.php', {method: 'POST', body: new URLSearchParams({
                    action: 'set-page-history-policy', csrf_token: CSRF_TOKEN, mode: selected
                })});
                savedMode = selected;
                showToast(t('toast.saved'), 'success');
            } catch (error) {
                showToast(error.message, 'error');
            } finally {
                mode.disabled = false;
                page.disabled = !page.options.length;
                save.disabled = mode.value === savedMode;
            }
        });
    })();

    // ============================================================
    // SCHEDULED / AUTOMATED BACKUPS
    // ============================================================

    (function() {
        var statusEl       = document.getElementById('scheduledStatus');
        const editorialStatusEl = document.getElementById('editorialRunStatus');
        var storageCountEl = document.getElementById('scheduledStorageCount');
        var storageDatesEl = document.getElementById('scheduledStorageDates');
        var form           = document.getElementById('scheduledBackupForm');
        var enabledEl      = document.getElementById('scheduledEnabled');
        var cronModeEls    = Array.from(document.querySelectorAll('input[name="scheduledCronMode"]'));
        var webCronUrlEl   = document.getElementById('webCronUrl');
        var dailyEl        = document.getElementById('retentionDaily');
        var weeklyEl       = document.getElementById('retentionWeekly');
        var monthlyEl      = document.getElementById('retentionMonthly');
        var yearlyEl       = document.getElementById('retentionYearly');
        var limitEl        = document.getElementById('storageLimitMb');
        var saveBtn        = document.getElementById('scheduledSaveBtn');
        var listBody       = document.getElementById('scheduledListBody');
        var cronCopyBtns   = Array.from(document.querySelectorAll('[data-copy-code]'));
        var remoteListEl   = document.getElementById('remoteTargetList');
        var remoteAddBtn   = document.getElementById('remoteAddBtn');
        var remoteSelectEl = document.getElementById('remoteProviderSelect');
        var remoteTargets  = [];
        var connectedTargetIds = new Set();
        var remoteProviders = {};
        const inventories = new Map();
        const openTargets = new Set();
        const scanButton = document.getElementById('backupLocationRefresh');
        const scanStatus = document.getElementById('backupLocationStatus');
        let localBackups = [], savedTargets = [], editorialIds = new Set(), busy = false;

        if (!statusEl) return; // Tab not on this dashboard

        var remoteFieldLabels = {
            app_key: t('settings.remote_field_app_key'),
            access_token: t('settings.remote_field_access_token'),
            refresh_token: t('settings.remote_field_refresh_token'),
            client_id: t('settings.remote_field_client_id'),
            client_secret: t('settings.remote_field_client_secret'),
            path: t('settings.remote_field_path'),
            folder_id: t('settings.remote_field_folder_id'),
            folder_path: t('settings.remote_field_folder_path'),
            host: t('settings.remote_field_host'),
            port: t('settings.remote_field_port'),
            username: t('settings.remote_field_username'),
            password: t('settings.remote_field_password'),
            remote_path: t('settings.remote_field_remote_path'),
            ssl: t('settings.remote_field_ssl'),
            passive: t('settings.remote_field_passive'),
            endpoint: t('settings.remote_field_endpoint'),
            region: t('settings.remote_field_region'),
            bucket: t('settings.remote_field_bucket'),
            prefix: t('settings.remote_field_prefix'),
            access_key: t('settings.remote_field_access_key'),
            secret_key: t('settings.remote_field_secret_key'),
            path_style: t('settings.remote_field_path_style'),
            url: t('settings.remote_field_url'),
            bearer_token: t('settings.remote_field_bearer_token')
        };

        var remotePlaceholders = {
            dropbox: { app_key: 'Dropbox app key', path: '/nibbly Backups' },
            google_drive: { client_id: 'Google OAuth client ID', client_secret: t('settings.remote_placeholder_optional'), folder_id: t('settings.remote_placeholder_optional') },
            onedrive: { client_id: 'Microsoft app client ID', client_secret: t('settings.remote_placeholder_optional'), folder_path: '/nibbly Backups' },
            sftp: { port: '22', remote_path: '/home/user/backups' },
            ftp: { port: '21', remote_path: 'backups', ssl: '0', passive: '1' },
            s3: { endpoint: 'https://s3.example.com', region: 'us-east-1', prefix: 'nibbly', path_style: '0' },
            webdav: { url: 'https://cloud.example.com/remote.php/dav/files/user/backups' }
        };

        var remoteProviderHints = {
            sftp: t('settings.remote_hint_sftp'),
            ftp: t('settings.remote_hint_ftp')
        };

        var remoteDefaultSettings = {
            sftp: { port: '22' },
            ftp: { port: '21', passive: true }
        };

        function tierLabel(tier) {
            return ['daily', 'weekly', 'monthly', 'yearly', 'manual'].includes(tier)
                ? t('settings.backup_tier_' + tier) : tier;
        }
        function fmtSize(bytes) {
            if (!bytes) return '0 B';
            if (bytes >= 1073741824) return (bytes / 1073741824).toFixed(2) + ' GB';
            if (bytes >= 1048576)    return (bytes / 1048576).toFixed(1) + ' MB';
            if (bytes >= 1024)       return (bytes / 1024).toFixed(1) + ' KB';
            return bytes + ' B';
        }
        function fmtDate(unixOrIso) {
            if (!unixOrIso) return '—';
            var d = (typeof unixOrIso === 'number') ? new Date(unixOrIso * 1000) : new Date(unixOrIso);
            if (isNaN(d.getTime())) return '—';
            return nbFormatDate(d, 'datetime');
        }
        function selectedCronMode() {
            var checked = cronModeEls.find(function(input) { return input.checked; });
            return checked ? checked.value : 'server';
        }
        function updateCronSetup() {
            const web = selectedCronMode() === 'web';
            document.getElementById('serverCronSetup').hidden = web;
            document.getElementById('webCronSetup').hidden = !web;
        }
        cronModeEls.forEach(input => input.addEventListener('change', updateCronSetup));
        function setCronMode(mode) {
            cronModeEls.forEach(function(input) {
                input.checked = input.value === (mode === 'web' ? 'web' : 'server');
            });
            updateCronSetup();
        }
        function webCronUrl(token) {
            if (!token) return '—';
            var url = new URL('../api/backup-cron.php', window.location.href);
            url.searchParams.set('token', token);
            return url.toString();
        }

        function renderRunStatus(container, schedule) {
            const value = container.querySelector('.scheduled-status__value');
            const message = container.querySelector('.scheduled-status__message');
            const last = schedule.last_run;
            const days = last ? Math.floor((Date.now() - Date.parse(last)) / 86400000) : 0;
            const formatted = last ? fmtDate(last) : t('settings.last_run_never');
            let state = last ? 'ok' : 'idle';
            let detail = '';
            value.textContent = formatted;
            value.removeAttribute('title');
            if (schedule.last_status === 'error') {
                state = 'error';
                value.textContent = t('settings.run_failed');
                detail = [last && formatted, schedule.last_message].filter(Boolean).join(' · ');
            } else if (schedule.last_status === 'warning') {
                state = 'warning';
                detail = schedule.last_message || t('notifications.warning');
            } else if (schedule.enabled && days > (schedule.interval_days || 1)) {
                state = 'warning';
                value.textContent = new Intl.RelativeTimeFormat(document.documentElement.lang).format(-days, 'day');
                value.title = formatted;
                detail = t('settings.run_overdue');
            }
            container.dataset.state = state;
            const glyph = state === 'idle' ? 'clock' : state === 'ok' ? 'check' : 'alert';
            container.querySelector('.scheduled-status__icon').innerHTML = icon(glyph, 16, '2');
            message.textContent = detail;
        }

        const editorialForm = document.getElementById('editorialScheduleForm');
        const editorialSave = editorialForm.querySelector('button[type=submit]');
        function ready(target) {
            return !['dropbox','google_drive','onedrive'].includes(target.type)
                || !!(target.settings?.access_token || target.settings?.refresh_token);
        }

        function updateDelivery(owner, saved) {
            const field = key => owner.querySelector('[data-delivery="' + key + '"]');
            if (saved) field('mode').value = saved.mode;
            const fallback = field('mode').value === 'fallback';
            const options = owner === form
                ? collectRemoteTargets().filter(t => t.enabled && (ready(t) || connectedTargetIds.has(t.id))).map(t => [t.id,t.name])
                : Array.from(owner.querySelectorAll('#editorialTargets input:checked'), el => [el.value,el.parentElement.textContent.trim()]);
            for (const key of ['primary','reserve']) {
                const select = field(key);
                const value = saved?.[key] ?? select.value;
                select.parentElement.hidden = !fallback;
                select.disabled = !fallback;
                select.replaceChildren(new Option('—',''), ...options.map(([id,name]) => new Option(name,id)));
                select.value = value;
            }
            owner.querySelector('.backup-delivery p').hidden = !fallback;
        }

        function deliveryValue(owner) {
            const value = key => owner.querySelector('[data-delivery="' + key + '"]').value;
            const mode = value('mode'), primary = value('primary'), reserve = value('reserve');
            if (mode === 'fallback' && (!primary || !reserve || primary === reserve)) {
                throw new Error(t('backup.delivery_invalid'));
            }
            return JSON.stringify({mode, primary, reserve});
        }

        for (const owner of [form, editorialForm]) {
            owner.querySelector('[data-delivery="mode"]').onchange = () => updateDelivery(owner);
        }
        remoteListEl.addEventListener('change', () => updateDelivery(form));
        editorialForm.querySelector('#editorialTargets').addEventListener('change', () => updateDelivery(editorialForm));

        function renderEditorial(s) {
            const fields = editorialForm.elements;
            fields.enabled.checked = s.enabled;
            fields.include_media.checked = s.include_media;
            fields.interval_days.value = s.interval_days;
            fields.storage_limit_mb.value = s.storage_limit_mb;
            for (const [tier, value] of Object.entries(s.retention)) fields[tier].value = value;
            fields.project_id.value = s.project_id;
            const targets = document.getElementById('editorialTargets');
            targets.replaceChildren();
            const folder = document.getElementById('editorialRemoteFolder');
            function updateWebDavFolder() {
                folder.replaceChildren();
                if (!targets.querySelector('input[data-type="webdav"]:checked')) return;
                const path = document.createElement('code');
                path.textContent = s.folder;
                folder.append(t('backup.webdav_folder'), ' ', path);
            }
            editorialIds = new Set(s.destinations.map(key => s.target_ids?.[key]).filter(Boolean));
            for (const [key, name] of Object.entries(s.targets)) {
                const target = savedTargets.find(item => item.id === s.target_ids?.[key]);
                if (s.target_ids && !target) continue;
                const label = document.createElement('label');
                const input = document.createElement('input');
                input.type = 'checkbox';
                input.value = key;
                if (target?.type === 'webdav') {
                    input.dataset.type = target.type;
                    input.addEventListener('change', updateWebDavFolder);
                }
                input.checked = s.destinations.includes(key);
                label.append(input, ' ' + name);
                targets.appendChild(label);
            }
            function targetHint(key) {
                const hint = document.createElement('p');
                hint.className = 'scheduled-form__hint';
                hint.textContent = t(key);
                targets.appendChild(hint);
            }
            if (!targets.childElementCount) targetHint('toast.remote_no_enabled_targets');
            if (s.destinations.some(key => !Object.hasOwn(s.targets,key))) targetHint('backup.select_again');
            updateWebDavFolder();
            updateDelivery(editorialForm, s.delivery);
            renderRunStatus(editorialStatusEl, s);
            editorialSave.disabled = false;
        }
        editorialForm.addEventListener('submit', async e => {
            e.preventDefault();
            const fd = new FormData(editorialForm);
            fd.set('destinations', JSON.stringify(Array.from(editorialForm.querySelectorAll('#editorialTargets input:checked'), el => el.value)));
            for (const name of ['enabled','include_media']) fd.set(name,editorialForm.elements[name].checked);
            editorialSave.disabled = true;
            try {
                fd.set('delivery', deliveryValue(editorialForm));
                await backupRequest(fd,'backup-editorial-settings');
                await refresh();
                showToast(t('toast.scheduled_backup_settings_saved'),'success');
            } catch (error) {
                showToast(error.message,'error');
            } finally { editorialSave.disabled = false; }
        });


        async function refresh() {
            try {
                var res = await fetch('api.php?action=backup-status');
                var json = await res.json();
                if (!json.success) throw new Error(json.message);
                var s = json.data;

                // Form fields
                enabledEl.checked = !!s.enabled;
                setCronMode(s.cron_mode || 'server');
                webCronUrlEl.textContent = webCronUrl(s.web_cron_token);
                document.querySelector('[data-copy-code="webCronUrl"]').disabled = !s.web_cron_token;
                dailyEl.value     = s.retention.daily;
                weeklyEl.value    = s.retention.weekly;
                monthlyEl.value   = s.retention.monthly;
                yearlyEl.value    = s.retention.yearly;
                limitEl.value     = s.storage_limit_mb;
                remoteProviders   = s.remote_providers || {};
                setRemoteTargets(s.remote_targets || []);
                updateDelivery(form, s.delivery);

                renderRunStatus(statusEl, s);

                renderEditorial(await backupRequest(new FormData(),'backup-editorial-status'));
                await reloadList();
            } catch (err) {
                statusEl.dataset.state = 'error';
                statusEl.querySelector('.scheduled-status__message').textContent = err.message || String(err);
            }
        }

        function trashButton(label, onClick) {
            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'btn btn-sm btn-secondary nb-icon-action nb-icon-action--danger';
            button.title = label;
            button.setAttribute('aria-label', label);
            button.innerHTML = icon('trash', 14);
            button.onclick = onClick;
            return button;
        }

        // Inventories are snapshots of saved targets, never inferred from the last upload.
        function locations(profile) {
            return savedTargets.filter(target => profile === 'full' || editorialIds.has(target.id));
        }

        function drawInventory() {
            const rows = new Map();
            for (const b of localBackups) rows.set(b.file, {profile:'full', ...b, local:true});
            for (const inventory of inventories.values()) {
                for (const b of inventory.files.values()) {
                    const row = rows.get(b.file);
                    if (!row) rows.set(b.file, {...b, local:false});
                    else if (!row.local && row.size && b.size && row.size !== b.size) row.conflict = true;
                }
            }
            document.getElementById('backupLocationBar').hidden = !savedTargets.length;
            scanButton.disabled = busy;
            renderList([...rows.values()].sort((a,b) => b.mtime - a.mtime));
        }

        async function reloadList() {
            const response = await fetch('api.php?action=backup-list', {cache:'no-store'});
            const {success,data,message} = await response.json();
            if (!success) throw new Error(message);
            const full = data.backups || [], editorial = data.editorial || [];
            localBackups = [...full, ...editorial];
            const summary = rows => t('settings.storage_count', {
                count:rows.length, size:fmtSize(rows.reduce((sum,row) => sum + row.size,0))
            });
            storageCountEl.textContent = summary(full);
            storageDatesEl.textContent = full.length ? ' · '
                + t('settings.storage_oldest', {date:fmtDate(full[full.length-1].mtime)}) + ' · '
                + t('settings.storage_newest', {date:fmtDate(full[0].mtime)}) : '';
            document.getElementById('editorialStorage').textContent = t('backup.editorial') + ' · ' + summary(editorial);
            drawInventory();
        }

        async function checkLocation(target, profile) {
            const key = profile + ':' + target.id;
            const files = new Map();
            const inventory = {files, error:true, name:target.name};
            inventories.set(key, inventory);
            try {
                const query = new URLSearchParams({target_id:target.id, profile});
                if (target.revision) query.set('target_revision',target.revision);
                const response = await fetch('api.php?action=backup-remote-list&' + query, {cache:'no-store'});
                const {success,data} = await response.json();
                if (!success || !Array.isArray(data.files)) return false;
                for (const entry of data.files) {
                    const duplicate = files.has(entry.file);
                    files.set(entry.file, {...entry, profile, duplicate});
                }
                inventory.error = false;
                inventory.checked = data.checked_at || Date.now()/1000;
                return true;
            } catch {
                files.clear();
                return false;
            }
        }

        async function runTransfer(task) {
            if (busy) return;
            busy = true;
            scanStatus.textContent = '…';
            drawInventory();
            try {
                await task();
            } catch (error) {
                showToast(error.message, 'error');
            } finally {
                busy = false;
                const checks = [...inventories.values()];
                const good = checks.filter(c => !c.error);
                const labels = [];
                if (good.length) labels.push(t('backup.checked') + ' ' + fmtDate(Math.max(...good.map(c => c.checked))));
                const failures = [...new Set(checks.filter(c => c.error).map(c => c.name))];
                if (failures.length) labels.push(failures.join(', ') + ' · ' + t('backup.scan_failed'));
                scanStatus.textContent = labels.join(' · ');
                drawInventory();
            }
        }

        function scanLocations(id, scope) {
            return runTransfer(async () => {
                await reloadList();
                for (const profile of scope ? [scope] : ['full','editorial']) {
                    for (const target of locations(profile)) {
                        if (id && target.id !== id) continue;
                        scanStatus.textContent = target.name + ' · ' + t('backup.' + profile) + ' …';
                        await checkLocation(target,profile);
                    }
                }
            });
        }
        scanButton.onclick = () => scanLocations();
        async function loadRemoteFiles(id) {
            await scanLocations(id);
            scanButton.scrollIntoView({block:'center'});
            scanButton.focus({preventScroll:true});
        }

        function transferForm(b,target) {
            const fd = new FormData();
            fd.set('file', b.file);
            fd.set('profile', b.profile);
            fd.set('target_id', target.id);
            if (target.revision) fd.set('target_revision',target.revision);
            return fd;
        }

        function uploadMissing(b, targets) {
            const title = targets.length > 1 ? t('backup.fill') : t('settings.remote_upload');
            showModal(title, b.file + ' → ' + targets.map(t => t.name).join(', '), () => {
                closeModal();
                runTransfer(async () => {
                    const failed = [];
                    for (const target of targets) {
                        try {
                            const fd = transferForm(b,target);
                            fd.set('missing_only','1');
                            const response = await backupRequest(fd,'backup-upload-remote');
                            const updated = response.status?.remote_targets.find(item => item.id === target.id);
                            const card = [...remoteListEl.children].find(el => el.dataset.id === target.id);
                            if (updated && card) updateTargetStatus(card,updated,false);
                        } catch { failed.push(target.name); }
                        await checkLocation(target,b.profile);
                    }
                    if (failed.length) throw new Error(t('backup.remote_failed') + ' ' + failed.join(', '));
                    showToast(t('toast.remote_upload_success'),'success');
                });
            }, {confirmText:title,confirmClass:'btn btn-primary',modalClass:'modal-remote-remove'});
        }

        function copyToPool(b,target,next) {
            return runTransfer(async () => {
                await backupRequest(transferForm(b,target),'backup-remote-import');
                await reloadList();
                showToast(t('toast.remote_import_success'),'success');
                if (next) await next();
            });
        }

        function withLocal(b, next) {
            if (b.local) return next();
            const select = document.createElement('select');
            select.setAttribute('data-native-select','');
            select.className = 'modal-input';
            select.setAttribute('aria-label', t('backup.locations'));
            for (const target of b.sources) select.add(new Option(target.name, target.id));

            showModal(t('settings.remote_import'), b.file, () => {
                const target = b.sources.find(t => t.id === select.value);
                closeModal();
                copyToPool(b,target,next);
            }, {confirmText:t('settings.remote_import'),confirmClass:'btn btn-primary',modalClass:'modal-remote-remove'});
            document.getElementById('modalText').appendChild(select);
        }

        // Single-colour marks inherit the dashboard theme. Text equivalents identify each account.
        function locationIcon(type) {
            const marks = {
                dropbox:'M6 2 12 6 6 10 0 6ZM18 2 24 6 18 10 12 6ZM6 10 12 14 6 18 0 14ZM18 10 24 14 18 18 12 14ZM12 15 18 19 12 23 6 19Z',
                google_drive:'M8 3 11.6 9.2 4.5 21 1 15ZM9 2.5H16L23 14.5H16ZM8.8 15.5H23L19.6 21.5H5.3Z',
                onedrive:'M4 10Q7 1 16 6Q18 7 19 9Q16 8 13 10L10 12Q7 10 4 10M0 16Q0 9 7 11L21 19H4Q0 19 0 16M11 12.5L16 10Q22 8 24 14Q24 17 22 18.5Z',
                server:'M2 3H22V11H2ZM5 6V8H8V6ZM2 13H22V21H2ZM5 16V18H8V16Z'
            };
            return marks[type] ? '<svg aria-hidden="true" viewBox="0 0 24 24" fill="currentColor" fill-rule="evenodd"><path d="' + marks[type] + '"/></svg>'
                : ({ftp:'FTP',sftp:'SFTP',webdav:'DAV',s3:'S3'})[type] || '';
        }

        function locationCell(b) {
            const cell = document.createElement('td');
            const group = document.createElement('div');
            group.className = 'backup-locations';
            cell.appendChild(group);
            function chip(target, state, label, action) {
                const el = document.createElement(action ? 'button' : 'span');
                el.className = 'backup-location';
                el.dataset.state = state;
                el.dataset.target = target.id;
                el.title = target.name + ' · ' + label;
                el.setAttribute('aria-label', el.title);
                el.innerHTML = locationIcon(target.type);
                if (locations(b.profile).filter(item => item.type === target.type).length > 1) {
                    const name = document.createElement('span');
                    name.textContent = target.name;
                    el.appendChild(name);
                }
                const glyph = document.createElement('b');
                glyph.textContent = {present:'✓',missing:'↑',copy:'↓',unknown:'?',error:'!',absent:'–',conflict:'!'}[state];
                el.appendChild(glyph);
                if (action) {
                    el.type = 'button';
                    el.disabled = busy;
                    el.onclick = action;
                } else el.setAttribute('role','img');
                group.appendChild(el);
            }
            chip({name:t('backup.location_local'),type:'server',id:'local'},b.local ? 'present' : 'absent', t(b.local ? 'backup.present' : 'backup.absent'));
            b.sources = [];
            const missing = [];
            for (const target of locations(b.profile)) {
                const check = inventories.get(b.profile + ':' + target.id);
                if (!check || check.error) {
                    chip(target,check ? 'error' : 'unknown', t(check ? 'backup.scan_failed' : 'backup.scan'),
                        () => scanLocations(target.id,b.profile));
                    continue;
                }
                const copy = check.files.get(b.file);
                const time = ' · ' + t('backup.checked') + ' ' + fmtDate(check.checked);
                if (!copy) {
                    if (b.local) missing.push(target);
                    chip(target,b.local ? 'missing' : 'absent',t(b.local ? 'settings.remote_upload' : 'backup.absent') + time,
                        b.local ? () => uploadMissing(b,[target]) : null);
                } else if (b.conflict || copy.duplicate || (copy.size && b.size && copy.size !== b.size)) {
                    chip(target,'conflict',t('backup.conflict'),() => scanLocations(target.id,b.profile));
                } else {
                    b.sources.push(target);
                    const canRemove = b.profile === 'full' && ['dropbox','google_drive','onedrive','ftp'].includes(target.type);
                    chip(target,b.local ? 'present' : 'copy',t(b.local ? 'backup.present' : 'settings.remote_import') + time, () => {
                        showModal(target.name, b.file + ' · ' + fmtSize(copy.size) + time, b.local ? closeModal : () => {
                            closeModal();
                            copyToPool(b,target);
                        }, {
                            confirmText:t(b.local ? 'btn.close' : 'settings.remote_import'),
                            modalClass:'modal-remote-remove',confirmClass:'btn btn-primary',
                            altText:canRemove ? t('settings.remote_delete') : '',
                            onAlt:() => { closeModal(); deleteRemoteBackup(target,b.file); }
                        });
                    });
                }
            }
            if (missing.length > 1) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'btn btn-sm btn-secondary';
                button.textContent = t('backup.fill');
                button.disabled = busy;
                button.onclick = () => uploadMissing(b,missing);
                cell.appendChild(button);
            }
            return cell;
        }

        function renderList(backups) {
            if (backups.length === 0) {
                listBody.innerHTML = '<tr><td colspan="5" class="scheduled-list__empty">'
                    + t('settings.backup_list_empty') + '</td></tr>';
                return;
            }
            listBody.innerHTML = '';
            backups.forEach(function(b) {
                var tr = document.createElement('tr');

                var tdDate = document.createElement('td');
                tdDate.textContent = fmtDate(b.mtime);
                tr.appendChild(tdDate);

                var tdTier = document.createElement('td');
                var tierBadge = document.createElement('span');
                tierBadge.className = 'scheduled-tier scheduled-tier--' + b.tier;
                tierBadge.textContent = tierLabel(b.tier);
                tdTier.appendChild(tierBadge);
                const profile = document.createElement('div');
                profile.textContent = backupLabel(b);
                tdTier.appendChild(profile);
                tr.appendChild(tdTier);

                var tdSize = document.createElement('td');
                tdSize.textContent = fmtSize(b.size);
                tr.appendChild(tdSize);
                tr.appendChild(locationCell(b));

                var tdActions = document.createElement('td');
                var actions = document.createElement('div');
                actions.className = 'scheduled-list__actions';
                tdActions.appendChild(actions);

                var dlBtn = document.createElement('button');
                dlBtn.className = 'btn btn-secondary btn-sm';
                dlBtn.textContent = t('settings.backup_download');
                dlBtn.onclick = () => withLocal(b, () => downloadBackup(b.file));
                actions.appendChild(dlBtn);

                var rsBtn = document.createElement('button');
                rsBtn.className = 'btn btn-secondary btn-sm';
                rsBtn.textContent = t('settings.backup_restore_from_pool');
                rsBtn.onclick = () => withLocal(b, async () => {
                    if (b.profile !== 'editorial') {
                        if (!b.local && await reviewRestore(b.file)) return;
                        return restoreBackup(b.file);
                    }
                    rsBtn.disabled = true;
                    try { await reviewRestore(b.file); }
                    catch (err) { showToast(err.message, 'error'); }
                    finally { rsBtn.disabled = false; }
                });
                actions.appendChild(rsBtn);
                if (b.local) actions.appendChild(trashButton(t('settings.backup_delete'), () => deleteBackup(b.file)));
                else dlBtn.disabled = rsBtn.disabled = !b.sources.length;

                if (busy) actions.querySelectorAll('button').forEach(button => button.disabled = true);
                tr.appendChild(tdActions);
                listBody.appendChild(tr);
            });
        }

        function targetLabel(type) {
            return (remoteProviders[type] && remoteProviders[type].label) || type;
        }

        function localizeRemoteMessage(message) {
            var text = message || '';
            var map = {
                'Upload complete.': t('toast.remote_upload_success'),
                'Dropbox access token is missing.': t('settings.remote_error_dropbox_access_token_missing'),
                'Google Drive access token is missing.': t('settings.remote_error_google_access_token_missing'),
                'OneDrive access token is missing.': t('settings.remote_error_onedrive_access_token_missing'),
                'PHP ssh2 extension is required for SFTP/SCP uploads.': t('settings.remote_error_ssh2_required'),
                'PHP FTP extension is required for FTP/FTPS uploads.': t('settings.remote_error_ftp_required')
            };
            return map[text] || text;
        }

        function makeTarget(type) {
            return {
                id: type + '-' + Date.now().toString(36),
                type: type,
                name: targetLabel(type),
                enabled: true,
                settings: Object.assign({}, remoteDefaultSettings[type] || {}),
                last_upload: null,
                last_status: null,
                last_message: null,
                last_file: null
            };
        }

        function collectRemoteTargets() {
            if (!remoteListEl) return [];
            return Array.from(remoteListEl.querySelectorAll('.backup-remote-target')).map(function(card) {
                var target = {
                    id: card.dataset.id,
                    type: card.dataset.type,
                    name: card.querySelector('[data-field="name"]').value.trim(),
                    enabled: card.querySelector('[data-field="enabled"]').checked,
                    settings: {},
                    last_upload: card.dataset.lastUpload || null,
                    last_status: card.dataset.lastStatus || null,
                    last_message: card.dataset.lastMessage || null,
                    last_file: card.dataset.lastFile || null
                };
                card.querySelectorAll('[data-setting]').forEach(function(input) {
                    target.settings[input.dataset.setting] = input.type === 'checkbox' ? input.checked : input.value;
                });
                return target;
            });
        }

        function setRemoteTargets(targets) {
            savedTargets = targets.filter(t => t.enabled && ready(t));
            inventories.clear();
            scanStatus.textContent = '';
            remoteTargets = targets;
            // Only the server response includes masked credentials. Keep this state
            // across form edits, independently of the most recent upload result.
            connectedTargetIds.clear();
            targets.forEach(function(target) {
                var settings = target.settings || {};
                if (settings.access_token || settings.refresh_token) connectedTargetIds.add(target.id);
            });
            renderRemoteTargets();
        }

        function updateTargetStatus(card,target,needsConnection) {
            const status = card.querySelector('.backup-remote-target__status');
            const badge = card.querySelector('.backup-remote-target__title span');
            card.dataset.lastUpload = target.last_upload || '';
            card.dataset.lastStatus = target.last_status || '';
            card.dataset.lastMessage = target.last_message || '';
            card.dataset.lastFile = target.last_file || '';
            status.dataset.state = needsConnection ? 'idle' : target.last_status || 'idle';
            status.textContent = needsConnection ? t('settings.remote_connect_first')
                : target.last_status === 'connected' ? t('toast.remote_oauth_connected') : target.last_upload
                ? t('settings.remote_last_upload', {date:fmtDate(target.last_upload), message:localizeRemoteMessage(target.last_message || '')})
                : t('settings.remote_not_tested');
            const prefix = !needsConnection && target.last_status === 'error' ? '! ' : '';
            badge.textContent = prefix + targetLabel(target.type);
            badge.title = status.textContent;
        }

        function renderRemoteTargets() {
            if (!remoteListEl) return;
            if (!remoteTargets.length) {
                remoteListEl.innerHTML = '<div class="backup-remote__empty">' + t('settings.remote_empty') + '</div>';
                return;
            }
            remoteListEl.innerHTML = '';
            remoteTargets.forEach(function(target) {
                var provider = remoteProviders[target.type] || {};
                var oauthProvider = target.type === 'dropbox' || target.type === 'google_drive' || target.type === 'onedrive';
                var needsConnection = oauthProvider && !connectedTargetIds.has(target.id);
                var card = document.createElement('div');
                card.className = 'backup-remote-target';
                card.dataset.id = target.id;
                card.dataset.type = target.type;
                var header = document.createElement('div');
                header.className = 'backup-remote-target__header';
                var title = document.createElement('div');
                title.className = 'backup-remote-target__title';
                var enabled = document.createElement('input');
                enabled.type = 'checkbox';
                enabled.checked = !!target.enabled;
                enabled.dataset.field = 'enabled';
                enabled.setAttribute('aria-label', target.name || targetLabel(target.type));
                title.appendChild(enabled);
                var name = document.createElement('input');
                name.type = 'text';
                name.value = target.name || targetLabel(target.type);
                name.dataset.field = 'name';
                name.setAttribute('aria-label',targetLabel(target.type));
                title.appendChild(name);
                var badge = document.createElement('span');
                title.appendChild(badge);
                header.appendChild(title);

                var actions = document.createElement('div');
                actions.className = 'backup-remote-target__actions';
                const footer = document.createElement('div');
                footer.className = 'backup-remote-target__footer';
                if (oauthProvider) {
                    var connectBtn = document.createElement('button');
                    connectBtn.type = 'button';
                    connectBtn.className = 'btn btn-secondary btn-sm';
                    var connectKey = target.type === 'google_drive' ? 'google' : target.type;
                    connectBtn.textContent = needsConnection
                        ? t('settings.remote_connect_' + connectKey)
                        : t('settings.remote_reconnect');
                    connectBtn.onclick = function() { connectOAuthTarget(target.id, target.type); };
                    if (needsConnection) {
                        actions.appendChild(connectBtn);
                    } else {
                        const connected = document.createElement('span');
                        connected.className = 'backup-remote-target__connected';
                        connected.innerHTML = icon('check', 16, '2.5');
                        connected.append(t('settings.remote_connected'));
                        actions.appendChild(connected);
                        footer.appendChild(connectBtn);
                    }
                }
                var testBtn = document.createElement('button');
                testBtn.type = 'button';
                testBtn.className = 'btn btn-secondary btn-sm';
                testBtn.textContent = t('settings.remote_test');
                testBtn.disabled = needsConnection;
                testBtn.onclick = function() { testRemoteTarget(target.id); };
                actions.appendChild(testBtn);
                var filesBtn = document.createElement('button');
                filesBtn.type = 'button';
                filesBtn.className = 'btn btn-secondary btn-sm';
                filesBtn.textContent = t('settings.remote_files');
                filesBtn.disabled = needsConnection || !savedTargets.some(t => t.id === target.id);
                filesBtn.onclick = function() { loadRemoteFiles(target.id); };
                actions.appendChild(filesBtn);
                actions.appendChild(trashButton(t('btn.delete'), function() {
                    var label = t('settings.remote_remove_target');
                    var targetName = name.value.trim() || targetLabel(target.type);
                    var message = t('settings.remote_remove_target_confirm').replace('{name}', () => targetName);
                    showModal(label, message, function() {
                        closeModal();
                        if (!remoteListEl.contains(card)) return;
                        card.remove();
                        remoteTargets = collectRemoteTargets();
                        openTargets.delete(target.id);
                        updateDelivery(form);
                        if (!remoteTargets.length) renderRemoteTargets();
                    }, {
                        modalClass: 'modal-remote-remove',
                        confirmText: label,
                        confirmClass: 'btn btn-danger',
                        focusSelector: '#modalCancel'
                    });
                }));
                header.appendChild(actions);
                const toggle = document.createElement('button');
                toggle.type = 'button';
                toggle.className = 'btn btn-secondary btn-sm backup-target-toggle';
                toggle.title = t('settings.remote_backups') + ' · ' + (target.name || targetLabel(target.type));
                toggle.setAttribute('aria-label', toggle.title);
                toggle.setAttribute('aria-controls', 'backup-fields-' + target.id);
                function expand(open) {
                    if (open) openTargets.add(target.id);
                    else openTargets.delete(target.id);
                    toggle.setAttribute('aria-expanded', String(open));
                    toggle.innerHTML = '<svg aria-hidden="true" width="16" height="16" viewBox="0 0 16 16"><path d="M4 6l4 4 4-4" stroke="currentColor" fill="none" stroke-width="1.5"/></svg>';
                    details.hidden = !open;
                }
                toggle.onclick = () => expand(details.hidden);
                header.prepend(toggle);
                card.appendChild(header);
                const details = document.createElement('div');
                details.id = 'backup-fields-' + target.id;
                card.appendChild(details);
                expand(openTargets.has(target.id));

                var grid = document.createElement('div');
                grid.className = 'backup-remote-target__grid';
                (provider.fields || []).forEach(function(field) {
                    if (oauthProvider && (field === 'access_token' || field === 'refresh_token')) return;
                    if (target.type === 'dropbox' && provider.has_global_oauth && field === 'app_key') return;
                    if ((target.type === 'google_drive' || target.type === 'onedrive') && provider.has_global_oauth && (field === 'client_id' || field === 'client_secret')) return;
                    var label = document.createElement('label');
                    if (field === 'path_style' || field === 'ssl' || field === 'passive') label.className = 'backup-remote-target__check';
                    var span = document.createElement('span');
                    span.textContent = remoteFieldLabels[field] || field;
                    label.appendChild(span);
                    var input = document.createElement('input');
                    input.dataset.setting = field;
                    if (field === 'path_style' || field === 'ssl' || field === 'passive') {
                        input.type = 'checkbox';
                        input.checked = !!(target.settings && target.settings[field]);
                    } else {
                        input.type = 'text';
                        input.value = (target.settings && target.settings[field]) || '';
                        input.placeholder = (remotePlaceholders[target.type] && remotePlaceholders[target.type][field]) || '';
                        input.name = 'nibbly_remote_' + target.type + '_' + field + '_' + target.id;
                        input.id = 'nibbly_remote_' + target.id + '_' + field;
                        input.autocomplete = 'off';
                        input.autocapitalize = 'off';
                        input.spellcheck = false;
                        input.setAttribute('data-lpignore', 'true');
                        input.setAttribute('data-1p-ignore', 'true');
                        input.setAttribute('data-form-type', 'other');
                        if ((provider.secret_fields || []).indexOf(field) !== -1) {
                            input.className = 'backup-remote-target__secret';
                        }
                    }
                    label.appendChild(input);
                    grid.appendChild(label);
                });
                details.appendChild(grid);

                if (remoteProviderHints[target.type]) {
                    var hint = document.createElement('p');
                    hint.className = 'form-hint backup-remote-target__hint';
                    hint.textContent = remoteProviderHints[target.type];
                    details.appendChild(hint);
                }

                var status = document.createElement('div');
                status.className = 'backup-remote-target__status';
                footer.prepend(status);
                details.appendChild(footer);
                updateTargetStatus(card,target,needsConnection);
                remoteListEl.appendChild(card);
            });
        }

        async function saveRemoteSettingsOnly() {
            remoteTargets = collectRemoteTargets();
            var fd = new FormData();
            fd.append('action', 'backup-update-settings');
            fd.append('csrf_token', CSRF_TOKEN);
            fd.append('remote_targets', JSON.stringify(remoteTargets));
            var res = await fetch('api.php', { method: 'POST', body: fd });
            var json = await res.json();
            if (!json.success) throw new Error(json.message);
            remoteProviders = json.data.remote_providers || remoteProviders;
            setRemoteTargets(json.data.remote_targets || remoteTargets);
            drawInventory();
        }

        async function testRemoteTarget(targetId) {
            try {
                await saveRemoteSettingsOnly();
                var fd = new FormData();
                fd.append('action', 'backup-test-remote');
                fd.append('csrf_token', CSRF_TOKEN);
                fd.append('target_id', targetId);
                var res = await fetch('api.php', { method: 'POST', body: fd });
                var json = await res.json();
                if (!json.success) throw new Error(json.message);
                showToast(t('toast.remote_test_success'), 'success');
                refresh();
            } catch (err) {
                showToast(t('toast.remote_test_failed', { message: localizeRemoteMessage(err.message || String(err)) }), 'error');
                refresh();
            }
        }

        async function connectOAuthTarget(targetId, type) {
            var popup = window.open('about:blank', '_blank');
            try {
                await saveRemoteSettingsOnly();
                var target = remoteTargets.find(function(tg) { return tg.id === targetId; });
                var requiredField = type === 'dropbox' ? 'app_key' : 'client_id';
                var provider = remoteProviders[type] || {};
                if (!target || !target.settings || (!target.settings[requiredField] && !provider.has_global_oauth)) {
                    if (popup) popup.close();
                    showToast(t(type === 'dropbox' ? 'toast.remote_dropbox_app_key_missing' : 'toast.remote_client_id_missing'), 'error');
                    return;
                }
                var action = type === 'dropbox'
                    ? 'backup-dropbox-oauth-start'
                    : (type === 'google_drive' ? 'backup-google-oauth-start' : 'backup-onedrive-oauth-start');
                // Start via POST in the already-open tab. Keep CSRF tokens out of URLs.
                var doc = popup ? popup.document : document;
                var form = doc.createElement('form');
                form.method = 'post';
                form.action = new URL('api.php', document.baseURI).href;
                for (const [name, value] of Object.entries({action, csrf_token: CSRF_TOKEN, target_id: targetId})) {
                    var input = doc.createElement('input');
                    input.type = 'hidden';
                    input.name = name;
                    input.value = value;
                    form.appendChild(input);
                }
                doc.body.appendChild(form);
                form.submit();
            } catch (err) {
                if (popup) popup.close();
                showToast(t('toast.remote_oauth_connect_failed', { message: localizeRemoteMessage(err.message || String(err)) }), 'error');
            }
        }

        function deleteRemoteBackup(target, file) {
            const targetId = target.id;
            showModal(t('settings.remote_delete'), target.name + ' · ' + file + '\n' + t('settings.remote_delete_confirm'), async function() {
                closeModal();
                try {
                    var fd = new FormData();
                    fd.append('action', 'backup-remote-delete');
                    if (target.revision) fd.set('target_revision',target.revision);
                    fd.append('csrf_token', CSRF_TOKEN);
                    fd.append('target_id', targetId);
                    fd.append('file', file);
                    var res = await fetch('api.php', { method: 'POST', body: fd });
                    var json = await res.json();
                    if (!json.success) throw new Error(json.message);
                    showToast(t('toast.remote_delete_success'), 'success');
                    await scanLocations(targetId);
                } catch (err) {
                    showToast(t('toast.remote_delete_failed', { message: localizeRemoteMessage(err.message || String(err)) }), 'error');
                }
            }, {modalClass:'modal-remote-remove',confirmText:t('settings.remote_delete'),focusSelector:'#modalCancel'});
        }

        async function downloadBackup(file) {
            try {
                var fd = new FormData();
                fd.append('action', 'backup-prepare-download');
                fd.append('csrf_token', CSRF_TOKEN);
                fd.append('file', file);
                var res = await fetch('api.php', { method: 'POST', body: fd });
                var json = await res.json();
                if (!json.success) throw new Error(json.message);
                var url = 'api.php?action=download-site-backup'
                    + '&token=' + encodeURIComponent(json.data.token)
                    + '&csrf_token=' + encodeURIComponent(CSRF_TOKEN)
                    + '&filename=' + encodeURIComponent(json.data.filename);
                var a = document.createElement('a');
                a.href = url;
                a.download = json.data.filename;
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
                showToast(t('toast.backup_download_started'), 'success');
            } catch (err) {
                showToast(t('toast.backup_site_failed', { message: err.message || String(err) }), 'error');
            }
        }

        function restoreBackup(file) {
            showModal(
                t('settings.restore_title'),
                '<div class="modal-choice-list">' +
                    '<label class="modal-choice">' +
                        '<input type="radio" name="restoreMode" value="content" checked>' +
                        '<span><strong>' + escapeHtml(t('settings.restore_content')) + '</strong><small>' + escapeHtml(t('settings.restore_content_desc')) + '</small></span>' +
                    '</label>' +
                    '<label class="modal-choice">' +
                        '<input type="radio" name="restoreMode" value="full">' +
                        '<span><strong>' + escapeHtml(t('settings.restore_full')) + '</strong><small>' + escapeHtml(t('settings.restore_full_desc')) + '</small></span>' +
                    '</label>' +
                '</div>',
                function() {
                    var selected = document.querySelector('input[name="restoreMode"]:checked');
                    var mode = selected ? selected.value : 'content';
                    closeModal();

                    var warningKey = mode === 'full'
                        ? 'settings.backup_restore_pool_warning_full'
                        : 'settings.backup_restore_pool_warning_content';

                    showModal(t('settings.restore_title'), t(warningKey), async function() {
                        closeModal();
                        try {
                            var fd = new FormData();
                            fd.append('action', 'restore-site-backup');
                            fd.append('csrf_token', CSRF_TOKEN);
                            fd.append('restore_mode', mode);
                            fd.append('pool_file', file);
                            var res = await fetch('api.php', { method: 'POST', body: fd });
                            var json = await readRestoreResponse(res, false);
                            if (json.success) {
                                var toastKey = mode === 'full' ? 'toast.restore_success_full' : 'toast.restore_success_content';
                                showRestoreResult(t(toastKey, { extracted: json.data.extracted }), json.data);
                            } else {
                                showToast(t('toast.restore_failed', { message: json.message }), 'error');
                            }
                        } catch (err) {
                            showToast(t('toast.restore_failed', { message: err.message || String(err) }), 'error');
                        }
                    });
                },
                {
                    html: true,
                    confirmText: t('settings.restore_title'),
                    confirmClass: 'btn btn-primary'
                }
            );
        }

        function deleteBackup(file) {
            showModal(t('settings.backup_delete'), t('settings.backup_delete_confirm'), async function() {
                closeModal();
                try {
                    var fd = new FormData();
                    fd.append('action', 'backup-delete');
                    fd.append('csrf_token', CSRF_TOKEN);
                    fd.append('file', file);
                    var res = await fetch('api.php', { method: 'POST', body: fd });
                    var json = await res.json();
                    if (json.success) {
                        showToast(t('toast.backup_deleted'), 'success');
                        await reloadList();
                    } else {
                        showToast(t('toast.backup_delete_failed', { message: json.message }), 'error');
                    }
                } catch (err) {
                    showToast(t('toast.backup_delete_failed', { message: err.message || String(err) }), 'error');
                }
            });
        }

        form.addEventListener('submit', async function(e) {
            e.preventDefault();
            saveBtn.disabled = true;
            try {
                var fd = new FormData();
                fd.append('action', 'backup-update-settings');
                fd.append('csrf_token', CSRF_TOKEN);
                fd.append('enabled', enabledEl.checked ? 'true' : 'false');
                fd.append('cron_mode', selectedCronMode());
                fd.append('retention_daily', dailyEl.value);
                fd.append('retention_weekly', weeklyEl.value);
                fd.append('retention_monthly', monthlyEl.value);
                fd.append('retention_yearly', yearlyEl.value);
                fd.append('storage_limit_mb', limitEl.value);
                fd.set('delivery', deliveryValue(form));
                remoteTargets = collectRemoteTargets();
                fd.append('remote_targets', JSON.stringify(remoteTargets));
                var res = await fetch('api.php', { method: 'POST', body: fd });
                var json = await res.json();
                if (json.success) {
                    showToast(t('toast.scheduled_backup_settings_saved'), 'success');
                    refresh();
                } else {
                    showToast(t('toast.scheduled_backup_settings_failed', { message: json.message }), 'error');
                }
            } catch (err) {
                showToast(t('toast.scheduled_backup_settings_failed', { message: err.message || String(err) }), 'error');
            } finally {
                saveBtn.disabled = false;
            }
        });

        if (remoteAddBtn) {
            remoteAddBtn.addEventListener('click', function() {
                remoteTargets = collectRemoteTargets();
                const added = makeTarget(remoteSelectEl.value);
                remoteTargets.push(added);
                openTargets.add(added.id);
                renderRemoteTargets();
                updateDelivery(form);
            });
        }

        window.addEventListener('message', function(event) {
            if (event.origin === window.location.origin && event.data && event.data.type === 'nibbly:backup-oauth') {
                if (event.data.ok === true) {
                    refresh();
                    showToast(t('toast.remote_oauth_connected'), 'success');
                } else {
                    showToast(t('toast.remote_oauth_connect_failed', {message: event.data.title || ''}), 'error');
                }
            }
        });

        cronCopyBtns.forEach(button => {
            const code = document.getElementById(button.dataset.copyCode);
            let reset;
            button.addEventListener('click', async () => {
                clearTimeout(reset);
                button.textContent = t('settings.cron_copy');
                try {
                    if (navigator.clipboard?.writeText) {
                        await navigator.clipboard.writeText(code.textContent);
                    } else {
                        const selection = window.getSelection();
                        selection.selectAllChildren(code);
                        try {
                            if (!document.execCommand('copy')) throw new Error();
                        } finally {
                            selection.removeAllRanges();
                        }
                    }
                    button.textContent = t('settings.cron_copied');
                    reset = setTimeout(() => { button.textContent = t('settings.cron_copy'); }, 1500);
                } catch {
                    showToast(t('settings.cron_copy_failed'), 'error');
                }
            });
        });

        // Refresh whenever the backup tab is shown (lazy: only fetch when visible).
        var backupTab = document.getElementById('backupTab');
        var observer = new MutationObserver(function() {
            if (backupTab.style.display !== 'none') refresh();
        });
        observer.observe(backupTab, { attributes: true, attributeFilter: ['style'] });
        if (backupTab.style.display !== 'none') refresh();

        // Refresh after a manual create-site-backup so the new entry shows up.
        var createBtn = document.getElementById('createSiteBackupBtn');
        if (createBtn) {
            createBtn.addEventListener('created', refresh);
        }
    })();
