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
        const page = document.getElementById('historyPage');
        const status = document.getElementById('historyStatus');
        const list = document.getElementById('historyPreview');
        const save = form.querySelector('button[type="submit"]');
        let savedMode = '';
        let request = 0;

        async function api(url, options) {
            const result = await (await fetch(url, options)).json();
            if (!result.success) throw new Error(result.message);
            return result.data;
        }

        async function preview() {
            const id = ++request;
            list.replaceChildren();
            save.disabled = true;
            status.textContent = t('menus.loading');
            try {
                const query = new URLSearchParams({action: 'get-page-history-preview', page: page.value, mode: mode.value});
                const items = page.value ? await api('api.php?' + query) : [];
                if (id !== request) return;
                const kept = items.filter(item => item.keep).length;
                status.textContent = items.length ? t('history.summary', {keep: kept, remove: items.length - kept}) : t('backups.no_backups');
                const rows = document.createDocumentFragment();
                for (const item of items) {
                    const row = document.createElement('li');
                    const decision = item.pinned ? 'history.protected' : item.keep ? 'history.keep' : 'history.remove';
                    row.textContent = [item.filename, t(decision), item.label].filter(Boolean).join(' · ');
                    rows.appendChild(row);
                }
                list.replaceChildren(rows);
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
        var lastRunEl      = document.getElementById('scheduledLastRun');
        var statusMsgEl    = document.getElementById('scheduledStatusMessage');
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
        var remoteProviders = {};
        var remoteFileCache = {};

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
            s3: { endpoint: 'https://s3.example.com', region: 'eu-central-1', prefix: 'nibbly', path_style: '0' },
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
        function setCronMode(mode) {
            cronModeEls.forEach(function(input) {
                input.checked = input.value === (mode === 'web' ? 'web' : 'server');
            });
        }
        function webCronUrl(token) {
            if (!token) return '—';
            var url = new URL('../api/backup-cron.php', window.location.href);
            url.searchParams.set('token', token);
            return url.toString();
        }

        const editorialForm = document.getElementById('editorialScheduleForm');
        const editorialSave = editorialForm.querySelector('button[type=submit]');
        let editorialRemote = false;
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
            editorialRemote = s.destinations.some(key => Object.hasOwn(s.targets,key));
            for (const [key, name] of Object.entries(s.targets)) {
                const label = document.createElement('label');
                const input = document.createElement('input');
                input.type = 'checkbox';
                input.value = key;
                input.checked = s.destinations.includes(key);
                label.append(input, ' ' + name);
                targets.appendChild(label);
            }
            if (!targets.childElementCount) targets.append(t('toast.remote_no_enabled_targets'));
            if (s.destinations.some(key => !Object.hasOwn(s.targets,key))) targets.append(t('backup.select_again'));
            document.getElementById('editorialRemoteFolder').textContent = Object.keys(s.targets).length ? s.folder : '';
            const status = document.getElementById('editorialRunStatus');
            status.dataset.state = ['error','warning'].includes(s.last_status) ? s.last_status : 'idle';
            status.textContent = t('settings.last_run') + ' · ' + (s.last_run ? fmtDate(Date.parse(s.last_run)/1000) : t('settings.last_run_never'))
                + (s.last_message ? ' · ' + s.last_message : '');
            document.getElementById('editorialStorage').textContent = t('backup.editorial') + ' · '
                + t('settings.storage_count', {count:s.count, size:fmtSize(s.total_bytes)});
            editorialSave.disabled = false;
        }
        editorialForm.addEventListener('submit', async e => {
            e.preventDefault();
            const fd = new FormData(editorialForm);
            fd.set('destinations', JSON.stringify(Array.from(editorialForm.querySelectorAll('#editorialTargets input:checked'), el => el.value)));
            for (const name of ['enabled','include_media']) fd.set(name,editorialForm.elements[name].checked);
            editorialSave.disabled = true;
            try {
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
                if (webCronUrlEl) webCronUrlEl.textContent = webCronUrl(s.web_cron_token || '');
                dailyEl.value     = s.retention.daily;
                weeklyEl.value    = s.retention.weekly;
                monthlyEl.value   = s.retention.monthly;
                yearlyEl.value    = s.retention.yearly;
                limitEl.value     = s.storage_limit_mb;
                remoteTargets     = s.remote_targets || [];
                remoteProviders   = s.remote_providers || {};
                renderRemoteTargets();

                // Last run + cron health
                if (s.last_run) {
                    lastRunEl.textContent = fmtDate(s.last_run);
                    var ageMs = Date.now() - new Date(s.last_run).getTime();
                    var ageDays = Math.floor(ageMs / 86400000);
                    if (s.last_status === 'error') {
                        statusEl.dataset.state = 'error';
                        statusMsgEl.textContent = t('settings.last_run_error', { message: s.last_message || '' });
                    } else if (s.last_status === 'warning') {
                        statusEl.dataset.state = 'warning';
                        statusMsgEl.textContent = s.last_message;
                    } else if (s.enabled && ageDays >= 2) {
                        statusEl.dataset.state = 'warning';
                        statusMsgEl.textContent = t('settings.last_run_warning', { days: ageDays });
                    } else {
                        statusEl.dataset.state = 'ok';
                        statusMsgEl.textContent = t('settings.last_run_ok');
                    }
                } else {
                    lastRunEl.textContent = t('settings.last_run_never');
                    if (s.enabled) {
                        statusEl.dataset.state = 'warning';
                        statusMsgEl.textContent = t('settings.last_run_warning', { days: '∞' });
                    } else {
                        statusEl.dataset.state = 'idle';
                        statusMsgEl.textContent = '';
                    }
                }

                // Storage summary
                storageCountEl.textContent = t('settings.storage_count', {
                    count: s.count, size: fmtSize(s.total_bytes)
                });
                if (s.oldest && s.newest && s.count > 0) {
                    storageDatesEl.textContent = ' · '
                        + t('settings.storage_oldest', { date: fmtDate(s.oldest) })
                        + ' · '
                        + t('settings.storage_newest', { date: fmtDate(s.newest) });
                } else {
                    storageDatesEl.textContent = '';
                }

                renderEditorial(await backupRequest(new FormData(),'backup-editorial-status'));
                // Backup list
                var listRes = await fetch('api.php?action=backup-list');
                var listJson = await listRes.json();
                if (!listJson.success) throw new Error(listJson.message);
                var backups = listJson.data.backups || [];
                renderList(backups.concat(listJson.data.editorial || []).sort((a,b) => b.mtime - a.mtime));
            } catch (err) {
                statusEl.dataset.state = 'error';
                statusMsgEl.textContent = err.message || String(err);
            }
        }

        function renderList(backups) {
            if (backups.length === 0) {
                listBody.innerHTML = '<tr><td colspan="4" class="scheduled-list__empty">'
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
                tierBadge.textContent = b.tier;
                tdTier.appendChild(tierBadge);
                const profile = document.createElement('div');
                profile.textContent = backupLabel(b);
                tdTier.appendChild(profile);
                tr.appendChild(tdTier);

                var tdSize = document.createElement('td');
                tdSize.textContent = fmtSize(b.size);
                tr.appendChild(tdSize);

                var tdActions = document.createElement('td');
                tdActions.className = 'scheduled-list__actions';

                var dlBtn = document.createElement('button');
                dlBtn.className = 'btn btn-secondary btn-sm';
                dlBtn.textContent = t('settings.backup_download');
                dlBtn.onclick = function() { downloadBackup(b.file); };
                tdActions.appendChild(dlBtn);

                var rsBtn = document.createElement('button');
                rsBtn.className = 'btn btn-secondary btn-sm';
                rsBtn.textContent = t('settings.backup_restore_from_pool');
                rsBtn.onclick = async function() {
                    if (b.profile !== 'editorial') return restoreBackup(b.file);
                    rsBtn.disabled = true;
                    try { await reviewRestore(b.file); }
                    catch (err) { showToast(err.message, 'error'); }
                    finally { rsBtn.disabled = false; }
                };
                tdActions.appendChild(rsBtn);

                var delBtn = document.createElement('button');
                delBtn.className = 'btn btn-danger btn-sm';
                delBtn.textContent = t('settings.backup_delete');
                delBtn.onclick = function() { deleteBackup(b.file); };
                tdActions.appendChild(delBtn);

                if (b.profile === 'editorial' ? editorialRemote : remoteTargets.length > 0) {
                    var upBtn = document.createElement('button');
                    upBtn.className = 'btn btn-secondary btn-sm';
                    upBtn.textContent = t('settings.remote_upload');
                    upBtn.onclick = function() { uploadBackupRemote(b.file, upBtn, b.profile === 'editorial'); };
                    tdActions.appendChild(upBtn);
                }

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

        function renderRemoteTargets() {
            if (!remoteListEl) return;
            if (!remoteTargets.length) {
                remoteListEl.innerHTML = '<div class="backup-remote__empty">' + t('settings.remote_empty') + '</div>';
                return;
            }
            remoteListEl.innerHTML = '';
            remoteTargets.forEach(function(target, idx) {
                var provider = remoteProviders[target.type] || {};
                var oauthProvider = target.type === 'dropbox' || target.type === 'google_drive' || target.type === 'onedrive';
                var card = document.createElement('div');
                card.className = 'backup-remote-target';
                card.dataset.id = target.id;
                card.dataset.type = target.type;
                card.dataset.lastUpload = target.last_upload || '';
                card.dataset.lastStatus = target.last_status || '';
                card.dataset.lastMessage = target.last_message || '';
                card.dataset.lastFile = target.last_file || '';

                var header = document.createElement('div');
                header.className = 'backup-remote-target__header';
                var title = document.createElement('div');
                title.className = 'backup-remote-target__title';
                var enabled = document.createElement('input');
                enabled.type = 'checkbox';
                enabled.checked = !!target.enabled;
                enabled.dataset.field = 'enabled';
                title.appendChild(enabled);
                var name = document.createElement('input');
                name.type = 'text';
                name.value = target.name || targetLabel(target.type);
                name.dataset.field = 'name';
                title.appendChild(name);
                var badge = document.createElement('span');
                badge.textContent = targetLabel(target.type);
                title.appendChild(badge);
                header.appendChild(title);

                var actions = document.createElement('div');
                actions.className = 'backup-remote-target__actions';
                if (target.type === 'dropbox' || target.type === 'google_drive' || target.type === 'onedrive') {
                    var connectBtn = document.createElement('button');
                    connectBtn.type = 'button';
                    connectBtn.className = 'btn btn-secondary btn-sm';
                    connectBtn.textContent = target.type === 'dropbox'
                        ? t('settings.remote_connect_dropbox')
                        : (target.type === 'google_drive' ? t('settings.remote_connect_google') : t('settings.remote_connect_onedrive'));
                    connectBtn.onclick = function() { connectOAuthTarget(target.id, target.type); };
                    actions.appendChild(connectBtn);
                }
                var testBtn = document.createElement('button');
                testBtn.type = 'button';
                testBtn.className = 'btn btn-secondary btn-sm';
                testBtn.textContent = t('settings.remote_test');
                testBtn.onclick = function() { testRemoteTarget(target.id); };
                actions.appendChild(testBtn);
                var filesBtn = document.createElement('button');
                filesBtn.type = 'button';
                filesBtn.className = 'btn btn-secondary btn-sm';
                filesBtn.textContent = t('settings.remote_files');
                filesBtn.onclick = function() { loadRemoteFiles(target.id); };
                actions.appendChild(filesBtn);
                var removeBtn = document.createElement('button');
                removeBtn.type = 'button';
                removeBtn.className = 'btn btn-danger btn-sm';
                removeBtn.textContent = t('btn.delete');
                removeBtn.onclick = function() {
                    remoteTargets.splice(idx, 1);
                    renderRemoteTargets();
                };
                actions.appendChild(removeBtn);
                header.appendChild(actions);
                card.appendChild(header);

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
                card.appendChild(grid);

                if (remoteProviderHints[target.type]) {
                    var hint = document.createElement('p');
                    hint.className = 'form-hint backup-remote-target__hint';
                    hint.textContent = remoteProviderHints[target.type];
                    card.appendChild(hint);
                }

                var status = document.createElement('div');
                status.className = 'backup-remote-target__status';
                status.dataset.state = target.last_status || 'idle';
                status.textContent = target.last_upload
                    ? t('settings.remote_last_upload', { date: fmtDate(target.last_upload), message: localizeRemoteMessage(target.last_message || '') })
                    : t('settings.remote_not_tested');
                card.appendChild(status);
                if (remoteFileCache[target.id]) {
                    card.appendChild(renderRemoteFileList(target.id, remoteFileCache[target.id]));
                }
                remoteListEl.appendChild(card);
            });
        }

        function renderRemoteFileList(targetId, files) {
            var box = document.createElement('div');
            box.className = 'backup-remote-files';
            if (!files.length) {
                box.textContent = t('settings.remote_files_empty');
                return box;
            }
            files.forEach(function(file) {
                var row = document.createElement('div');
                row.className = 'backup-remote-file';
                var meta = document.createElement('div');
                meta.className = 'backup-remote-file__meta';
                var name = document.createElement('strong');
                name.textContent = file.file;
                var details = document.createElement('span');
                details.textContent = file.tier + ' · ' + fmtSize(file.size) + ' · ' + fmtDate(file.mtime);
                meta.appendChild(name);
                meta.appendChild(details);
                row.appendChild(meta);
                var actions = document.createElement('div');
                actions.className = 'backup-remote-file__actions';
                var importBtn = document.createElement('button');
                importBtn.type = 'button';
                importBtn.className = 'btn btn-secondary btn-sm';
                importBtn.textContent = t('settings.remote_import');
                importBtn.onclick = function() { importRemoteBackup(targetId, file.file); };
                actions.appendChild(importBtn);
                var deleteBtn = document.createElement('button');
                deleteBtn.type = 'button';
                deleteBtn.className = 'btn btn-danger btn-sm';
                deleteBtn.textContent = t('btn.delete');
                deleteBtn.onclick = function() { deleteRemoteBackup(targetId, file.file); };
                actions.appendChild(deleteBtn);
                row.appendChild(actions);
                box.appendChild(row);
            });
            return box;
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
            remoteTargets = json.data.remote_targets || remoteTargets;
            remoteProviders = json.data.remote_providers || remoteProviders;
            renderRemoteTargets();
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
                var url = 'api.php?action=' + action
                    + '&csrf_token=' + encodeURIComponent(CSRF_TOKEN)
                    + '&target_id=' + encodeURIComponent(targetId);
                if (popup) {
                    popup.location = url;
                } else {
                    window.location.href = url;
                }
            } catch (err) {
                if (popup) popup.close();
                showToast(t('toast.remote_oauth_connect_failed', { message: localizeRemoteMessage(err.message || String(err)) }), 'error');
            }
        }

        async function uploadBackupRemote(file, button, editorial) {
            var originalHtml = button ? button.innerHTML : '';
            var actionButtons = [];
            function setBusy(isBusy) {
                if (!button) return;
                var row = button.closest('tr');
                actionButtons = row ? Array.from(row.querySelectorAll('button')) : [button];
                actionButtons.forEach(function(btn) { btn.disabled = isBusy; });
                button.classList.toggle('is-loading', isBusy);
                button.setAttribute('aria-busy', isBusy ? 'true' : 'false');
                button.innerHTML = isBusy
                    ? '<span class="btn-spinner" aria-hidden="true"></span><span>' + t('settings.remote_uploading') + '</span>'
                    : originalHtml;
            }
            try {
                setBusy(true);
                if (editorial) {
                    const upload = new FormData();
                    upload.set('profile','editorial');
                    upload.set('file',file);
                    await backupRequest(upload,'backup-upload-remote');
                    showToast(t('toast.remote_upload_success'),'success');
                    await refresh();
                    return;
                }
                await saveRemoteSettingsOnly();
                var enabledTargets = remoteTargets.filter(function(tg) { return tg.enabled; });
                if (!enabledTargets.length) {
                    showToast(t('toast.remote_no_enabled_targets'), 'error');
                    return;
                }
                var fd = new FormData();
                fd.append('action', 'backup-upload-remote');
                fd.append('csrf_token', CSRF_TOKEN);
                fd.append('file', file);
                var res = await fetch('api.php', { method: 'POST', body: fd });
                var json = await res.json();
                if (!json.success) throw new Error(json.message);
                showToast(t('toast.remote_upload_success'), 'success');
                refresh();
            } catch (err) {
                showToast(t('toast.remote_upload_failed', { message: localizeRemoteMessage(err.message || String(err)) }), 'error');
                refresh();
            } finally {
                setBusy(false);
            }
        }

        async function loadRemoteFiles(targetId) {
            try {
                var res = await fetch('api.php?action=backup-remote-list&target_id=' + encodeURIComponent(targetId));
                var json = await res.json();
                if (!json.success) throw new Error(json.message);
                remoteFileCache[targetId] = json.data.files || [];
                renderRemoteTargets();
            } catch (err) {
                showToast(t('toast.remote_list_failed', { message: localizeRemoteMessage(err.message || String(err)) }), 'error');
            }
        }

        async function importRemoteBackup(targetId, file) {
            try {
                var fd = new FormData();
                fd.append('action', 'backup-remote-import');
                fd.append('csrf_token', CSRF_TOKEN);
                fd.append('target_id', targetId);
                fd.append('file', file);
                var res = await fetch('api.php', { method: 'POST', body: fd });
                var json = await res.json();
                if (!json.success) throw new Error(json.message);
                showToast(t('toast.remote_import_success'), 'success');
                refresh();
            } catch (err) {
                showToast(t('toast.remote_import_failed', { message: localizeRemoteMessage(err.message || String(err)) }), 'error');
            }
        }

        function deleteRemoteBackup(targetId, file) {
            showModal(t('settings.remote_delete'), t('settings.remote_delete_confirm'), async function() {
                closeModal();
                try {
                    var fd = new FormData();
                    fd.append('action', 'backup-remote-delete');
                    fd.append('csrf_token', CSRF_TOKEN);
                    fd.append('target_id', targetId);
                    fd.append('file', file);
                    var res = await fetch('api.php', { method: 'POST', body: fd });
                    var json = await res.json();
                    if (!json.success) throw new Error(json.message);
                    showToast(t('toast.remote_delete_success'), 'success');
                    await loadRemoteFiles(targetId);
                } catch (err) {
                    showToast(t('toast.remote_delete_failed', { message: localizeRemoteMessage(err.message || String(err)) }), 'error');
                }
            });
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
                        refresh();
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
                remoteTargets.push(makeTarget(remoteSelectEl.value));
                renderRemoteTargets();
            });
        }

        window.addEventListener('message', function(event) {
            if (event.origin === window.location.origin && event.data && event.data.type === 'nibbly:backup-oauth') {
                refresh();
                showToast(t('toast.remote_oauth_connected'), 'success');
            }
        });

        cronCopyBtns.forEach(function(cronCopyBtn) {
            cronCopyBtn.addEventListener('click', function() {
                var codeEl = document.getElementById(cronCopyBtn.dataset.copyCode);
                if (!codeEl) return;
                var text = codeEl.textContent;
                var done = function() {
                    var orig = cronCopyBtn.textContent;
                    cronCopyBtn.textContent = t('settings.cron_copied');
                    setTimeout(function() { cronCopyBtn.textContent = orig; }, 1500);
                };
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).then(done, done);
                } else {
                    // Fallback: select + execCommand
                    var range = document.createRange();
                    range.selectNode(codeEl);
                    window.getSelection().removeAllRanges();
                    window.getSelection().addRange(range);
                    try { document.execCommand('copy'); done(); } catch (e) { done(); }
                    window.getSelection().removeAllRanges();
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
