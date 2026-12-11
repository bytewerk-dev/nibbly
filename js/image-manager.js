/*
 * Nibbly Image Manager — Unified Component
 *
 * Shared between the frontend inline editor and the backend dashboard.
 * Consumers initialize it once via NbImageManager.init({...}) and then
 * call NbImageManager.open(callback, currentPath, { types: ['image'] }) to pick media.
 *
 * Depends on css/image-manager.css and css/nibbly-admin-tokens.css.
 */

(function () {
    'use strict';

    // ============================================================
    // CONFIGURATION (set via init())
    // ============================================================
    var config = {
        apiUrl: 'api.php',
        csrfToken: '',
        t: function (key) { return key; },
        showToast: function (msg) { console.log(msg); },
        showConfirm: null, // optional; falls back to window.confirm
        canGenerateImages: function () { return false; },
        openImageGenerator: null,
        itemsPerPage: 25,
    };

    // ============================================================
    // STATE
    // ============================================================
    var state = {
        data: [],
        filtered: [],
        selectedPath: null,
        selectedPaths: [],
        revealSelection: false,
        multiplePicker: false,
        callback: null,
        isPicker: false,
        allowedTypes: ['image'],
        activeType: 'image',
        view: 'grid',
        mode: 'library',
        sort: { field: 'date', dir: 'desc' },
        search: '',
        folders: [],
        folderFilter: 'all',
        expandedFolders: {},
        lightboxItem: null,
        page: 1,
        bulk: {},          // library selection for batch actions: "type:name" => item
        bulkAnchor: null,  // index in state.filtered of the last toggled item (shift range)
    };

    // Files one batch request may carry (NIBBLY_MEDIA_BATCH_MAX in admin/api/media-operations.php)
    var BULK_CHUNK = 200;
    var BULK_MAX_ZIP = 500;
    var ZIP_UPLOAD_MAX = 512 * 1024 * 1024;

    var replaceTarget = null;
    var moveTarget = null;
    var renameTarget = null;
    var pendingRename = null;
    var statesTarget = null;   // media item whose properties panel is open
    var mediaStates = [];      // registered media states from list-media (includes/media-states.php)
    var localTools = null;
    var zipAvailable = true;   // the server has the PHP zip extension (list-media reports zip)     // {platform, commands} when Nibbly runs on this machine (includes/media-local-tools.php)
    var previousFocus = null;
    // Upload limits from the server (list-media): what PHP lets through and what Nibbly allows
    var uploadLimits = null;
    var mediaTypes = {
        image: {
            labelKey: 'media.type_images',
            uploadLabelKey: 'image.upload',
            formatsKey: 'image.formats_hint',
            accept: '.jpg,.jpeg,.png,.webp,.gif,.svg,image/*',
            extensions: ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg'],
            maxSize: 5 * 1024 * 1024,
        },
        audio: {
            labelKey: 'media.type_audio',
            uploadLabelKey: 'audio.upload',
            formatsKey: 'audio.formats_hint',
            accept: '.mp3,.wav,.ogg,.m4a,.aac,.flac,audio/*',
            extensions: ['mp3', 'wav', 'ogg', 'm4a', 'aac', 'flac'],
            maxSize: 50 * 1024 * 1024,
        },
        video: {
            labelKey: 'media.type_video',
            uploadLabelKey: 'media.upload',
            formatsKey: 'media.video_formats_hint',
            accept: '.mp4,.webm,.mov,.m4v,video/*',
            extensions: ['mp4', 'webm', 'mov', 'm4v'],
            maxSize: 250 * 1024 * 1024,
        },
        document: {
            labelKey: 'media.type_documents',
            uploadLabelKey: 'media.upload',
            formatsKey: 'media.document_formats_hint',
            accept: '.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.rtf,application/pdf,text/plain',
            extensions: ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'rtf'],
            maxSize: 50 * 1024 * 1024,
        },
    };

    // ============================================================
    // SVG ICONS
    // ============================================================
    var Icons = {
        upload: '<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path data-nb-motion="up" d="M12 3v12m5-7-5-5-5 5"/></svg>',
        grid: '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M3 3h8v8H3zM13 3h8v8h-8zM3 13h8v8H3zM13 13h8v8h-8z"/></svg>',
        list: '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M3 5h18v2H3zM3 11h18v2H3zM3 17h18v2H3z"/></svg>',
        zoomIn: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16" y2="16"/><line x1="11" y1="8" x2="11" y2="14"/><line x1="8" y1="11" x2="14" y2="11"/></svg>',
        eye: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>',
        download: '<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path data-nb-motion="down" d="M12 15V3m-5 7 5 5 5-5"/></svg>',
        ai: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2l1.6 5.2L19 9l-5.4 1.8L12 16l-1.6-5.2L5 9l5.4-1.8L12 2z"/><path d="M19 14l.8 2.7L22 17.5l-2.2.8L19 21l-.8-2.7-2.2-.8 2.2-.8L19 14z"/><path d="M5 13l.7 2.1L8 16l-2.3.9L5 19l-.7-2.1L2 16l2.3-.9L5 13z"/></svg>',
        sliders: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 6h10M18 6h2M4 12h3M11 12h9M4 18h12M20 18h0"/><circle cx="16" cy="6" r="2"/><circle cx="9" cy="12" r="2"/><circle cx="18" cy="18" r="2"/></svg>',
        replace: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>',
        delete: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><g fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M8.451,5.968V3.484 c0-1.371,1.113-2.484,2.484-2.484h2.129c1.371,0,2.484,1.113,2.484,2.484v2.484 M2.065,5.968h19.871 M4.194,5.968l1.732,14.733 c0.156,1.334,1.277,2.299,2.626,2.299h6.898c1.348,0,2.47-0.965,2.626-2.299l1.732-14.733 M8.341,9.804l0.753,9.616 M12,9.804 v9.616 M15.66,9.804l-0.753,9.616"/></g></svg>',
        copy: '<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect data-nb-motion="copy" x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>',
        reveal: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M9 14l3-3 3 3"/><path d="M12 11v6"/></svg>',
        external: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>',
        drive: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="12" x2="2" y2="12"/><path d="M5.45 5.11L2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/><line x1="6" y1="16" x2="6.01" y2="16"/><line x1="10" y1="16" x2="10.01" y2="16"/></svg>',
        restore: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg>',
        folder: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6.5A2.5 2.5 0 0 1 5.5 4H10l2 2.5h6.5A2.5 2.5 0 0 1 21 9v8.5a2.5 2.5 0 0 1-2.5 2.5h-13A2.5 2.5 0 0 1 3 17.5z"/></svg>',
        folderPlus: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6.5A2.5 2.5 0 0 1 5.5 4H10l2 2.5h6.5A2.5 2.5 0 0 1 21 9v8.5a2.5 2.5 0 0 1-2.5 2.5h-13A2.5 2.5 0 0 1 3 17.5z"/><path d="M12 11v6M9 14h6"/></svg>',
        layers: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M12 2 2 7l10 5 10-5z"/><path d="m2 12 10 5 10-5M2 17l10 5 10-5"/></svg>',
        move: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 7h5l2 2h11v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M13 12h5M16 9l3 3-3 3"/></svg>',
        rename: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>',
        chevronRight: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path data-nb-motion="right" d="m9 18 6-6-6-6"/></svg>',
        archive: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8v12a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V8"/><rect x="2" y="3" width="20" height="5" rx="1"/><path d="M10 12h4"/></svg>',
        unzip: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8v12a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V8"/><rect x="2" y="3" width="20" height="5" rx="1"/><path d="M12 11v7M9 15l3 3 3-3"/></svg>',
        chevronLeft: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path data-nb-motion="left" d="m15 18-6-6 6-6"/></svg>',
    };

    // ============================================================
    // HELPERS
    // ============================================================
    function escapeHtml(str) {
        var div = document.createElement('div');
        div.textContent = str == null ? '' : String(str);
        return div.innerHTML;
    }

    function t(key, params) {
        var s = config.t(key, params);
        if (params && typeof s === 'string') {
            for (var k in params) {
                s = s.replace('{' + k + '}', params[k]);
            }
        }
        return s;
    }

    function clampItemsPerPage(value) {
        var parsed = parseInt(value, 10);
        if (!Number.isFinite(parsed)) return 25;
        return Math.max(10, Math.min(500, parsed));
    }

    function getItemsPerPage() {
        return clampItemsPerPage(config.itemsPerPage);
    }

    function paginationIcon(direction) {
        return direction === 'prev' ? Icons.chevronLeft : Icons.chevronRight;
    }

    function mediaSummaryText(total, from, to) {
        if (total <= 0) return t('lists.summary_empty');
        return t('lists.summary_range', { from: from, to: to, total: total });
    }

    function confirmAction(title, message, onYes) {
        if (typeof config.showConfirm === 'function') {
            config.showConfirm(title, message, onYes);
        } else {
            showFallbackConfirm(title, message, onYes);
        }
    }

    function showFallbackConfirm(title, message, onYes) {
        var overlay = document.createElement('div');
        overlay.className = 'nibbly-dialog-overlay';
        overlay.innerHTML =
            '<div class="nibbly-dialog" role="dialog" aria-modal="true">' +
                '<h3></h3>' +
                '<p></p>' +
                '<div class="nibbly-dialog__actions">' +
                    '<button type="button" class="nibbly-dialog__btn nibbly-dialog__btn--secondary" data-action="cancel">Abbrechen</button>' +
                    '<button type="button" class="nibbly-dialog__btn nibbly-dialog__btn--primary" data-action="confirm">Bestätigen</button>' +
                '</div>' +
            '</div>';
        overlay.querySelector('h3').textContent = title || 'Bestätigen';
        overlay.querySelector('p').textContent = message || '';
        var style = document.createElement('style');
        style.textContent = '.nibbly-dialog-overlay{position:fixed;inset:0;z-index:100000;display:flex;align-items:center;justify-content:center;background:rgba(17,24,39,.55);padding:20px;font-family:var(--nb-font-sans,-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif)}.nibbly-dialog{width:min(420px,100%);background:#fff;border-radius:10px;box-shadow:0 18px 60px rgba(15,23,42,.25);padding:22px}.nibbly-dialog h3{margin:0 0 10px;font-family:inherit;font-size:20px;letter-spacing:normal}.nibbly-dialog p{margin:0 0 18px;color:#374151;line-height:1.45}.nibbly-dialog__actions{display:flex;gap:10px;justify-content:flex-end}.nibbly-dialog__btn{border:1px solid #d1d5db;border-radius:6px;cursor:pointer;font:inherit;padding:9px 14px}.nibbly-dialog__btn--primary{background:#5aa6a6;border-color:#5aa6a6;color:#fff}.nibbly-dialog__btn--secondary{background:#fff;color:#111827}';
        overlay.appendChild(style);
        function close() {
            overlay.remove();
        }
        overlay.addEventListener('click', function(event) {
            var action = event.target && event.target.getAttribute('data-action');
            if (action === 'cancel' || event.target === overlay) close();
            if (action === 'confirm') {
                close();
                onYes();
            }
        });
        document.body.appendChild(overlay);
        overlay.querySelector('[data-action="confirm"]').focus();
    }

    function getActiveUploadType() {
        if (state.activeType && state.activeType !== 'all') return state.activeType;
        return state.allowedTypes[0] || 'image';
    }

    function mediaTypeLabel(type) {
        return t((mediaTypes[type] || mediaTypes.image).labelKey);
    }

    function isImageOnlyPicker() {
        return state.allowedTypes.length === 1 && state.allowedTypes[0] === 'image';
    }

    function normalizeTypes(types) {
        var input = Array.isArray(types) ? types : [types || 'image'];
        var normalized = input.filter(function (type) { return !!mediaTypes[type]; });
        return normalized.length ? normalized : ['image'];
    }

    function isImage(item) { return (item.type || 'image') === 'image'; }
    function isAudio(item) { return item.type === 'audio'; }
    function isVideo(item) { return item.type === 'video'; }
    function isDocument(item) { return item.type === 'document'; }
    function isPdf(item) { return isDocument(item) && item.extension === 'pdf'; }

    function mediaDisplayName(item) {
        return item.basename || item.name || item.path || t('media.file');
    }

    function mediaDownloadUrl(item) {
        var path = item && item.path ? String(item.path) : '';
        if (!path) return '#';
        return path.charAt(0) === '/' ? '..' + path : path;
    }

    function mediaDownloadActionHtml(item) {
        if (!isImage(item)) return '';
        // With a stored original the download hands out the original, not the web version
        if (item.original && item.original.path) {
            var label = t('media.download_original', { size: item.original.size || '' });
            return '<a class="nb-imgmgr-action-btn nb-imgmgr-action-btn--on" data-action="download" href="' + escapeHtml(mediaDownloadUrl(item.original)) + '" download="' + escapeHtml(item.original.name ? item.original.name.split('/').pop() : mediaDisplayName(item)) + '" title="' + escapeHtml(label) + '" aria-label="' + escapeHtml(label) + '">' + Icons.download + '</a>';
        }
        return '<a class="nb-imgmgr-action-btn" data-action="download" href="' + escapeHtml(mediaDownloadUrl(item)) + '" download="' + escapeHtml(mediaDisplayName(item)) + '" title="' + escapeHtml(t('media.download_file')) + '" aria-label="' + escapeHtml(t('media.download_file')) + '">' + Icons.download + '</a>';
    }

    // "Original" when a web version replaced the upload, "large" for a file that is big for a page
    function sizeBadgeHtml(item) {
        if (!item || !isImage(item)) return '';
        if (item.original) {
            // A button: it opens the original's details (view, download, copy path)
            var title = t('media.original_title', { size: item.original.size || '', width: item.original.width || '?', height: item.original.height || '?' });
            return '<button type="button" class="nb-imgmgr-size-badge nb-imgmgr-size-badge--original" data-action="original" title="' + escapeHtml(title) + '" aria-label="' + escapeHtml(title) + '">' + escapeHtml(t('media.original_badge')) + '</button>';
        }
        if (item.large) {
            return '<span class="nb-imgmgr-size-badge nb-imgmgr-size-badge--large" title="' + escapeHtml(t('media.large_title', { size: item.size || '' })) + '">' + escapeHtml(t('media.large_badge')) + '</span>';
        }
        return '';
    }

    function canOpenImageGenerator() {
        try {
            return typeof config.openImageGenerator === 'function'
                && typeof config.canGenerateImages === 'function'
                && config.canGenerateImages() === true;
        } catch (e) {
            return false;
        }
    }

    function mediaNameHtml(item, className) {
        var folder = item.folder || '';
        return '<div class="' + className + '" title="' + escapeHtml(item.name || item.path || '') + '">' +
            '<span class="nb-imgmgr-file-name">' + escapeHtml(mediaDisplayName(item)) + '</span>' + sizeBadgeHtml(item) +
            (folder ? '<span class="nb-imgmgr-folder-name">' + escapeHtml(folder) + '</span>' : '') +
        '</div>';
    }

    // Size, pixel dimensions and date on one line (grid tile and list row)
    function mediaDimensionsText(item) {
        return item && item.width && item.height ? item.width + ' \u00d7 ' + item.height : '';
    }

    function mediaMetaHtml(item, className) {
        var parts = [];
        if (item.size) parts.push(escapeHtml(item.size));
        var dims = mediaDimensionsText(item);
        if (dims) parts.push('<span class="nb-imgmgr-meta-dims">' + escapeHtml(dims) + '</span>');
        if (item.dateFormatted) parts.push(escapeHtml(item.dateFormatted));
        return parts.length ? '<div class="' + className + '">' + parts.join('<span class="nb-imgmgr-meta-sep" aria-hidden="true"> \u00b7 </span>') + '</div>' : '';
    }

    function mediaIcon(item) {
        if (isAudio(item)) return '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 3v10.5A4 4 0 1 0 14 17V7h4V3h-6z"/></svg>';
        if (isVideo(item)) return '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M4 5h12a2 2 0 0 1 2 2v1.2l4-2.2v12l-4-2.2V17a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2z"/></svg>';
        return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M8 13h8M8 17h8M8 9h2"/></svg>';
    }

    function detectTransparency(image) {
        if (!image) return;
        var surface = image.closest('.nb-imgmgr-thumb-btn, .nb-imgmgr-lightbox-stage');
        if (!surface) return;

        var source = (image.currentSrc || image.src || '').split(/[?#]/)[0].toLowerCase();
        if (/\.jpe?g$/.test(source)) {
            surface.classList.remove('nb-imgmgr-has-transparency');
            return;
        }

        try {
            var naturalWidth = image.naturalWidth || 1;
            var naturalHeight = image.naturalHeight || 1;
            var scale = Math.min(1, 256 / Math.max(naturalWidth, naturalHeight));
            var canvas = document.createElement('canvas');
            canvas.width = Math.max(1, Math.round(naturalWidth * scale));
            canvas.height = Math.max(1, Math.round(naturalHeight * scale));
            var context = canvas.getContext('2d', { willReadFrequently: true });
            if (!context) return;
            context.drawImage(image, 0, 0, canvas.width, canvas.height);
            var pixels = context.getImageData(0, 0, canvas.width, canvas.height).data;
            var hasTransparency = false;
            for (var i = 3; i < pixels.length; i += 4) {
                if (pixels[i] < 255) {
                    hasTransparency = true;
                    break;
                }
            }
            surface.classList.toggle('nb-imgmgr-has-transparency', hasTransparency);
        } catch (e) {
            // If a browser cannot inspect the bitmap, keep the neutral default.
            surface.classList.remove('nb-imgmgr-has-transparency');
        }
    }

    // Versioned preview URL: a replaced file keeps its name, so without the
    // modification time the browser would show the cached old image
    function previewSrc(item) {
        var path = item && item.path ? String(item.path) : '';
        if (!path || !item.modified) return path;
        return path + (path.indexOf('?') === -1 ? '?' : '&') + 'v=' + encodeURIComponent(String(item.modified));
    }

    // Grid and list show the smallest responsive size (item.thumb, 640 px WebP) when it exists:
    // a full-size photo per tile made big libraries slow. Preview, download and paths keep the file.
    function thumbSrc(item) {
        if (!item || !item.thumb || state.mode === 'trash') return previewSrc(item);
        if (isDocument(item)) return item.thumb;
        return previewSrc(Object.assign({}, item, { path: item.thumb }));
    }

    // ============================================================
    // MEDIA STATES (includes/media-states.php): flags and properties per file, several at
    // once. The core registers the AI disclosure label (EU AI Act, Art. 50); a site adds
    // its own in includes/site-media-states.php. list-media delivers the registry (mediaStates)
    // and each item's active states (item.states = {id: true | option}).
    // ============================================================
    function statesForType(type) {
        return mediaStates.filter(function (st) { return (st.media || []).indexOf(type || 'image') !== -1; });
    }

    function canHaveStates(item) {
        return !!item && statesForType(item.type).length > 0;
    }

    function itemStates(item) {
        var states = item && item.states && typeof item.states === 'object' && !Array.isArray(item.states) ? item.states : {};
        // Compatibility: entries that only carry aiLabel
        if (!states.ai && item && item.aiLabel) states = Object.assign({}, states, { ai: item.aiLabel });
        return states;
    }

    function aiLabelText(kind) {
        return t(kind === 'modified' ? 'media.ai_modified' : 'media.ai_generated');
    }

    // Short description of an active state: "Label" or "Label: option"
    function stateValueText(st, value) {
        if (st.type === 'choice') {
            var option = st.options && st.options[value];
            return st.label + ': ' + (option ? option.label : value);
        }
        return st.label;
    }

    function stateBadgesHtml(item) {
        var html = '<span class="nb-imgmgr-state-badges">';
        var states = itemStates(item);
        statesForType(item && item.type).forEach(function (st) {
            var value = states[st.id];
            if (!value) return;
            var badge = st.type === 'choice' ? (st.options && st.options[value] ? st.options[value].badge : '') : st.badge;
            if (!badge) return;
            var cls = 'nb-imgmgr-state-badge nb-imgmgr-state-badge--' + escapeHtml(st.id);
            if (st.id === 'ai') cls += ' nb-imgmgr-ai-badge nb-imgmgr-ai-badge--' + escapeHtml(value);
            html += '<span class="' + cls + '" title="' + escapeHtml(stateValueText(st, value)) + '">' + escapeHtml(badge) + '</span>';
        });
        return html + '</span>';
    }

    // Tell the page about label changes, so the inline editor updates labels next to images
    function announceAiLabel(type, name, label) {
        if (!name) return;
        document.dispatchEvent(new CustomEvent('nibbly:ai-label-change', {
            detail: { type: type || 'image', name: name, label: label || '' }
        }));
    }

    function announceStates(type, name, states) {
        if (!name) return;
        document.dispatchEvent(new CustomEvent('nibbly:media-state-change', {
            detail: { type: type || 'image', name: name, states: states || {} }
        }));
    }

    // Local tools when Nibbly runs on this machine (list-media reports localTools): reveal in the file manager,
    // open with the default application, copy the absolute path. Behind their own separator, library mode only.
    function localToolsActionHtml() {
        if (!localTools || state.mode !== 'library') return '';
        var revealLabel = t(localTools.platform === 'mac' ? 'media.local_reveal_mac' : localTools.platform === 'windows' ? 'media.local_reveal_windows' : 'media.local_reveal');
        var html = '<span class="nb-imgmgr-actions__sep" aria-hidden="true"></span>';
        if (localTools.commands) {
            html += '<button type="button" class="nb-imgmgr-action-btn" data-action="local-reveal" title="' + escapeHtml(revealLabel) + '" aria-label="' + escapeHtml(revealLabel) + '">' + Icons.reveal + '</button>' +
                '<button type="button" class="nb-imgmgr-action-btn" data-action="local-open" title="' + escapeHtml(t('media.local_open')) + '" aria-label="' + escapeHtml(t('media.local_open')) + '">' + Icons.external + '</button>';
        }
        html += '<button type="button" class="nb-imgmgr-action-btn" data-action="local-path" title="' + escapeHtml(t('media.local_copy_path')) + '" aria-label="' + escapeHtml(t('media.local_copy_path')) + '">' + Icons.drive + '</button>';
        return html;
    }

    function runLocalTool(item, what) {
        var formData = new FormData();
        formData.append('action', 'local-media');
        formData.append('type', item.type || 'image');
        formData.append('filename', item.name);
        formData.append('do', what);
        formData.append('csrf_token', config.csrfToken);
        fetch(config.apiUrl, { method: 'POST', body: formData })
            .then(function (r) { return r.json(); })
            .then(function (result) {
                var path = result.data && result.data.path ? result.data.path : '';
                if (result.success && what === 'path') copyPath(path);
                else if (!result.success) config.showToast(path ? t('media.local_failed', { path: path }) : (result.message || t('toast.error')), 'error');
            })
            .catch(function () { config.showToast(t('toast.error'), 'error'); });
    }

    // The properties button sets states and sits apart from the action buttons (separator)
    function statesActionHtml(item) {
        if (!canHaveStates(item) || state.mode !== 'library') return '';
        var states = itemStates(item);
        var active = statesForType(item.type).filter(function (st) { return !!states[st.id]; });
        var title = t('media.states') + (active.length ? ': ' + active.map(function (st) { return stateValueText(st, states[st.id]); }).join(', ') : '');
        return '<span class="nb-imgmgr-actions__sep" aria-hidden="true"></span>' +
            '<button type="button" class="nb-imgmgr-action-btn nb-imgmgr-action-btn--states' + (active.length ? ' nb-imgmgr-action-btn--on' : '') + '" data-action="states" aria-haspopup="dialog" title="' + escapeHtml(title) + '" aria-label="' + escapeHtml(title) + '">' + Icons.sliders + '</button>';
    }

    // In a picker the thumbnail toggles the selection (selectOnClick); the lightbox then opens through
    // the zoom button over the thumbnail or the eye in the action row. Elsewhere the thumbnail previews.
    function thumbSelectsOnClick() {
        return state.isPicker && state.mode !== 'trash';
    }

    function pdfPreviewActionHtml(item) {
        if (!isPdf(item)) return '';
        var label = escapeHtml(t(item.thumb ? 'media.pdf_preview_regenerate' : 'media.pdf_preview_create'));
        return '<button type="button" class="nb-imgmgr-action-btn" data-action="pdf-preview" title="' + label + '" aria-label="' + label + '">' + Icons.restore + '</button>';
    }

    async function requestPdfPreview(item) {
        var form = new FormData();
        form.append('action', 'generate-pdf-preview');
        form.append('filename', item.name);
        form.append('csrf_token', config.csrfToken);
        var response = await fetch(config.apiUrl, { method: 'POST', body: form });
        var result = await response.json();
        if (!result.success) throw new Error(result.message || t('media.pdf_preview_failed'));
    }

    async function generatePdfPreviews(items, button) {
        if (!items.length) return;
        if (button) button.disabled = true;
        else setBulkBusy(true);
        var failed = [];
        try {
            if (items.length > 1) config.showToast(t('media.bulk_working'), 'info');
            for (var item of items) {
                try {
                    await requestPdfPreview(item);
                } catch (error) {
                    failed.push(item.name + ': ' + (error.message || t('media.pdf_preview_failed')));
                }
            }
            var done = items.length - failed.length;
            if (done) {
                config.showToast(done === 1 ? t('media.pdf_preview_ready') : t('media.pdf_previews_ready', { count: done }), 'success');
                loadImages();
            }
            if (failed.length) config.showToast(countText('media.bulk_failed', failed.length, { message: failed[0] }), 'error');
        } finally {
            if (button) button.disabled = false;
            else setBulkBusy(false);
        }
    }

    function mediaThumbHtml(item, className, previewAction) {
        var selectOnClick = thumbSelectsOnClick();
        var actionAttr = previewAction && !selectOnClick ? ' data-action="preview"' : '';
        var previewAttr = selectOnClick ? '' : ' data-preview-path="' + escapeHtml(item.path || '') + '" data-preview-name="' + escapeHtml(mediaDisplayName(item)) + '" onclick="window.NbImageManager && NbImageManager.preview(this.dataset.previewPath, this.dataset.previewName); return false;"';
        var label = selectOnClick ? t('image.select') : t('image_preview');
        var cls = className + ' nb-imgmgr-thumb-btn' + (selectOnClick ? ' nb-imgmgr-thumb-btn--select' : '');
        if (isImage(item) || (isDocument(item) && item.thumb)) {
            return '<button type="button" class="' + cls + ' nb-imgmgr-thumb-btn--image"' + actionAttr + previewAttr + ' aria-label="' + escapeHtml(label) + '">' +
                '<span class="nb-imgmgr-thumb-surface"><img src="' + escapeHtml(thumbSrc(item)) + '" alt="" loading="lazy" decoding="async" onload="window.NbImageManager && NbImageManager.detectTransparency(this)"></span>' +
                stateBadgesHtml(item) +
            '</button>';
        }
        return '<button type="button" class="' + cls + ' nb-imgmgr-media-icon nb-imgmgr-media-icon--' + escapeHtml(item.type || 'document') + '"' + actionAttr + previewAttr + ' aria-label="' + escapeHtml(label) + '">' + mediaIcon(item) + '</button>';
    }

    // Zoom button over the thumbnail (appears on hover) — opens the lightbox
    function zoomButtonHtml() {
        return '<button type="button" class="nb-imgmgr-zoom" data-action="preview" title="' + escapeHtml(t('image_preview')) + '" aria-label="' + escapeHtml(t('image_preview')) + '">' + Icons.zoomIn + '</button>';
    }

    // ============================================================
    // MODAL CREATION
    // ============================================================
    function createModal() {
        if (document.getElementById('nb-imgmgr-modal')) return;

        var modal = document.createElement('div');
        modal.id = 'nb-imgmgr-modal';
        modal.className = 'nb-imgmgr-modal';
        modal.innerHTML =
            '<div class="nb-imgmgr-backdrop" aria-hidden="true"></div>' +
            '<div class="nb-imgmgr-dialog" role="dialog" aria-modal="true" aria-labelledby="nb-imgmgr-title">' +
                '<div class="nb-imgmgr-header">' +
                    '<h3 id="nb-imgmgr-title">' + escapeHtml(t('media_manager')) + '</h3>' +
                    '<button type="button" class="nb-imgmgr-close" aria-label="Close">&times;</button>' +
                '</div>' +
                '<div class="nb-imgmgr-toolbar">' +
                    '<span class="nb-imgmgr-formats">' + escapeHtml(t('image.formats_hint')) + '</span>' +
                    '<div class="nb-imgmgr-type-toggle"></div>' +
                    '<div class="nb-imgmgr-mode-toggle">' +
                        '<button type="button" class="nb-imgmgr-mode-btn nb-imgmgr-mode-btn--active" data-mode="library" aria-pressed="true">' + escapeHtml(t('image.library')) + '</button>' +
                        '<button type="button" class="nb-imgmgr-mode-btn" data-mode="trash" aria-pressed="false">' + escapeHtml(t('image.trash')) + '</button>' +
                    '</div>' +
                    '<button type="button" class="nb-imgmgr-btn nb-imgmgr-btn--secondary nb-imgmgr-empty-trash-btn" data-action="empty-trash" hidden>' + escapeHtml(t('image.empty_trash')) + '</button>' +
                    '<span class="nb-imgmgr-spacer"></span>' +
                    '<input type="text" class="nb-imgmgr-search" aria-label="' + escapeHtml(t('image.search')) + '" placeholder="' + escapeHtml(t('image.search')) + '">' +
                    '<div class="nb-imgmgr-view-toggle">' +
                        '<button type="button" class="nb-imgmgr-view-btn nb-imgmgr-view-btn--active" data-view="grid" title="' + escapeHtml(t('image.grid_view')) + '" aria-label="' + escapeHtml(t('image.grid_view')) + '" aria-pressed="true">' + Icons.grid + '</button>' +
                        '<button type="button" class="nb-imgmgr-view-btn" data-view="list" title="' + escapeHtml(t('image.list_view')) + '" aria-label="' + escapeHtml(t('image.list_view')) + '" aria-pressed="false">' + Icons.list + '</button>' +
                    '</div>' +
                '</div>' +
                '<div class="nb-imgmgr-body">' +
                    '<aside class="nb-imgmgr-sidebar" aria-label="' + escapeHtml(t('media.folder')) + '">' +
                        '<div class="nb-imgmgr-sidebar-head">' +
                            '<span class="nb-imgmgr-sidebar-title">' + escapeHtml(t('media.folders')) + '</span>' +
                            '<button type="button" class="nb-imgmgr-action-btn nb-imgmgr-folder-create" title="' + escapeHtml(t('media.folder_create')) + '" aria-label="' + escapeHtml(t('media.folder_create')) + '">' + Icons.folderPlus + '</button>' +
                        '</div>' +
                        '<div class="nb-imgmgr-folder-list" role="listbox" aria-label="' + escapeHtml(t('media.folders')) + '"></div>' +
                    '</aside>' +
                    '<div class="nb-imgmgr-content">' +
                        '<div class="nb-imgmgr-bulkbar" hidden>' +
                            '<label class="nb-imgmgr-bulkbar-page"><input type="checkbox" class="nb-imgmgr-bulk-page"><span>' + escapeHtml(t('media.bulk_select_page')) + '</span></label>' +
                            '<span class="nb-imgmgr-bulkbar-count" aria-live="polite"></span>' +
                            '<button type="button" class="nb-imgmgr-bulkbar-link" data-bulk="all" hidden></button>' +
                            '<button type="button" class="nb-imgmgr-bulkbar-link" data-bulk="none" hidden>' + escapeHtml(t('media.bulk_clear')) + '</button>' +
                            '<span class="nb-imgmgr-spacer"></span>' +
                            '<div class="nb-imgmgr-bulkbar-actions"></div>' +
                        '</div>' +
                        '<div class="nb-imgmgr-pagination nb-imgmgr-pagination--top"></div>' +
                        '<div class="nb-imgmgr-grid" role="list"></div>' +
                        '<div class="nb-imgmgr-list">' +
                            '<div class="nb-imgmgr-list-header">' +
                                '<div class="nb-imgmgr-list-header-col"></div>' +
                                '<div class="nb-imgmgr-list-header-col"></div>' +
                                '<div class="nb-imgmgr-list-header-col sortable" data-sort="name">' + escapeHtml(t('image.col_filename')) + '</div>' +
                                '<div class="nb-imgmgr-list-header-col sortable" data-sort="size">' + escapeHtml(t('image.col_size')) + '</div>' +
                                '<div class="nb-imgmgr-list-header-col sortable" data-sort="date">' + escapeHtml(t('image.col_date')) + '</div>' +
                                '<div class="nb-imgmgr-list-header-col"></div>' +
                            '</div>' +
                            '<div class="nb-imgmgr-list-body"></div>' +
                        '</div>' +
                        '<div class="nb-imgmgr-pagination nb-imgmgr-pagination--bottom"></div>' +
                    '</div>' +
                '</div>' +
                '<div class="nb-imgmgr-dropzone">' +
                    '<button type="button" class="nb-imgmgr-ai-generator-btn" data-action="ai-generator" hidden>' +
                        Icons.ai + '<span>' + escapeHtml(t('ai.image_generator')) + '</span>' +
                    '</button>' +
                    '<div class="nb-imgmgr-dropzone-upload">' +
                        '<span class="nb-imgmgr-dropzone-text">' + escapeHtml(t('image.drop_files')) + '</span>' +
                        '<span class="nb-imgmgr-dropzone-or">' + escapeHtml(t('image.or')) + '</span>' +
                        '<select class="nb-imgmgr-upload-type"></select>' +
                        '<label class="nb-imgmgr-upload-btn">' +
                            Icons.upload + ' <span>' + escapeHtml(t('image.upload')) + '</span>' +
                            '<input type="file" class="nb-imgmgr-upload-input" accept=".jpg,.jpeg,.png,.webp" multiple>' +
                        '</label>' +
                        '<label class="nb-imgmgr-upload-btn nb-imgmgr-unzip-btn" title="' + escapeHtml(t('media.unzip_title')) + '">' +
                            Icons.unzip + ' <span>' + escapeHtml(t('media.unzip')) + '</span>' +
                            '<input type="file" class="nb-imgmgr-upload-input nb-imgmgr-unzip-input" accept=".zip,application/zip">' +
                        '</label>' +
                    '</div>' +
                '</div>' +
                '<div class="nb-imgmgr-footer">' +
                    '<div class="nb-imgmgr-selection-info"></div>' +
                    '<div class="nb-imgmgr-footer-actions">' +
                        '<button type="button" class="nb-imgmgr-btn nb-imgmgr-btn--secondary" data-action="cancel">' + escapeHtml(t('close')) + '</button>' +
                        '<button type="button" class="nb-imgmgr-btn nb-imgmgr-btn--primary" data-action="confirm" disabled>' + escapeHtml(t('image.select')) + '</button>' +
                    '</div>' +
                '</div>' +
            '</div>';

        document.body.appendChild(modal);

        // Event wiring
        modal.querySelector('.nb-imgmgr-backdrop').addEventListener('click', close);
        modal.querySelector('.nb-imgmgr-close').addEventListener('click', close);
        modal.querySelector('[data-action="cancel"]').addEventListener('click', close);
        modal.querySelector('[data-action="confirm"]').addEventListener('click', confirmSelection);
        modal.querySelector('[data-action="empty-trash"]').addEventListener('click', emptyImageTrash);

        modal.querySelector('.nb-imgmgr-upload-input:not(.nb-imgmgr-unzip-input)').addEventListener('change', handleUpload);
        modal.querySelector('.nb-imgmgr-unzip-input').addEventListener('change', function (e) {
            var file = e.target.files && e.target.files[0];
            e.target.value = '';
            if (file) openUnzipDialog(file);
        });
        var bulkbar = modal.querySelector('.nb-imgmgr-bulkbar');
        bulkbar.querySelector('.nb-imgmgr-bulk-page').addEventListener('change', function (e) {
            setBulkItems(currentPageItems(), e.target.checked);
        });
        bulkbar.addEventListener('click', function (e) {
            var btn = e.target.closest('button[data-bulk]');
            if (!btn || btn.disabled) return;
            var what = btn.dataset.bulk;
            if (what === 'all') setBulkItems(state.filtered, true);
            else if (what === 'none') clearBulk();
            else runBulkAction(what);
        });
        modal.querySelector('.nb-imgmgr-ai-generator-btn').addEventListener('click', function () {
            if (!canOpenImageGenerator()) return;
            config.openImageGenerator('', 'auto');
        });
        modal.addEventListener('click', function (e) {
            var pageBtn = e.target.closest && e.target.closest('.nb-imgmgr-pagination-btn[data-page]');
            if (pageBtn && modal.contains(pageBtn)) {
                e.preventDefault();
                setMediaPage(pageBtn.dataset.page);
                return;
            }
            var thumb = e.target.closest && e.target.closest('.nb-imgmgr-thumb-btn');
            if (!thumb || !modal.contains(thumb)) return;
            var itemEl = thumb.closest('.nb-imgmgr-item, .nb-imgmgr-row');
            var path = itemEl ? itemEl.dataset.path : '';
            var image = state.data.find(function (entry) { return entry.path === path; });
            if (!image) return;
            e.preventDefault();
            e.stopPropagation();
            // picker: the thumbnail toggles the selection, the zoom button opens the lightbox;
            // in the library the same holds while files are selected for a batch action
            if (thumbSelectsOnClick()) toggleSelection(image.path);
            else if (bulkSelecting()) toggleBulk(image, e.shiftKey);
            else openLightbox(image);
        }, true);
        modal.querySelector('.nb-imgmgr-folder-create').addEventListener('click', createMediaFolder);
        var folderListEl = modal.querySelector('.nb-imgmgr-folder-list');
        folderListEl.addEventListener('click', function(e) {
            var entry = e.target.closest('.nb-imgmgr-folder-item');
            if (!entry || !modal.contains(entry)) return;
            var toggleBtn = e.target.closest('.nb-imgmgr-folder-item-toggle');
            if (toggleBtn && toggleBtn.tagName === 'BUTTON') {
                e.stopPropagation();
                var toggled = entry.getAttribute('data-folder') || '';
                if (state.expandedFolders[toggled]) delete state.expandedFolders[toggled];
                else state.expandedFolders[toggled] = true;
                updateFolderUI();
                return;
            }
            var deleteBtn = e.target.closest('.nb-imgmgr-folder-item-delete');
            if (deleteBtn) {
                e.stopPropagation();
                deleteMediaFolder(entry.getAttribute('data-folder') || '');
                return;
            }
            // Root folder uses an empty-string value, which is falsy — read the
            // attribute directly so "Main folder" is not coerced to "all".
            state.folderFilter = entry.getAttribute('data-folder') || '';
            if (state.folderFilter && state.folderFilter !== 'all') state.expandedFolders[state.folderFilter] = true;
            state.page = 1;
            resetBulk();
            filterAndRender();
            updateFolderUI();
        });
        folderListEl.addEventListener('keydown', function(e) {
            if (e.key !== 'Enter' && e.key !== ' ') return;
            var entry = e.target.closest('.nb-imgmgr-folder-item');
            if (!entry) return;
            e.preventDefault();
            state.folderFilter = entry.getAttribute('data-folder') || '';
            if (state.folderFilter && state.folderFilter !== 'all') state.expandedFolders[state.folderFilter] = true;
            state.page = 1;
            resetBulk();
            filterAndRender();
            updateFolderUI();
        });

        var dropzone = modal.querySelector('.nb-imgmgr-dropzone');
        ['dragenter', 'dragover'].forEach(function (evt) {
            dropzone.addEventListener(evt, function (e) {
                e.preventDefault();
                e.stopPropagation();
                dropzone.classList.add('nb-imgmgr-dropzone--active');
            });
        });
        ['dragleave', 'drop'].forEach(function (evt) {
            dropzone.addEventListener(evt, function (e) {
                e.preventDefault();
                e.stopPropagation();
                dropzone.classList.remove('nb-imgmgr-dropzone--active');
            });
        });
        dropzone.addEventListener('drop', function (e) {
            var files = e.dataTransfer && e.dataTransfer.files;
            uploadFiles(files);
        });

        modal.querySelector('.nb-imgmgr-search').addEventListener('input', function (e) {
            state.search = e.target.value.toLowerCase().trim();
            state.page = 1;
            resetBulk();
            filterAndRender();
        });

        modal.querySelectorAll('.nb-imgmgr-view-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                switchView(btn.dataset.view);
            });
        });

        modal.querySelectorAll('.nb-imgmgr-mode-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                switchMode(btn.dataset.mode);
            });
        });

        modal.querySelector('.nb-imgmgr-upload-type').addEventListener('change', function (e) {
            state.activeType = e.target.value;
            state.page = 1;
            resetBulk();
            updateTypeUI();
            loadImages();
        });

        modal.querySelectorAll('.nb-imgmgr-list-header-col.sortable').forEach(function (col) {
            col.addEventListener('click', function () {
                sort(col.dataset.sort);
            });
        });

        // ESC key closes the top-most dialog (replace first, then manager itself).
        // Uses capture phase to intercept before any outer modal's keydown handler runs.
        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') return;
            var replaceDialog = document.getElementById('nb-imgmgr-replace');
            var moveDialog = document.getElementById('nb-imgmgr-move');
            var renameDialog = document.getElementById('nb-imgmgr-rename');
            var statesPanel = document.getElementById('nb-imgmgr-states');
            var lightbox = document.getElementById('nb-imgmgr-lightbox');
            var bulkMoveDialog = document.getElementById('nb-imgmgr-bulk-move');
            var unzipDialog = document.getElementById('nb-imgmgr-unzip');
            if (unzipDialog && unzipDialog.classList.contains('active')) {
                e.stopPropagation();
                e.preventDefault();
                closeUnzipDialog();
            } else if (bulkMoveDialog && bulkMoveDialog.classList.contains('active')) {
                e.stopPropagation();
                e.preventDefault();
                closeBulkMoveDialog();
            } else if (replaceDialog && replaceDialog.classList.contains('active')) {
                e.stopPropagation();
                e.preventDefault();
                closeReplaceDialog();
            } else if (moveDialog && moveDialog.classList.contains('active')) {
                e.stopPropagation();
                e.preventDefault();
                closeMoveDialog();
            } else if (renameDialog && renameDialog.classList.contains('active')) {
                e.stopPropagation();
                e.preventDefault();
                closeRenameDialog();
            } else if (statesPanel) {
                e.stopPropagation();
                e.preventDefault();
                closeStatesPanel(true);
            } else if (lightbox && lightbox.classList.contains('active')) {
                e.stopPropagation();
                e.preventDefault();
                closeLightbox();
            } else if (modal.classList.contains('active') && bulkSelecting()) {
                // The first Escape clears the batch selection, the next one closes
                e.stopPropagation();
                e.preventDefault();
                clearBulk();
            } else if (modal.classList.contains('active')) {
                e.stopPropagation();
                e.preventDefault();
                close();
            }
        }, true); // capture phase

        createLightbox();
        createReplaceDialog();
        createMoveDialog();
        createRenameDialog();
    }

    // ============================================================
    // OPEN / CLOSE
    // ============================================================
    function open(callback, currentPath, options) {
        options = options || {};
        createModal();
        var modal = document.getElementById('nb-imgmgr-modal');
        if (modal.parentElement !== document.body) {
            document.body.appendChild(modal);
        }
        modal.classList.remove('nb-imgmgr-modal--embedded');
        state.callback = typeof callback === 'function' ? callback : null;
        state.isPicker = typeof callback === 'function';
        state.multiplePicker = !!options.multiple;
        state.allowedTypes = normalizeTypes(options.types || (state.isPicker ? ['image'] : ['image', 'audio', 'video', 'document']));
        state.activeType = options.type && state.allowedTypes.indexOf(options.type) !== -1
            ? options.type
            : (state.allowedTypes.length > 1 && !state.isPicker ? 'all' : state.allowedTypes[0]);
        state.selectedPaths = state.multiplePicker && Array.isArray(currentPath)
            ? currentPath.map(normalizeImagePath).filter(Boolean)
            : [];
        state.selectedPath = state.multiplePicker ? null : normalizeImagePath(currentPath);
        state.revealSelection = !!(state.selectedPath || state.selectedPaths.length);
        state.bulk = {};
        state.bulkAnchor = null;
        state.search = '';
        state.mode = 'library';
        state.folderFilter = 'all';
        state.page = 1;

        modal.querySelector('.nb-imgmgr-search').value = '';
        renderTypeControls();
        updateModeUI();
        updateTypeUI();

        loadImages();
        updateSelectionUI();

        modal.classList.add('active');
        document.body.style.overflow = 'hidden';
        previousFocus = document.activeElement;
        setTimeout(function () {
            var search = modal.querySelector('.nb-imgmgr-search');
            if (search) search.focus();
        }, 0);
    }

    function mount(container, options) {
        if (!container) return;
        options = options || {};
        createModal();
        var modal = document.getElementById('nb-imgmgr-modal');
        if (modal.parentElement !== container) {
            container.appendChild(modal);
        }
        modal.classList.add('nb-imgmgr-modal--embedded');

        state.callback = null;
        state.multiplePicker = false;
        state.isPicker = false;
        state.allowedTypes = normalizeTypes(options.types || ['image', 'audio', 'video', 'document']);
        state.activeType = options.type && state.allowedTypes.indexOf(options.type) !== -1
            ? options.type
            : (state.allowedTypes.length > 1 ? 'all' : state.allowedTypes[0]);
        state.selectedPath = null;
        state.bulk = {};
        state.bulkAnchor = null;
        state.search = '';
        state.mode = 'library';
        state.folderFilter = 'all';
        state.page = 1;

        modal.querySelector('.nb-imgmgr-search').value = '';
        renderTypeControls();
        updateModeUI();
        updateTypeUI();

        loadImages();
        updateSelectionUI();

        modal.classList.add('active');
    }

    function normalizeImagePath(path) {
        if (!path) return null;
        path = String(path).trim();
        if (!path) return null;
        // Strip leading "../" segments and ensure leading "/" so we match state.data paths.
        path = path.replace(/^(\.\.\/)+/, '/');
        if (path.charAt(0) !== '/') path = '/' + path;
        return path;
    }

    function close() {
        var modal = document.getElementById('nb-imgmgr-modal');
        closeStatesPanel(false);
        if (modal) modal.classList.remove('active');
        document.body.style.overflow = '';
        state.callback = null;
        if (previousFocus && document.contains(previousFocus)) previousFocus.focus();
        previousFocus = null;
    }

    function confirmSelection() {
        if (typeof state.callback === 'function') {
            if (state.multiplePicker && state.selectedPaths.length) {
                state.callback(state.selectedPaths.slice());
            } else if (state.selectedPath) {
                state.callback(state.selectedPath);
            }
        }
        close();
    }

    function renderTypeControls() {
        var modal = document.getElementById('nb-imgmgr-modal');
        if (!modal) return;

        var typeToggle = modal.querySelector('.nb-imgmgr-type-toggle');
        var uploadType = modal.querySelector('.nb-imgmgr-upload-type');
        var types = state.allowedTypes.slice();

        typeToggle.innerHTML = '';
        if (types.length > 1 && !state.isPicker) {
            var allBtn = document.createElement('button');
            allBtn.type = 'button';
            allBtn.className = 'nb-imgmgr-type-btn';
            allBtn.dataset.type = 'all';
            allBtn.textContent = t('media.type_all');
            typeToggle.appendChild(allBtn);
        }

        types.forEach(function (type) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'nb-imgmgr-type-btn';
            btn.dataset.type = type;
            btn.textContent = mediaTypeLabel(type);
            typeToggle.appendChild(btn);
        });

        typeToggle.querySelectorAll('.nb-imgmgr-type-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                state.activeType = btn.dataset.type;
                state.page = 1;
                resetBulk();
                updateTypeUI();
                loadImages();
            });
        });

        uploadType.innerHTML = '';
        types.forEach(function (type) {
            var option = document.createElement('option');
            option.value = type;
            option.textContent = mediaTypeLabel(type);
            uploadType.appendChild(option);
        });
    }

    function updateTypeUI() {
        var modal = document.getElementById('nb-imgmgr-modal');
        if (!modal) return;

        var uploadType = modal.querySelector('.nb-imgmgr-upload-type');
        var uploadInput = modal.querySelector('.nb-imgmgr-upload-input');
        var uploadLabel = modal.querySelector('.nb-imgmgr-upload-btn span');
        var confirmBtn = modal.querySelector('[data-action="confirm"]');
        var formats = modal.querySelector('.nb-imgmgr-formats');
        var uploadTypeValue = getActiveUploadType();
        var typeConfig = mediaTypes[uploadTypeValue] || mediaTypes.image;

        modal.querySelectorAll('.nb-imgmgr-type-btn').forEach(function (btn) {
            btn.classList.toggle('nb-imgmgr-type-btn--active', btn.dataset.type === state.activeType);
        });

        uploadType.hidden = state.allowedTypes.length <= 1;
        uploadType.value = uploadTypeValue;
        uploadInput.accept = typeConfig.accept;
        uploadLabel.textContent = t(typeConfig.uploadLabelKey);
        if (confirmBtn) {
            confirmBtn.textContent = t(uploadTypeValue === 'image' ? 'image.select' : (uploadTypeValue === 'audio' ? 'audio.select' : 'media.select_file'));
        }
        formats.textContent = t(typeConfig.formatsKey);
        updateLimitHint();
        var title = modal.querySelector('.nb-imgmgr-header h3');
        if (title) title.textContent = t(isImageOnlyPicker() ? 'image_manager' : 'media_manager');
        updateGeneratorButton();
        updateFolderUI();
    }

    function megabytes(bytes) {
        var mb = bytes / 1048576;
        return mb >= 1 && Math.abs(mb - Math.round(mb)) < 0.05 ? String(Math.round(mb)) : String(Math.round(mb * 10) / 10);
    }

    // "37 KB" below a megabyte, "1.4 MB" above
    function fileSize(bytes) {
        return bytes < 1048576 ? Math.max(1, Math.round(bytes / 1024)) + ' KB' : megabytes(bytes) + ' MB';
    }

    // The limit that applies to the chosen type: Nibbly's, or the server's when that is lower
    function effectiveLimit(type) {
        var typeConfig = mediaTypes[type] || mediaTypes.image;
        var serverMax = uploadLimits && uploadLimits.serverMaxBytes ? uploadLimits.serverMaxBytes : null;
        return { max: typeConfig.maxSize, serverMax: serverMax, serverBound: serverMax !== null && serverMax < typeConfig.maxSize };
    }

    function updateLimitHint() {
        var modal = document.getElementById('nb-imgmgr-modal');
        if (!modal) return;
        var formats = modal.querySelector('.nb-imgmgr-formats');
        if (!formats) return;
        var type = getActiveUploadType();
        var limit = effectiveLimit(type);
        var text = t((mediaTypes[type] || mediaTypes.image).formatsKey) + ' · ' + t('media.upload_limit', { max: megabytes(limit.serverBound ? limit.serverMax : limit.max) });
        if (limit.serverBound) text += ' (' + t('media.server_limit', { max: megabytes(limit.serverMax) }) + ')';
        formats.textContent = text;
        formats.classList.toggle('nb-imgmgr-formats--server-bound', limit.serverBound);
    }

    function updateGeneratorButton() {
        var modal = document.getElementById('nb-imgmgr-modal');
        if (!modal) return;
        var button = modal.querySelector('.nb-imgmgr-ai-generator-btn');
        var dropzone = modal.querySelector('.nb-imgmgr-dropzone');
        if (!button || !dropzone) return;
        var visible = !state.isPicker && state.mode !== 'trash' && getActiveUploadType() === 'image' && canOpenImageGenerator();
        button.hidden = !visible;
        dropzone.classList.toggle('nb-imgmgr-dropzone--with-ai', visible);
    }

    // Folders are paths ("2000", "2000/10"); a folder includes its subfolders
    function folderContains(folderValue, itemFolder) {
        itemFolder = itemFolder || '';
        if (folderValue === '') return itemFolder === '';
        return itemFolder === folderValue || itemFolder.indexOf(folderValue + '/') === 0;
    }

    function folderItemCount(folderValue) {
        return state.data.reduce(function(total, item) {
            return total + (folderContains(folderValue, item.folder) ? 1 : 0);
        }, 0);
    }

    function folderParent(folderValue) {
        var pos = folderValue.lastIndexOf('/');
        return pos === -1 ? '' : folderValue.slice(0, pos);
    }

    function folderHasChildren(folderValue) {
        return state.folders.some(function (other) { return other.indexOf(folderValue + '/') === 0; });
    }

    // Open every ancestor so the selected folder is visible in the tree
    function expandFolderAncestors(folderValue) {
        var parent = folderParent(folderValue || '');
        while (parent) {
            state.expandedFolders[parent] = true;
            parent = folderParent(parent);
        }
    }

    function updateFolderUI() {
        var modal = document.getElementById('nb-imgmgr-modal');
        if (!modal) return;
        var sidebar = modal.querySelector('.nb-imgmgr-sidebar');
        var list = modal.querySelector('.nb-imgmgr-folder-list');
        if (!sidebar || !list) return;

        // The folder sidebar is a library-only concept; hide it in trash mode.
        var isLibrary = state.mode === 'library';
        sidebar.hidden = !isLibrary;
        if (!isLibrary) return;

        var current = state.folderFilter || 'all';
        if (current !== 'all' && current !== '' && state.folders.indexOf(current) === -1) {
            current = 'all';
            state.folderFilter = current;
        }
        if (current !== 'all') expandFolderAncestors(current);

        var entries = [
            { value: 'all', label: t('media.folder_all'), icon: Icons.layers || Icons.folder, deletable: false, depth: 0 },
            { value: '', label: t('media.folder_root'), icon: Icons.folder, deletable: false, depth: 0 }
        ].concat(state.folders.filter(function(folder) {
            // A subfolder shows only while all of its ancestors are expanded
            var parent = folderParent(folder);
            while (parent) {
                if (!state.expandedFolders[parent]) return false;
                parent = folderParent(parent);
            }
            return true;
        }).map(function(folder) {
            var depth = folder.split('/').length - 1;
            return {
                value: folder,
                label: depth ? folder.slice(folder.lastIndexOf('/') + 1) : folder,
                icon: Icons.folder,
                deletable: true,
                depth: depth,
                hasChildren: folderHasChildren(folder)
            };
        }));

        list.innerHTML = entries.map(function(entry) {
            var active = entry.value === current;
            var count = entry.value === 'all' ? state.data.length : folderItemCount(entry.value);
            var expanded = !!state.expandedFolders[entry.value];
            var toggle = entry.hasChildren
                ? '<button type="button" class="nb-imgmgr-folder-item-toggle" aria-expanded="' + (expanded ? 'true' : 'false') + '" title="' + escapeHtml(t(expanded ? 'media.folder_collapse' : 'media.folder_expand')) + '" aria-label="' + escapeHtml(t(expanded ? 'media.folder_collapse' : 'media.folder_expand')) + '">' + Icons.chevronRight + '</button>'
                : '<span class="nb-imgmgr-folder-item-toggle nb-imgmgr-folder-item-toggle--empty"></span>';
            return '<div class="nb-imgmgr-folder-item' + (active ? ' is-active' : '') + (expanded ? ' is-expanded' : '') + '"' +
                ' role="option" tabindex="0" aria-selected="' + (active ? 'true' : 'false') + '"' +
                ' style="--nb-folder-depth:' + entry.depth + '"' +
                ' data-folder="' + escapeHtml(entry.value) + '" title="' + escapeHtml(entry.value || entry.label) + '">' +
                (entry.depth || entry.hasChildren ? toggle : '') +
                '<span class="nb-imgmgr-folder-item-icon">' + (entry.icon || '') + '</span>' +
                '<span class="nb-imgmgr-folder-item-label">' + escapeHtml(entry.label) + '</span>' +
                '<span class="nb-imgmgr-folder-item-count">' + count + '</span>' +
                (entry.deletable
                    ? '<button type="button" class="nb-imgmgr-folder-item-delete" title="' + escapeHtml(t('media.folder_delete')) + '" aria-label="' + escapeHtml(t('media.folder_delete')) + '">' + Icons.delete + '</button>'
                    : '') +
                '</div>';
        }).join('');
    }

    // ============================================================
    // LOAD / RENDER
    // ============================================================
    function loadImages() {
        var modal = document.getElementById('nb-imgmgr-modal');
        var gridEl = modal.querySelector('.nb-imgmgr-grid');
        var listBody = modal.querySelector('.nb-imgmgr-list-body');
        var typeParam = state.activeType === 'all' ? state.allowedTypes.join(',') : state.activeType;
        var url = config.apiUrl + '?action=list-media&type=' + encodeURIComponent(typeParam) + '&trash=' + (state.mode === 'trash' ? '1' : '0') + '&_=' + Date.now();

        gridEl.innerHTML = '<p class="nb-imgmgr-loading">' + escapeHtml(t('image.loading')) + '</p>';
        listBody.innerHTML = '';

        fetch(url)
            .then(function (r) { return r.json(); })
            .then(function (result) {
                var items = result.success && result.data
                    ? (Array.isArray(result.data) ? result.data : (result.data.items || []))
                    : [];
                state.folders = result.success && result.data && Array.isArray(result.data.folders) ? result.data.folders : [];
                if (result.success && result.data && result.data.limits) {
                    uploadLimits = result.data.limits;
                    if (uploadLimits.imageMaxBytes) mediaTypes.image.maxSize = uploadLimits.imageMaxBytes;
                }
                if (result.success && result.data && Array.isArray(result.data.types)) {
                    result.data.types.forEach(function (typeInfo) {
                        if (mediaTypes[typeInfo.type] && typeInfo.maxSize) mediaTypes[typeInfo.type].maxSize = typeInfo.maxSize;
                    });
                }
                if (result.success && result.data && Array.isArray(result.data.states)) mediaStates = result.data.states;
                if (result.success && result.data && typeof result.data.zip === 'boolean') zipAvailable = result.data.zip;
                updateZipUI();
                localTools = result.success && result.data && result.data.localTools && typeof result.data.localTools === 'object' ? result.data.localTools : null;
                updateLimitHint();
                if (items.length > 0) {
                    state.data = items.map(function (img) {
                        return Object.assign({}, img, {
                            type: img.type || 'image',
                            folder: img.folder || '',
                            basename: img.basename || img.name || '',
                            thumb: img.thumb ? new URL(img.thumb, new URL(config.apiUrl, document.baseURI)).href : '',
                            path: img.path.indexOf('api.php?') === 0 ? img.path : img.path.replace(/^\.\.\//, '/')
                        });
                    });
                    remapBulk();
                    updateFolderUI();
                    updateSortHeaderClasses();
                    applySortOrder();
                    filterAndRender();
                    if (state.revealSelection) revealSelection();
                } else {
                    state.data = [];
                    state.filtered = [];
                    state.page = 1;
                    remapBulk();
                    updateBulkUI();
                    updateFolderUI();
                    renderPagination();
                    var emptyKey = state.mode === 'trash' ? (isImageOnlyPicker() ? 'image.trash_empty' : 'media.trash_empty') : 'media.no_files';
                    var empty = '<p class="nb-imgmgr-empty">' + escapeHtml(t(emptyKey)) + '</p>';
                    gridEl.innerHTML = empty;
                    listBody.innerHTML = empty;
                }
            })
            .catch(function (err) {
                gridEl.innerHTML = '<p class="nb-imgmgr-error">' + escapeHtml(err.message) + '</p>';
            });
    }

    function updateSortHeaderClasses() {
        var modal = document.getElementById('nb-imgmgr-modal');
        if (!modal) return;
        modal.querySelectorAll('.nb-imgmgr-list-header-col.sortable').forEach(function (col) {
            col.classList.remove('sorted-asc', 'sorted-desc');
            if (col.dataset.sort === state.sort.field) {
                col.classList.add(state.sort.dir === 'asc' ? 'sorted-asc' : 'sorted-desc');
            }
        });
    }

    function applySortOrder() {
        state.data.sort(function (a, b) {
            var va, vb;
            switch (state.sort.field) {
                case 'name': va = (a.name || '').toLowerCase(); vb = (b.name || '').toLowerCase(); break;
                case 'size': va = a.sizeBytes || 0; vb = b.sizeBytes || 0; break;
                case 'date': va = a.modified || 0; vb = b.modified || 0; break;
                default: return 0;
            }
            if (va < vb) return state.sort.dir === 'asc' ? -1 : 1;
            if (va > vb) return state.sort.dir === 'asc' ? 1 : -1;
            return 0;
        });
    }

    function filterAndRender() {
        closeStatesPanel(false);
        state.filtered = state.data.filter(function (img) {
            var folder = img.folder || '';
            var matchesFolder = state.folderFilter === 'all' || folderContains(state.folderFilter, folder);
            var matchesSearch = !state.search || ((img.name || '') + ' ' + (img.basename || '') + ' ' + folder).toLowerCase().indexOf(state.search) !== -1;
            return matchesFolder && matchesSearch;
        });
        var pageSize = getItemsPerPage();
        var pages = Math.max(1, Math.ceil(state.filtered.length / pageSize));
        state.page = Math.max(1, Math.min(state.page || 1, pages));
        render();
    }

    // Picker opened with the current file: show the page that holds it and scroll it into view (once per open)
    function revealSelection() {
        state.revealSelection = false;
        var path = state.multiplePicker ? state.selectedPaths[0] : state.selectedPath;
        var index = path ? state.filtered.findIndex(function (entry) { return entry.path === path; }) : -1;
        if (index === -1) return;
        var page = Math.floor(index / getItemsPerPage()) + 1;
        if (page !== state.page) {
            state.page = page;
            render();
        }
        var modal = document.getElementById('nb-imgmgr-modal');
        var selected = modal && modal.querySelector('.nb-imgmgr-item.selected, .nb-imgmgr-row.selected');
        if (selected) selected.scrollIntoView({ block: 'nearest' });
    }

    function render() {
        renderPagination();
        if (state.view === 'grid') renderGrid();
        else renderList();
        updateBulkUI();
    }

    function currentPageItems() {
        var pageSize = getItemsPerPage();
        var current = Math.max(1, state.page || 1);
        var start = (current - 1) * pageSize;
        return state.filtered.slice(start, start + pageSize);
    }

    function renderPagination() {
        var modal = document.getElementById('nb-imgmgr-modal');
        if (!modal) return;
        var pageSize = getItemsPerPage();
        var total = state.filtered.length;
        var pageCount = Math.max(1, Math.ceil(total / pageSize));
        var current = Math.max(1, Math.min(state.page || 1, pageCount));
        state.page = current;
        var from = total === 0 ? 0 : ((current - 1) * pageSize) + 1;
        var to = Math.min(total, current * pageSize);
        var summary = mediaSummaryText(total, from, to);
        var showPager = total > pageSize;
        var html = '<div class="nb-imgmgr-pagination-inner">' +
            '<span class="nb-imgmgr-pagination-summary">' + escapeHtml(summary) + '</span>';

        if (showPager) {
            var nav = [];
            var addPage = function(page) {
                nav.push('<button type="button" class="nb-imgmgr-pagination-btn' + (page === current ? ' is-active' : '') + '" data-page="' + page + '" aria-current="' + (page === current ? 'page' : 'false') + '">' + page + '</button>');
            };
            nav.push('<button type="button" class="nb-imgmgr-pagination-btn nb-imgmgr-pagination-btn--arrow" data-page="' + Math.max(1, current - 1) + '" aria-label="' + escapeHtml(t('lists.previous_page')) + '"' + (current === 1 ? ' disabled' : '') + '>' + paginationIcon('prev') + '</button>');
            addPage(1);
            if (current > 3) nav.push('<span class="nb-imgmgr-pagination-ellipsis">...</span>');
            for (var page = Math.max(2, current - 1); page <= Math.min(pageCount - 1, current + 1); page += 1) {
                addPage(page);
            }
            if (current < pageCount - 2) nav.push('<span class="nb-imgmgr-pagination-ellipsis">...</span>');
            if (pageCount > 1) addPage(pageCount);
            nav.push('<button type="button" class="nb-imgmgr-pagination-btn nb-imgmgr-pagination-btn--arrow" data-page="' + Math.min(pageCount, current + 1) + '" aria-label="' + escapeHtml(t('lists.next_page')) + '"' + (current === pageCount ? ' disabled' : '') + '>' + paginationIcon('next') + '</button>');
            html += '<nav class="nb-imgmgr-pagination-nav" aria-label="' + escapeHtml(t('lists.pagination')) + '">' + nav.join('') + '</nav>';
        }

        html += '</div>';
        modal.querySelectorAll('.nb-imgmgr-pagination').forEach(function (footer) {
            var isTop = footer.classList.contains('nb-imgmgr-pagination--top');
            footer.hidden = isTop && !showPager;
            footer.innerHTML = isTop && !showPager ? '' : html;
        });
    }

    function setMediaPage(page) {
        var pageSize = getItemsPerPage();
        var pages = Math.max(1, Math.ceil(state.filtered.length / pageSize));
        state.page = Math.max(1, Math.min(parseInt(page, 10) || 1, pages));
        render();
    }

    function renderGrid() {
        var modal = document.getElementById('nb-imgmgr-modal');
        var gridEl = modal.querySelector('.nb-imgmgr-grid');

        if (state.filtered.length === 0) {
            var msg = state.search
                ? t('image.no_search_results', { term: state.search })
                : t('media.no_files');
            gridEl.innerHTML = '<p class="nb-imgmgr-empty">' + escapeHtml(msg) + '</p>';
            return;
        }

        gridEl.innerHTML = '';
        currentPageItems().forEach(function (image) {
            var item = document.createElement('div');
            var isSelected = state.isPicker && isSelectedPath(image.path);
            item.className = 'nb-imgmgr-item' + (isSelected ? ' selected' : '');
            item.dataset.path = image.path;
            item.setAttribute('role', 'listitem');
            item.setAttribute('aria-label', image.name || image.path || t('media.file'));
            item.innerHTML = state.mode === 'trash'
                ? mediaThumbHtml(image, 'nb-imgmgr-thumb', true) + zoomButtonHtml() +
                mediaNameHtml(image, 'nb-imgmgr-name') +
                mediaMetaHtml(image, 'nb-imgmgr-meta') +
                '<div class="nb-imgmgr-actions">' +
                    '<button type="button" class="nb-imgmgr-action-btn" data-action="restore" title="' + escapeHtml(t('image.restore')) + '" aria-label="' + escapeHtml(t('image.restore')) + '">' + Icons.restore + '</button>' +
                    '<button type="button" class="nb-imgmgr-action-btn nb-imgmgr-action-btn--danger" data-action="delete-permanent" title="' + escapeHtml(t('image.delete_permanently')) + '" aria-label="' + escapeHtml(t('image.delete_permanently')) + '">' + Icons.delete + '</button>' +
                '</div>'
                :
                mediaThumbHtml(image, 'nb-imgmgr-thumb', true) + zoomButtonHtml() +
                mediaNameHtml(image, 'nb-imgmgr-name') +
                mediaMetaHtml(image, 'nb-imgmgr-meta') +
                '<div class="nb-imgmgr-actions">' +
                    mediaDownloadActionHtml(image) +
                    '<button type="button" class="nb-imgmgr-action-btn" data-action="copy" title="' + escapeHtml(t('image.copy_path')) + '" aria-label="' + escapeHtml(t('image.copy_path')) + '">' + Icons.copy + '</button>' +
                    '<button type="button" class="nb-imgmgr-action-btn" data-action="move" title="' + escapeHtml(t('media.move_file')) + '" aria-label="' + escapeHtml(t('media.move_file')) + '">' + Icons.move + '</button>' +
                    '<button type="button" class="nb-imgmgr-action-btn" data-action="rename" title="' + escapeHtml(t('media.rename_file')) + '" aria-label="' + escapeHtml(t('media.rename_file')) + '">' + Icons.rename + '</button>' +
                    (isImage(image) ? '<button type="button" class="nb-imgmgr-action-btn" data-action="replace" title="' + escapeHtml(t('image.replace')) + '" aria-label="' + escapeHtml(t('image.replace')) + '">' + Icons.replace + '</button>' : '') +
                    pdfPreviewActionHtml(image) +
                    statesActionHtml(image) +
                    localToolsActionHtml() +
                    '<button type="button" class="nb-imgmgr-action-btn nb-imgmgr-action-btn--danger" data-action="delete" title="' + escapeHtml(t('delete')) + '" aria-label="' + escapeHtml(t('delete')) + '">' + Icons.delete + '</button>' +
                '</div>';
            if (state.mode !== 'trash' && state.isPicker) {
                item.insertAdjacentHTML('afterbegin', '<div class="nb-imgmgr-check' + (isSelected ? ' checked' : '') + '"></div>');
            } else if (bulkEnabled()) {
                item.insertAdjacentHTML('afterbegin', bulkCheckHtml(image, ''));
                if (isBulkSelected(image)) item.classList.add('selected');
            }
            gridEl.appendChild(item);
            attachItemEvents(item, image);
        });
    }

    function renderList() {
        var modal = document.getElementById('nb-imgmgr-modal');
        var listBody = modal.querySelector('.nb-imgmgr-list-body');

        if (state.filtered.length === 0) {
            var msg = state.search
                ? t('image.no_search_results', { term: state.search })
                : t('media.no_files');
        listBody.innerHTML = '<p class="nb-imgmgr-empty">' + escapeHtml(msg) + '</p>';
            return;
        }

        listBody.innerHTML = '';
        currentPageItems().forEach(function (image) {
            appendMediaRow(listBody, image);
        });
    }

    function appendMediaRow(listBody, image) {
            var row = document.createElement('div');
            var isSelected = state.isPicker && isSelectedPath(image.path);
            row.className = 'nb-imgmgr-row' + (isSelected ? ' selected' : '');
            if (image.folder) row.classList.add('nb-imgmgr-row--child');
            row.dataset.path = image.path;
            row.setAttribute('aria-label', image.name || image.path || t('media.file'));
            row.innerHTML = state.mode === 'trash'
                ? '<div></div>' +
                '<div class="nb-imgmgr-list-thumb-wrap">' + mediaThumbHtml(image, 'nb-imgmgr-list-thumb', true) + zoomButtonHtml() + '</div>' +
                mediaNameHtml(image, 'nb-imgmgr-list-name') +
                '<div class="nb-imgmgr-list-size">' + escapeHtml(image.size || '-') + (mediaDimensionsText(image) ? '<span class="nb-imgmgr-list-dims">' + escapeHtml(mediaDimensionsText(image)) + '</span>' : '') + '</div>' +
                '<div class="nb-imgmgr-list-date">' + escapeHtml(image.dateFormatted || '-') + '</div>' +
                '<div class="nb-imgmgr-list-actions">' +
                    '<button type="button" class="nb-imgmgr-action-btn" data-action="restore" title="' + escapeHtml(t('image.restore')) + '" aria-label="' + escapeHtml(t('image.restore')) + '">' + Icons.restore + '</button>' +
                    '<button type="button" class="nb-imgmgr-action-btn nb-imgmgr-action-btn--danger" data-action="delete-permanent" title="' + escapeHtml(t('image.delete_permanently')) + '" aria-label="' + escapeHtml(t('image.delete_permanently')) + '">' + Icons.delete + '</button>' +
                '</div>'
                :
                '<div></div>' +
                '<div class="nb-imgmgr-list-thumb-wrap">' + mediaThumbHtml(image, 'nb-imgmgr-list-thumb', true) + zoomButtonHtml() + '</div>' +
                mediaNameHtml(image, 'nb-imgmgr-list-name') +
                '<div class="nb-imgmgr-list-size">' + escapeHtml(image.size || '-') + (mediaDimensionsText(image) ? '<span class="nb-imgmgr-list-dims">' + escapeHtml(mediaDimensionsText(image)) + '</span>' : '') + '</div>' +
                '<div class="nb-imgmgr-list-date">' + escapeHtml(image.dateFormatted || '-') + '</div>' +
                '<div class="nb-imgmgr-list-actions">' +
                    mediaDownloadActionHtml(image) +
                    '<button type="button" class="nb-imgmgr-action-btn" data-action="copy" title="' + escapeHtml(t('image.copy_path')) + '" aria-label="' + escapeHtml(t('image.copy_path')) + '">' + Icons.copy + '</button>' +
                    '<button type="button" class="nb-imgmgr-action-btn" data-action="move" title="' + escapeHtml(t('media.move_file')) + '" aria-label="' + escapeHtml(t('media.move_file')) + '">' + Icons.move + '</button>' +
                    '<button type="button" class="nb-imgmgr-action-btn" data-action="rename" title="' + escapeHtml(t('media.rename_file')) + '" aria-label="' + escapeHtml(t('media.rename_file')) + '">' + Icons.rename + '</button>' +
                    (isImage(image) ? '<button type="button" class="nb-imgmgr-action-btn" data-action="replace" title="' + escapeHtml(t('image.replace')) + '" aria-label="' + escapeHtml(t('image.replace')) + '">' + Icons.replace + '</button>' : '') +
                    pdfPreviewActionHtml(image) +
                    statesActionHtml(image) +
                    localToolsActionHtml() +
                    '<button type="button" class="nb-imgmgr-action-btn nb-imgmgr-action-btn--danger" data-action="delete" title="' + escapeHtml(t('delete')) + '" aria-label="' + escapeHtml(t('delete')) + '">' + Icons.delete + '</button>' +
                '</div>';
            if (state.mode !== 'trash' && state.isPicker) {
                row.querySelector('div:first-child').outerHTML = '<div class="nb-imgmgr-check nb-imgmgr-check--list' + (isSelected ? ' checked' : '') + '"></div>';
            } else if (bulkEnabled()) {
                row.querySelector('div:first-child').outerHTML = bulkCheckHtml(image, ' nb-imgmgr-check--list');
                if (isBulkSelected(image)) row.classList.add('selected');
            }
            listBody.appendChild(row);
            attachItemEvents(row, image);
    }

    function attachItemEvents(element, image) {
        var check = element.querySelector('.nb-imgmgr-check');
        if (check) {
            check.addEventListener('click', function (e) {
                e.stopPropagation();
                if (bulkEnabled()) toggleBulk(image, e.shiftKey);
                else toggleSelection(image.path);
            });
        }

        var previewThumb = element.querySelector('.nb-imgmgr-thumb-btn');
        if (previewThumb) {
            previewThumb.addEventListener('click', function (e) {
                e.stopPropagation();
                if (thumbSelectsOnClick()) toggleSelection(image.path);
                else openLightbox(image);
            });
        }

        element.addEventListener('click', function (e) {
            var actionEl = e.target.closest('[data-action]');
            if (actionEl) {
                e.stopPropagation();
                var action = actionEl.dataset.action;
                if (action === 'preview') openLightbox(image);
                else if (action === 'download') return;
                else if (action === 'copy') copyPath(image.path);
                else if (action === 'move') openMoveDialog(image);
                else if (action === 'rename') openRenameDialog(image);
                else if (action === 'states') toggleStatesPanel(image, actionEl, element);
                else if (action === 'local-reveal') runLocalTool(image, 'reveal');
                else if (action === 'local-open') runLocalTool(image, 'open');
                else if (action === 'local-path') runLocalTool(image, 'path');
                else if (action === 'original') openOriginalDialog(image);
                else if (action === 'pdf-preview') generatePdfPreviews([image], actionEl);
                else if (action === 'replace') openReplaceDialog(image.name, image.path);
                else if (action === 'delete') deleteMedia(image);
                else if (action === 'restore') restoreMedia(image);
                else if (action === 'delete-permanent') deleteMediaPermanently(image);
                return;
            }
            // Click elsewhere on item = toggle selection
            if (state.mode !== 'trash' && state.isPicker) toggleSelection(image.path);
            else if (bulkSelecting()) toggleBulk(image, e.shiftKey);
        });
    }

    function isSelectedPath(path) {
        return state.multiplePicker
            ? state.selectedPaths.indexOf(path) !== -1
            : state.selectedPath === path;
    }

    function toggleSelection(path) {
        if (state.multiplePicker) {
            var idx = state.selectedPaths.indexOf(path);
            if (idx === -1) {
                state.selectedPaths.push(path);
            } else {
                state.selectedPaths.splice(idx, 1);
            }
        } else {
            state.selectedPath = state.selectedPath === path ? null : path;
        }
        updateSelectionUI();
    }

    function updateSelectionUI() {
        var modal = document.getElementById('nb-imgmgr-modal');
        if (!modal) return;

        if (state.isPicker) modal.querySelectorAll('.nb-imgmgr-item, .nb-imgmgr-row').forEach(function (item) {
            var path = item.dataset.path;
            var isSelected = isSelectedPath(path);
            item.classList.toggle('selected', isSelected);
            var check = item.querySelector('.nb-imgmgr-check');
            if (check) check.classList.toggle('checked', isSelected);
        });

        var info = modal.querySelector('.nb-imgmgr-selection-info');
        var confirmBtn = modal.querySelector('[data-action="confirm"]');

        if (!state.isPicker) {
            info.textContent = '';
            info.classList.remove('has-selection');
            confirmBtn.hidden = true;
            confirmBtn.disabled = true;
            updateBulkUI();
            return;
        }

        if (state.mode === 'trash') {
            info.textContent = t('image.trash_hint');
            info.classList.remove('has-selection');
            confirmBtn.hidden = true;
            confirmBtn.disabled = true;
            return;
        }

        confirmBtn.hidden = false;
        var selectedCount = state.multiplePicker ? state.selectedPaths.length : (state.selectedPath ? 1 : 0);
        if (selectedCount) {
            info.textContent = state.multiplePicker
                ? t('media.selection_count', { count: selectedCount })
                : state.selectedPath;
            info.classList.add('has-selection');
            confirmBtn.disabled = false;
        } else {
            info.textContent = t(isImageOnlyPicker() ? 'image.no_selection' : 'media.no_selection');
            info.classList.remove('has-selection');
            confirmBtn.disabled = true;
        }
    }

    function updateModeUI() {
        var modal = document.getElementById('nb-imgmgr-modal');
        if (!modal) return;

        modal.querySelectorAll('.nb-imgmgr-mode-btn').forEach(function (btn) {
            btn.classList.toggle('nb-imgmgr-mode-btn--active', btn.dataset.mode === state.mode);
            btn.setAttribute('aria-pressed', btn.dataset.mode === state.mode ? 'true' : 'false');
        });

        var dropzone = modal.querySelector('.nb-imgmgr-dropzone');
        var emptyBtn = modal.querySelector('.nb-imgmgr-empty-trash-btn');
        if (dropzone) dropzone.hidden = state.mode === 'trash';
        if (emptyBtn) emptyBtn.hidden = state.mode !== 'trash';
        updateGeneratorButton();

        if (state.mode === 'trash') {
            state.selectedPath = null;
            state.folderFilter = 'all';
        }

        updateFolderUI();
        updateSelectionUI();
    }

    // ============================================================
    // VIEW / SORT
    // ============================================================
    function switchMode(mode) {
        if (mode !== 'library' && mode !== 'trash') return;
        if (state.mode === mode) return;

        state.mode = mode;
        state.search = '';
        state.page = 1;
        state.bulk = {};
        state.bulkAnchor = null;
        var modal = document.getElementById('nb-imgmgr-modal');
        modal.querySelector('.nb-imgmgr-search').value = '';
        updateModeUI();
        loadImages();
    }

    function switchView(view) {
        state.view = view;
        var modal = document.getElementById('nb-imgmgr-modal');
        modal.querySelectorAll('.nb-imgmgr-view-btn').forEach(function (btn) {
            btn.classList.toggle('nb-imgmgr-view-btn--active', btn.dataset.view === view);
            btn.setAttribute('aria-pressed', btn.dataset.view === view ? 'true' : 'false');
        });
        var gridEl = modal.querySelector('.nb-imgmgr-grid');
        var listEl = modal.querySelector('.nb-imgmgr-list');
        if (view === 'grid') {
            gridEl.classList.remove('hidden');
            listEl.classList.remove('active');
        } else {
            gridEl.classList.add('hidden');
            listEl.classList.add('active');
        }
        render();
    }

    function sort(field) {
        if (state.sort.field === field) {
            state.sort.dir = state.sort.dir === 'asc' ? 'desc' : 'asc';
        } else {
            state.sort.field = field;
            state.sort.dir = 'asc';
        }
        updateSortHeaderClasses();
        applySortOrder();
        state.page = 1;
        filterAndRender();
    }

    // ============================================================
    // ACTIONS
    // ============================================================
    function copyPath(path) {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(path).then(function () {
                config.showToast(t('toast.copied'), 'success');
            }).catch(function () {
                fallbackCopy(path);
            });
        } else {
            fallbackCopy(path);
        }
    }

    function fallbackCopy(text) {
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        try { document.execCommand('copy'); config.showToast(t('toast.copied'), 'success'); }
        catch (e) { config.showToast(t('toast.error'), 'error'); }
        document.body.removeChild(ta);
    }

    function deleteMedia(item) {
        if (!item || !item.name) return;
        var formData = new FormData();
        formData.append('action', 'delete-media');
        formData.append('type', item.type || 'image');
        formData.append('filename', item.name);
        formData.append('csrf_token', config.csrfToken);

        fetch(config.apiUrl, { method: 'POST', body: formData })
            .then(function (r) { return r.json(); })
            .then(function (result) {
                if (result.success) {
                    config.showToast(t('image.trashed'), 'success');
                    if (state.selectedPath === item.path || (state.selectedPath && state.selectedPath.indexOf('/' + item.name) !== -1)) {
                        state.selectedPath = null;
                    }
                    state.selectedPaths = state.selectedPaths.filter(function(path) { return path !== item.path; });
                    loadImages();
                } else {
                    config.showToast(result.message || t('toast.error'), 'error');
                }
            })
            .catch(function (err) {
                config.showToast(err.message || t('toast.error'), 'error');
            });
    }

    function restoreMedia(item) {
        if (!item || !item.name) return;
        var formData = new FormData();
        formData.append('action', 'restore-media');
        formData.append('type', item.type || 'image');
        formData.append('filename', item.name);
        formData.append('csrf_token', config.csrfToken);

        fetch(config.apiUrl, { method: 'POST', body: formData })
            .then(function (r) { return r.json(); })
            .then(function (result) {
                if (result.success) {
                    config.showToast(t('image.restored'), 'success');
                    loadImages();
                } else {
                    config.showToast(result.message || t('toast.error'), 'error');
                }
            })
            .catch(function (err) {
                config.showToast(err.message || t('toast.error'), 'error');
            });
    }

    function deleteMediaPermanently(item) {
        if (!item || !item.name) return;
        confirmAction(
            t('image.delete_permanently'),
            t('image.delete_permanently_confirm', { filename: item.name }),
            function () {
                var formData = new FormData();
                formData.append('action', 'delete-media-trash');
                formData.append('type', item.type || 'image');
                formData.append('filename', item.name);
                formData.append('csrf_token', config.csrfToken);

                fetch(config.apiUrl, { method: 'POST', body: formData })
                    .then(function (r) { return r.json(); })
                    .then(function (result) {
                        if (result.success) {
                            config.showToast(t('image.deleted_permanently'), 'success');
                            loadImages();
                        } else {
                            config.showToast(result.message || t('toast.error'), 'error');
                        }
                    })
                    .catch(function (err) {
                        config.showToast(err.message || t('toast.error'), 'error');
                    });
            }
        );
    }

    // In-app name prompt: window.prompt() is unavailable in embedded
    // webviews (Electron/VS Code) and clashes with the UI style anyway.
    function promptFolderName(onSubmit, parent) {
        var existing = document.getElementById('nb-imgmgr-folder-prompt');
        if (existing) existing.remove();
        var dialog = document.createElement('div');
        dialog.id = 'nb-imgmgr-folder-prompt';
        dialog.className = 'nb-imgmgr-move active';
        dialog.innerHTML =
            '<div class="nb-imgmgr-move-backdrop"></div>' +
            '<div class="nb-imgmgr-move-dialog">' +
                '<div class="nb-imgmgr-move-header">' +
                    '<h3>' + escapeHtml(t('media.folder_create')) + '</h3>' +
                    '<button type="button" class="nb-imgmgr-close" aria-label="Close">&times;</button>' +
                '</div>' +
                '<div class="nb-imgmgr-move-body">' +
                    '<label>' + escapeHtml(parent ? t('media.folder_create_in', { folder: parent }) : t('media.folder_create_prompt')) + '</label>' +
                    '<input type="text" class="nb-imgmgr-folder-name-input" maxlength="60" spellcheck="false">' +
                '</div>' +
                '<div class="nb-imgmgr-move-footer">' +
                    '<button type="button" class="nb-imgmgr-btn nb-imgmgr-btn--secondary" data-action="cancel">' + escapeHtml(t('cancel')) + '</button>' +
                    '<button type="button" class="nb-imgmgr-btn nb-imgmgr-btn--primary" data-action="submit">' + escapeHtml(t('media.folder_create')) + '</button>' +
                '</div>' +
            '</div>';
        document.body.appendChild(dialog);
        var input = dialog.querySelector('.nb-imgmgr-folder-name-input');
        var close = function () { dialog.remove(); };
        var submit = function () {
            var name = input.value.trim();
            if (!name) { input.focus(); return; }
            close();
            onSubmit(name);
        };
        dialog.querySelector('.nb-imgmgr-move-backdrop').addEventListener('click', close);
        dialog.querySelector('.nb-imgmgr-close').addEventListener('click', close);
        dialog.querySelector('[data-action="cancel"]').addEventListener('click', close);
        dialog.querySelector('[data-action="submit"]').addEventListener('click', submit);
        input.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') { event.preventDefault(); submit(); }
            if (event.key === 'Escape') { event.stopPropagation(); close(); }
        });
        input.focus();
    }

    function createMediaFolder() {
        if (state.mode !== 'library') return;
        // A new folder goes inside the one that is open; "/" in the name nests deeper
        var parent = state.folderFilter && state.folderFilter !== 'all' ? state.folderFilter : '';
        promptFolderName(function (name) {
            name = name.replace(/\\/g, '/').replace(/^\/+|\/+$/g, '');
            submitCreateMediaFolder(parent ? parent + '/' + name : name);
        }, parent);
    }

    function submitCreateMediaFolder(name) {
        var formData = new FormData();
        formData.append('action', 'create-media-folder');
        formData.append('type', getActiveUploadType());
        formData.append('folder', name);
        formData.append('csrf_token', config.csrfToken);

        fetch(config.apiUrl, { method: 'POST', body: formData })
            .then(function (r) { return r.json(); })
            .then(function (result) {
                if (result.success) {
                    config.showToast(t('media.folder_created'), 'success');
                    state.folderFilter = result.data && result.data.folder ? result.data.folder : name;
                    state.expandedFolders[state.folderFilter] = true;
                    loadImages();
                } else {
                    config.showToast(result.message || t('toast.error'), 'error');
                }
            })
            .catch(function (err) {
                config.showToast(err.message || t('toast.error'), 'error');
            });
    }

    function deleteMediaFolder(folder) {
        folder = (folder || '').trim();
        if (state.mode !== 'library' || !folder || folder === 'all') return;
        confirmAction(
            t('media.folder_delete'),
            t('media.folder_delete_confirm', { folder: folder }),
            function () {
                var formData = new FormData();
                formData.append('action', 'delete-media-folder');
                formData.append('type', getActiveUploadType());
                formData.append('folder', folder);
                formData.append('csrf_token', config.csrfToken);

                fetch(config.apiUrl, { method: 'POST', body: formData })
                    .then(function (r) { return r.json(); })
                    .then(function (result) {
                        if (result.success) {
                            config.showToast(t('media.folder_deleted'), 'success');
                            delete state.expandedFolders[folder];
                            if (state.folderFilter === folder) state.folderFilter = 'all';
                            loadImages();
                        } else {
                            config.showToast(result.message || t('toast.error'), 'error');
                        }
                    })
                    .catch(function (err) {
                        config.showToast(err.message || t('toast.error'), 'error');
                    });
            }
        );
    }

    function moveMedia(item, target) {
        if (!item || !item.name) return;
        target = (target || '').trim();
        if (target === (item.folder || '')) return;
        var formData = new FormData();
        formData.append('action', 'move-media');
        formData.append('type', item.type || 'image');
        formData.append('filename', item.name);
        formData.append('folder', target);
        formData.append('csrf_token', config.csrfToken);

        fetch(config.apiUrl, { method: 'POST', body: formData })
            .then(function (r) { return r.json(); })
            .then(function (result) {
                if (result.success) {
                    config.showToast(t('media.file_moved'), 'success');
                    closeMoveDialog();
                    if (target) state.expandedFolders[target] = true;
                    loadImages();
                } else {
                    config.showToast(result.message || t('toast.error'), 'error');
                }
            })
            .catch(function (err) {
                config.showToast(err.message || t('toast.error'), 'error');
            });
    }

    function emptyImageTrash() {
        if (!state.data.length) {
            config.showToast(t(isImageOnlyPicker() ? 'image.trash_empty' : 'media.trash_empty'), 'info');
            return;
        }

        confirmAction(
            t('image.empty_trash'),
            t('image.empty_trash_confirm'),
            function () {
                var formData = new FormData();
                formData.append('action', 'empty-media-trash');
                formData.append('type', state.activeType === 'all' ? state.allowedTypes.join(',') : state.activeType);
                formData.append('csrf_token', config.csrfToken);

                fetch(config.apiUrl, { method: 'POST', body: formData })
                    .then(function (r) { return r.json(); })
                    .then(function (result) {
                        if (result.success) {
                            config.showToast(t('image.trash_emptied'), 'success');
                            loadImages();
                        } else {
                            config.showToast(result.message || t('toast.error'), 'error');
                        }
                    })
                    .catch(function (err) {
                        config.showToast(err.message || t('toast.error'), 'error');
                    });
            }
        );
    }

    function handleUpload(e) {
        uploadFiles(e.target.files);
        e.target.value = '';
    }

    function uploadFiles(files) {
        var queue = Array.prototype.slice.call(files || []).filter(Boolean);
        // ZIP archives are not uploaded as files: they open the unpack dialog
        var archives = queue.filter(isZipFile);
        queue = queue.filter(function (file) { return !isZipFile(file); });
        if (archives.length) {
            if (archives.length > 1) config.showToast(t('media.unzip_one_at_a_time'), 'info');
            openUnzipDialog(archives[0]);
        }
        if (queue.length === 0) return;

        if (queue.length === 1) {
            uploadFile(queue[0]);
            return;
        }

        var uploaded = 0;
        var total = queue.length;
        config.showToast(t('media.uploading_multiple'), 'info');

        queue.reduce(function (chain, file) {
            return chain.then(function () {
                return uploadFile(file, {
                    deferReload: true,
                    quietProgress: true,
                    quietSuccess: true
                }).then(function (success) {
                    if (success) uploaded += 1;
                });
            });
        }, Promise.resolve()).then(function () {
            if (uploaded > 0) {
                config.showToast(t(uploaded === total ? 'media.uploaded_multiple' : 'media.upload_partial', {
                    uploaded: uploaded,
                    total: total,
                    count: uploaded
                }), uploaded === total ? 'success' : 'info');
                loadImages();
                setTimeout(updateSelectionUI, 300);
            }
        });
    }

    function uploadFile(file, options) {
        options = options || {};
        if (!file) return Promise.resolve(false);

        var type = getActiveUploadType();
        var typeConfig = mediaTypes[type] || mediaTypes.image;
        var ext = (file.name.split('.').pop() || '').toLowerCase();
        if (typeConfig.extensions.indexOf(ext) === -1) {
            config.showToast(t(type === 'image' ? 'image.format_error' : 'media.format_error'), 'error');
            return Promise.resolve(false);
        }
        var limit = effectiveLimit(type);
        if (limit.serverMax !== null && file.size > limit.serverMax && limit.serverBound) {
            config.showToast(t('media.server_limit_error', { name: file.name, max: megabytes(limit.serverMax) }), 'error');
            return Promise.resolve(false);
        }
        if (file.size > typeConfig.maxSize) {
            config.showToast(t('media.size_limit_error', { name: file.name, max: megabytes(typeConfig.maxSize) }), 'error');
            return Promise.resolve(false);
        }

        var formData = new FormData();
        formData.append('action', 'upload-media');
        formData.append('type', type);
        formData.append('file', file);
        if (state.mode === 'library' && state.folderFilter && state.folderFilter !== 'all') {
            formData.append('folder', state.folderFilter);
        }
        formData.append('csrf_token', config.csrfToken);

        if (!options.quietProgress) {
            config.showToast(t('image.uploading'), 'info');
        }

        return fetch(config.apiUrl, { method: 'POST', body: formData })
            .then(function (r) { return r.json(); })
            .then(function (result) {
                if (result.success) {
                    if (!options.quietSuccess) {
                        config.showToast(t('image.uploaded'), 'success');
                    }
                    if (result.data && result.data.pdfPreviewCreated === false) {
                        config.showToast(t('media.pdf_preview_failed'), 'info');
                    }
                    if (result.data && result.data.webVersion) {
                        var wv = result.data.webVersion;
                        config.showToast(t('media.web_version_created', { width: wv.width, height: wv.height, size: fileSize(wv.bytes) }), 'info');
                    }
                    if (result.data && result.data.aiLabel) {
                        config.showToast(t('media.ai_detected'), 'info');
                        announceAiLabel(result.data.type || type, result.data.name, result.data.aiLabel);
                    }
                    state.sort = { field: 'date', dir: 'desc' };
                    if (state.isPicker) {
                        state.activeType = type;
                    }
                    if (!options.deferReload) {
                        loadImages();
                    }
                    if (result.data && result.data.path) {
                        var uploadedPath = result.data.path.replace(/^\.\.\//, '/');
                        if (state.multiplePicker) {
                            if (state.selectedPaths.indexOf(uploadedPath) === -1) state.selectedPaths.push(uploadedPath);
                        } else {
                            state.selectedPath = uploadedPath;
                        }
                        if (!options.deferReload) {
                            setTimeout(updateSelectionUI, 300);
                        }
                    }
                    return true;
                } else {
                    config.showToast(result.message || t('toast.error'), 'error');
                    return false;
                }
            })
            .catch(function (err) {
                config.showToast(err.message || t('toast.error'), 'error');
                return false;
            });
    }

    // ============================================================
    // BATCH ACTIONS (library without a picker callback): a selection circle on every tile and
    // row, a bar above the files with the actions. Library: move (existing or new folder),
    // download as ZIP, move to trash. Trash: restore, delete for good. Shift-click selects a
    // range; while files are selected, a click on a tile toggles it instead of previewing.
    // ============================================================
    function bulkEnabled() { return !state.isPicker; }
    function bulkKey(item) { return (item.type || 'image') + ':' + item.name; }
    function bulkCount() { return Object.keys(state.bulk).length; }
    function bulkItems() { return Object.keys(state.bulk).map(function (key) { return state.bulk[key]; }); }
    function isBulkSelected(item) { return !!(item && state.bulk[bulkKey(item)]); }
    function bulkSelecting() { return bulkEnabled() && bulkCount() > 0; }

    // "1 Datei" / "3 Dateien": keys with an _one variant for a single file
    function countText(key, count, params) {
        var p = Object.assign({ count: count }, params || {});
        if (count === 1) {
            var one = t(key + '_one', p);
            if (one && one !== key + '_one') return one;
        }
        return t(key, p);
    }

    function bulkCheckHtml(item, extraClass) {
        var on = isBulkSelected(item);
        return '<button type="button" class="nb-imgmgr-check nb-imgmgr-check--bulk' + extraClass + (on ? ' checked' : '') + '" role="checkbox" aria-checked="' + (on ? 'true' : 'false') + '"' +
            ' title="' + escapeHtml(t('media.bulk_select_item')) + '" aria-label="' + escapeHtml(t('media.bulk_select_item') + ': ' + mediaDisplayName(item)) + '"></button>';
    }

    function resetBulk() {
        state.bulk = {};
        state.bulkAnchor = null;
    }

    function clearBulk() {
        resetBulk();
        updateBulkUI();
    }

    // After a reload the items are new objects: keep the selection for files that still exist
    function remapBulk() {
        var next = {};
        state.data.forEach(function (item) {
            var key = bulkKey(item);
            if (state.bulk[key]) next[key] = item;
        });
        state.bulk = next;
        state.bulkAnchor = null;
    }

    function setBulkItems(items, on) {
        items.forEach(function (item) {
            if (on) state.bulk[bulkKey(item)] = item;
            else delete state.bulk[bulkKey(item)];
        });
        updateBulkUI();
    }

    function toggleBulk(item, range) {
        if (!bulkEnabled() || !item) return;
        var index = state.filtered.indexOf(item);
        if (range && state.bulkAnchor !== null && index !== -1 && state.filtered[state.bulkAnchor]) {
            var from = Math.min(state.bulkAnchor, index), to = Math.max(state.bulkAnchor, index);
            setBulkItems(state.filtered.slice(from, to + 1), true);
        } else {
            setBulkItems([item], !isBulkSelected(item));
        }
        if (index !== -1) state.bulkAnchor = index;
    }

    function bulkActionButton(action, icon, label, danger, disabled, tooltip) {
        return '<button type="button" class="nb-imgmgr-btn ' + (danger ? 'nb-imgmgr-btn--danger' : 'nb-imgmgr-btn--secondary') + ' nb-imgmgr-bulkbar-btn" data-bulk="' + action + '"' +
            (tooltip ? ' title="' + escapeHtml(tooltip) + '"' : '') + (disabled ? ' disabled' : '') + '>' +
            icon + '<span>' + escapeHtml(label) + '</span></button>';
    }

    function updateBulkUI() {
        var modal = document.getElementById('nb-imgmgr-modal');
        if (!modal) return;
        var bar = modal.querySelector('.nb-imgmgr-bulkbar');
        if (!bar) return;
        var enabled = bulkEnabled() && state.filtered.length > 0;
        bar.hidden = !enabled;
        modal.classList.toggle('nb-imgmgr-modal--bulk', bulkSelecting());

        var byPath = {};
        currentPageItems().forEach(function (entry) { byPath[entry.path] = entry; });
        modal.querySelectorAll('.nb-imgmgr-item, .nb-imgmgr-row').forEach(function (el) {
            var check = el.querySelector('.nb-imgmgr-check--bulk');
            if (!check) return;
            var item = byPath[el.dataset.path];
            var on = isBulkSelected(item);
            el.classList.toggle('selected', on);
            check.classList.toggle('checked', on);
            check.setAttribute('aria-checked', on ? 'true' : 'false');
        });
        if (!enabled) return;

        var count = bulkCount();
        var pageItems = currentPageItems();
        var pageSelected = pageItems.filter(isBulkSelected).length;
        var pageBox = bar.querySelector('.nb-imgmgr-bulk-page');
        pageBox.checked = pageItems.length > 0 && pageSelected === pageItems.length;
        pageBox.indeterminate = pageSelected > 0 && pageSelected < pageItems.length;

        bar.querySelector('.nb-imgmgr-bulkbar-count').textContent = count ? countText('media.bulk_count', count) : '';
        var allBtn = bar.querySelector('[data-bulk="all"]');
        var unselected = state.filtered.filter(function (item) { return !isBulkSelected(item); }).length;
        allBtn.hidden = !(count > 0 && unselected > 0 && state.filtered.length > pageItems.length);
        allBtn.textContent = t('media.bulk_select_all', { count: state.filtered.length });
        bar.querySelector('[data-bulk="none"]').hidden = count === 0;

        var none = count === 0 || modal.classList.contains('nb-imgmgr-modal--busy');
        var actions = state.mode === 'trash'
            ? bulkActionButton('restore', Icons.restore, t('media.bulk_restore'), false, none) +
              bulkActionButton('purge', Icons.delete, t('media.bulk_purge'), true, none)
            : bulkActionButton('move', Icons.move, t('media.bulk_move'), false, none) +
              (zipAvailable ? bulkActionButton('zip', Icons.archive, t('media.bulk_zip'), false, none, t('media.bulk_zip_hint')) : '') +
              bulkActionButton('pdf-preview', Icons.restore, t('media.bulk_pdf_preview'), false, none || !bulkItems().some(isPdf), t('media.bulk_pdf_preview_hint')) +
              bulkActionButton('trash', Icons.delete, t('media.bulk_delete'), true, none);
        var box = bar.querySelector('.nb-imgmgr-bulkbar-actions');
        if (box.dataset.html !== actions) {
            box.innerHTML = actions;
            box.dataset.html = actions;
        }
    }

    function runBulkAction(action) {
        var items = bulkItems();
        if (!items.length) return;
        if (action === 'move') openBulkMoveDialog(items);
        else if (action === 'zip') downloadZip(items);
        else if (action === 'pdf-preview') generatePdfPreviews(items.filter(isPdf));
        else if (action === 'trash') {
            confirmAction(t('media.bulk_delete_title'), countText('media.bulk_trash_confirm', items.length), function () {
                submitBulk('trash', items, {});
            });
        } else if (action === 'restore') submitBulk('restore', items, {});
        else if (action === 'purge') {
            confirmAction(t('image.delete_permanently'), countText('media.bulk_purge_confirm', items.length), function () {
                submitBulk('purge', items, {});
            });
        }
    }

    function setBulkBusy(busy) {
        var modal = document.getElementById('nb-imgmgr-modal');
        if (!modal) return;
        modal.classList.toggle('nb-imgmgr-modal--busy', busy);
        modal.querySelectorAll('.nb-imgmgr-bulkbar button').forEach(function (btn) {
            btn.disabled = busy;
        });
        if (!busy) {
            // Rebuild the action buttons, so they take their enabled state from the selection again
            var box = modal.querySelector('.nb-imgmgr-bulkbar-actions');
            if (box) box.dataset.html = '';
            updateBulkUI();
        }
    }

    // Sends the selection in chunks (the server takes NIBBLY_MEDIA_BATCH_MAX per request) and reports once
    function submitBulk(op, items, extra) {
        var chunks = [];
        for (var i = 0; i < items.length; i += BULK_CHUNK) chunks.push(items.slice(i, i + BULK_CHUNK));
        var done = 0;
        var failed = [];
        setBulkBusy(true);
        if (items.length > 20) config.showToast(t('media.bulk_working'), 'info');

        return chunks.reduce(function (chain, chunk) {
            return chain.then(function () {
                var formData = new FormData();
                formData.append('action', 'bulk-media');
                formData.append('op', op);
                formData.append('items', JSON.stringify(chunk.map(function (item) { return { type: item.type || 'image', name: item.name }; })));
                if (extra.folder !== undefined) formData.append('folder', extra.folder);
                formData.append('csrf_token', config.csrfToken);
                return fetch(config.apiUrl, { method: 'POST', body: formData })
                    .then(function (r) { return r.json(); })
                    .then(function (result) {
                        var data = result && result.data ? result.data : null;
                        if (data && Array.isArray(data.done)) done += data.done.length;
                        if (data && Array.isArray(data.failed)) failed = failed.concat(data.failed);
                        else if (!result.success) failed = failed.concat(chunk.map(function (item) { return { name: item.name, message: result.message || t('toast.error') }; }));
                    })
                    .catch(function (err) {
                        failed = failed.concat(chunk.map(function (item) { return { name: item.name, message: err.message || t('toast.error') }; }));
                    });
            });
        }, Promise.resolve()).then(function () {
            var key = { trash: 'media.bulk_trashed', move: 'media.bulk_moved', restore: 'media.bulk_restored', purge: 'media.bulk_purged' }[op];
            if (done) config.showToast(countText(key, done), failed.length ? 'info' : 'success');
            if (failed.length) {
                var first = failed[0];
                config.showToast(countText('media.bulk_failed', failed.length, { message: (first.name ? first.name + ': ' : '') + (first.message || '') }), 'error');
            }
            if (op === 'move' && extra.folder) {
                state.expandedFolders[extra.folder] = true;
                expandFolderAncestors(extra.folder);
            }
            // Files that failed stay selected, so the action can be repeated for them
            var keep = {};
            failed.forEach(function (entry) {
                items.forEach(function (item) { if (item.name === entry.name && (!entry.type || entry.type === item.type)) keep[bulkKey(item)] = item; });
            });
            state.bulk = keep;
            state.bulkAnchor = null;
            setBulkBusy(false);
            if (done && state.selectedPath) state.selectedPath = null;
            loadImages();
            return { done: done, failed: failed };
        });
    }

    // ============================================================
    // BULK MOVE DIALOG: into an existing folder, or into a new one created on the way
    // ============================================================
    var bulkMoveItems = null;

    function folderOptionsHtml(includeRoot) {
        return (includeRoot ? '<option value="">' + escapeHtml(t('media.folder_root')) + '</option>' : '') +
            state.folders.map(function (folder) {
                var depth = folder.split('/').length - 1;
                var label = new Array(depth + 1).join(' ') + (depth ? folder.slice(folder.lastIndexOf('/') + 1) : folder);
                return '<option value="' + escapeHtml(folder) + '">' + escapeHtml(label) + '</option>';
            }).join('');
    }

    function createBulkMoveDialog() {
        if (document.getElementById('nb-imgmgr-bulk-move')) return;
        var dialog = document.createElement('div');
        dialog.id = 'nb-imgmgr-bulk-move';
        dialog.className = 'nb-imgmgr-move';
        dialog.innerHTML =
            '<div class="nb-imgmgr-move-backdrop"></div>' +
            '<div class="nb-imgmgr-move-dialog" role="dialog" aria-modal="true" aria-labelledby="nb-imgmgr-bulk-move-title">' +
                '<div class="nb-imgmgr-move-header">' +
                    '<h3 id="nb-imgmgr-bulk-move-title">' + escapeHtml(t('media.bulk_move_title')) + '</h3>' +
                    '<button type="button" class="nb-imgmgr-close" aria-label="' + escapeHtml(t('close')) + '">&times;</button>' +
                '</div>' +
                '<div class="nb-imgmgr-move-body">' +
                    '<p class="nb-imgmgr-move-filename"></p>' +
                    '<label for="nb-imgmgr-bulk-move-target">' + escapeHtml(t('media.bulk_target')) + '</label>' +
                    '<select id="nb-imgmgr-bulk-move-target" class="nb-imgmgr-move-select" data-role="target"></select>' +
                    '<div class="nb-imgmgr-bulk-newfolder" hidden>' +
                        '<label for="nb-imgmgr-bulk-move-parent">' + escapeHtml(t('media.bulk_new_folder_parent')) + '</label>' +
                        '<select id="nb-imgmgr-bulk-move-parent" class="nb-imgmgr-move-select" data-role="parent"></select>' +
                        '<label for="nb-imgmgr-bulk-move-name">' + escapeHtml(t('media.bulk_new_folder_name')) + '</label>' +
                        '<input type="text" id="nb-imgmgr-bulk-move-name" class="nb-imgmgr-folder-name-input" maxlength="60" spellcheck="false">' +
                        '<p class="nb-imgmgr-rename-hint">' + escapeHtml(t('media.bulk_new_folder_hint')) + '</p>' +
                    '</div>' +
                '</div>' +
                '<div class="nb-imgmgr-move-footer">' +
                    '<button type="button" class="nb-imgmgr-btn nb-imgmgr-btn--secondary" data-action="cancel">' + escapeHtml(t('cancel')) + '</button>' +
                    '<button type="button" class="nb-imgmgr-btn nb-imgmgr-btn--primary" data-action="submit">' + escapeHtml(t('media.bulk_move')) + '</button>' +
                '</div>' +
            '</div>';
        document.body.appendChild(dialog);
        var target = dialog.querySelector('[data-role="target"]');
        var newBox = dialog.querySelector('.nb-imgmgr-bulk-newfolder');
        var nameInput = dialog.querySelector('#nb-imgmgr-bulk-move-name');
        dialog.querySelector('.nb-imgmgr-move-backdrop').addEventListener('click', closeBulkMoveDialog);
        dialog.querySelector('.nb-imgmgr-close').addEventListener('click', closeBulkMoveDialog);
        dialog.querySelector('[data-action="cancel"]').addEventListener('click', closeBulkMoveDialog);
        target.addEventListener('change', function () {
            newBox.hidden = target.value !== '__new__';
            if (!newBox.hidden) nameInput.focus();
        });
        nameInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); submitBulkMove(); }
        });
        dialog.querySelector('[data-action="submit"]').addEventListener('click', submitBulkMove);
    }

    function openBulkMoveDialog(items) {
        createBulkMoveDialog();
        bulkMoveItems = items.slice();
        var dialog = document.getElementById('nb-imgmgr-bulk-move');
        dialog.querySelector('.nb-imgmgr-move-filename').textContent = countText('media.bulk_files', items.length);
        var target = dialog.querySelector('[data-role="target"]');
        target.innerHTML = folderOptionsHtml(true) + '<option value="__new__">' + escapeHtml(t('media.bulk_new_folder_option')) + '</option>';
        var current = state.folderFilter && state.folderFilter !== 'all' ? state.folderFilter : '';
        target.value = current;
        var parent = dialog.querySelector('[data-role="parent"]');
        parent.innerHTML = folderOptionsHtml(true);
        parent.value = current;
        dialog.querySelector('#nb-imgmgr-bulk-move-name').value = '';
        dialog.querySelector('.nb-imgmgr-bulk-newfolder').hidden = true;
        dialog.querySelector('[data-action="submit"]').disabled = false;
        dialog.classList.add('active');
        target.focus();
    }

    function closeBulkMoveDialog() {
        var dialog = document.getElementById('nb-imgmgr-bulk-move');
        if (dialog) dialog.classList.remove('active');
        bulkMoveItems = null;
    }

    function submitBulkMove() {
        var dialog = document.getElementById('nb-imgmgr-bulk-move');
        if (!dialog || !bulkMoveItems) return;
        var target = dialog.querySelector('[data-role="target"]').value;
        var folder = target;
        if (target === '__new__') {
            var input = dialog.querySelector('#nb-imgmgr-bulk-move-name');
            var name = (input.value || '').trim().replace(/\\/g, '/').replace(/^\/+|\/+$/g, '');
            if (!name || !/^[a-zA-Z0-9][a-zA-Z0-9._-]*(\/[a-zA-Z0-9][a-zA-Z0-9._-]*)*$/.test(name) || name.indexOf('..') !== -1) {
                config.showToast(t('media.bulk_new_folder_invalid'), 'error');
                input.focus();
                return;
            }
            var parent = dialog.querySelector('[data-role="parent"]').value;
            folder = parent ? parent + '/' + name : name;
        }
        var items = bulkMoveItems;
        dialog.querySelector('[data-action="submit"]').disabled = true;
        closeBulkMoveDialog();
        submitBulk('move', items, { folder: folder });
    }

    // ============================================================
    // ZIP DOWNLOAD: the server packs the selected library files (zip-media)
    // ============================================================
    function downloadZip(items) {
        if (items.length > BULK_MAX_ZIP) {
            config.showToast(t('media.zip_too_many', { max: BULK_MAX_ZIP }), 'error');
            return;
        }
        var formData = new FormData();
        formData.append('action', 'zip-media');
        formData.append('items', JSON.stringify(items.map(function (item) { return { type: item.type || 'image', name: item.name }; })));
        formData.append('csrf_token', config.csrfToken);
        config.showToast(t('media.zip_creating'), 'info');
        setBulkBusy(true);
        fetch(config.apiUrl, { method: 'POST', body: formData })
            .then(function (response) {
                var type = response.headers.get('Content-Type') || '';
                if (!response.ok || type.indexOf('application/zip') === -1) {
                    return response.json().then(function (result) {
                        throw new Error(result && result.message ? result.message : t('toast.error'));
                    }, function () { throw new Error(t('toast.error')); });
                }
                var disposition = response.headers.get('Content-Disposition') || '';
                var match = /filename="?([^";]+)"?/i.exec(disposition);
                return response.blob().then(function (blob) {
                    var url = URL.createObjectURL(blob);
                    var link = document.createElement('a');
                    link.href = url;
                    link.download = match ? match[1] : 'media.zip';
                    document.body.appendChild(link);
                    link.click();
                    link.remove();
                    setTimeout(function () { URL.revokeObjectURL(url); }, 60000);
                    config.showToast(countText('media.zip_ready', items.length), 'success');
                });
            })
            .catch(function (err) {
                config.showToast(err.message || t('toast.error'), 'error');
            })
            .finally(function () {
                setBulkBusy(false);
            });
    }

    // ============================================================
    // UNZIP DIALOG: import the files of an archive (unzip-media). The server checks every
    // entry (path, links, encryption, type, real content, size, ZIP bomb); the dialog shows
    // what was imported and what was skipped, with the reason.
    // ============================================================
    var unzipFile = null;

    // Without the PHP zip extension on the server both ZIP actions are hidden
    function updateZipUI() {
        var modal = document.getElementById('nb-imgmgr-modal');
        var button = modal && modal.querySelector('.nb-imgmgr-unzip-btn');
        if (button) button.hidden = !zipAvailable;
    }

    function isZipFile(file) {
        return !!file && /\.zip$/i.test(file.name || '');
    }

    function zipFolderName(filename) {
        var stem = String(filename || '').replace(/\.zip$/i, '');
        var safe = stem.replace(/[^a-zA-Z0-9._-]/g, '-').replace(/-+/g, '-').replace(/^[.\-_]+/, '').slice(0, 64).replace(/[.-]+$/, '');
        return safe || 'zip';
    }

    function createUnzipDialog() {
        if (document.getElementById('nb-imgmgr-unzip')) return;
        var dialog = document.createElement('div');
        dialog.id = 'nb-imgmgr-unzip';
        dialog.className = 'nb-imgmgr-move';
        dialog.innerHTML =
            '<div class="nb-imgmgr-move-backdrop"></div>' +
            '<div class="nb-imgmgr-move-dialog nb-imgmgr-unzip-dialog" role="dialog" aria-modal="true" aria-labelledby="nb-imgmgr-unzip-title">' +
                '<div class="nb-imgmgr-move-header">' +
                    '<h3 id="nb-imgmgr-unzip-title">' + escapeHtml(t('media.unzip_title')) + '</h3>' +
                    '<button type="button" class="nb-imgmgr-close" aria-label="' + escapeHtml(t('close')) + '">&times;</button>' +
                '</div>' +
                '<div class="nb-imgmgr-move-body">' +
                    '<div class="nb-imgmgr-unzip-form">' +
                        '<p class="nb-imgmgr-move-filename"></p>' +
                        '<label for="nb-imgmgr-unzip-target">' + escapeHtml(t('media.unzip_target')) + '</label>' +
                        '<select id="nb-imgmgr-unzip-target" class="nb-imgmgr-move-select"></select>' +
                        '<label class="nb-imgmgr-rename-check"><input type="checkbox" class="nb-imgmgr-unzip-structure" checked> <span>' + escapeHtml(t('media.unzip_structure')) + '</span></label>' +
                        '<label class="nb-imgmgr-rename-check"><input type="checkbox" class="nb-imgmgr-unzip-subfolder"> <span class="nb-imgmgr-unzip-subfolder-label"></span></label>' +
                        '<p class="nb-imgmgr-rename-hint">' + escapeHtml(t('media.unzip_hint')) + '</p>' +
                    '</div>' +
                    '<div class="nb-imgmgr-unzip-report" hidden></div>' +
                '</div>' +
                '<div class="nb-imgmgr-move-footer">' +
                    '<button type="button" class="nb-imgmgr-btn nb-imgmgr-btn--secondary" data-action="cancel">' + escapeHtml(t('cancel')) + '</button>' +
                    '<button type="button" class="nb-imgmgr-btn nb-imgmgr-btn--primary" data-action="submit">' + escapeHtml(t('media.unzip_submit')) + '</button>' +
                '</div>' +
            '</div>';
        document.body.appendChild(dialog);
        dialog.querySelector('.nb-imgmgr-move-backdrop').addEventListener('click', closeUnzipDialog);
        dialog.querySelector('.nb-imgmgr-close').addEventListener('click', closeUnzipDialog);
        dialog.querySelector('[data-action="cancel"]').addEventListener('click', closeUnzipDialog);
        dialog.querySelector('[data-action="submit"]').addEventListener('click', submitUnzip);
    }

    function openUnzipDialog(file) {
        if (!file || state.mode === 'trash') return;
        if (!zipAvailable) {
            config.showToast(t('media.zip_unavailable'), 'error');
            return;
        }
        var serverMax = uploadLimits && uploadLimits.serverMaxBytes ? uploadLimits.serverMaxBytes : null;
        var max = serverMax !== null ? Math.min(serverMax, ZIP_UPLOAD_MAX) : ZIP_UPLOAD_MAX;
        if (file.size > max) {
            config.showToast(t(serverMax !== null && serverMax < ZIP_UPLOAD_MAX ? 'media.server_limit_error' : 'media.size_limit_error', { name: file.name, max: megabytes(max) }), 'error');
            return;
        }
        createUnzipDialog();
        unzipFile = file;
        var dialog = document.getElementById('nb-imgmgr-unzip');
        dialog.querySelector('.nb-imgmgr-unzip-form').hidden = false;
        var report = dialog.querySelector('.nb-imgmgr-unzip-report');
        report.hidden = true;
        report.innerHTML = '';
        dialog.querySelector('.nb-imgmgr-move-filename').textContent = file.name + ' · ' + fileSize(file.size);
        var select = dialog.querySelector('#nb-imgmgr-unzip-target');
        select.innerHTML = folderOptionsHtml(true);
        select.value = state.mode === 'library' && state.folderFilter && state.folderFilter !== 'all' ? state.folderFilter : '';
        dialog.querySelector('.nb-imgmgr-unzip-structure').checked = true;
        dialog.querySelector('.nb-imgmgr-unzip-subfolder').checked = false;
        dialog.querySelector('.nb-imgmgr-unzip-subfolder-label').textContent = t('media.unzip_subfolder', { name: zipFolderName(file.name) });
        var submit = dialog.querySelector('[data-action="submit"]');
        submit.hidden = false;
        submit.disabled = false;
        dialog.querySelector('[data-action="cancel"]').textContent = t('cancel');
        dialog.classList.add('active');
        select.focus();
    }

    function closeUnzipDialog() {
        var dialog = document.getElementById('nb-imgmgr-unzip');
        if (dialog) dialog.classList.remove('active');
        unzipFile = null;
    }

    function unzipReasonText(entry) {
        var key = 'media.unzip_reason_' + (entry.reason || 'error');
        var text = t(key);
        if (entry.reason === 'error' || text === key) return entry.message || entry.reason || t('toast.error');
        return text;
    }

    function submitUnzip() {
        var dialog = document.getElementById('nb-imgmgr-unzip');
        if (!dialog || !unzipFile) return;
        var file = unzipFile;
        var submit = dialog.querySelector('[data-action="submit"]');
        var formData = new FormData();
        formData.append('action', 'unzip-media');
        formData.append('file', file);
        formData.append('folder', dialog.querySelector('#nb-imgmgr-unzip-target').value);
        formData.append('structure', dialog.querySelector('.nb-imgmgr-unzip-structure').checked ? '1' : '0');
        formData.append('subfolder', dialog.querySelector('.nb-imgmgr-unzip-subfolder').checked ? '1' : '0');
        formData.append('csrf_token', config.csrfToken);
        submit.disabled = true;
        config.showToast(t('media.unzip_working'), 'info');

        fetch(config.apiUrl, { method: 'POST', body: formData })
            .then(function (r) { return r.json(); })
            .then(function (result) {
                var data = result && result.data ? result.data : {};
                var imported = Array.isArray(data.imported) ? data.imported : [];
                var skipped = Array.isArray(data.skipped) ? data.skipped : [];
                var skippedCount = data.skippedCount || skipped.length;
                if (!result.success && !skippedCount) {
                    submit.disabled = false;
                    config.showToast(result.message || t('toast.error'), 'error');
                    return;
                }
                if (imported.length) {
                    config.showToast(countText('media.unzip_done', imported.length), skippedCount ? 'info' : 'success');
                    if (typeof data.folder === 'string') {
                        state.folderFilter = data.folder;
                        if (data.folder) { state.expandedFolders[data.folder] = true; expandFolderAncestors(data.folder); }
                    }
                    state.sort = { field: 'date', dir: 'desc' };
                    state.page = 1;
                    resetBulk();
                    loadImages();
                }
                if (!skippedCount) {
                    closeUnzipDialog();
                    return;
                }
                // Show what was left out, and why
                dialog.querySelector('.nb-imgmgr-unzip-form').hidden = true;
                var report = dialog.querySelector('.nb-imgmgr-unzip-report');
                report.hidden = false;
                report.innerHTML =
                    '<p class="nb-imgmgr-unzip-summary">' + escapeHtml(imported.length ? countText('media.unzip_done', imported.length) : (result.message || t('toast.error'))) + '</p>' +
                    '<strong>' + escapeHtml(countText('media.unzip_skipped', skippedCount)) + '</strong>' +
                    '<ul>' + skipped.slice(0, 50).map(function (entry) {
                        return '<li><span>' + escapeHtml(entry.entry || '') + '</span><small>' + escapeHtml(unzipReasonText(entry)) + '</small></li>';
                    }).join('') + '</ul>' +
                    (skippedCount > 50 ? '<p class="nb-imgmgr-rename-hint">' + escapeHtml(t('media.unzip_more', { count: skippedCount - 50 })) + '</p>' : '');
                submit.hidden = true;
                dialog.querySelector('[data-action="cancel"]').textContent = t('close');
                unzipFile = null;
            })
            .catch(function (err) {
                submit.disabled = false;
                config.showToast(err.message || t('toast.error'), 'error');
            });
    }

    // ============================================================
    // LIGHTBOX
    // ============================================================
    function createLightbox() {
        if (document.getElementById('nb-imgmgr-lightbox')) return;

        var lb = document.createElement('div');
        lb.id = 'nb-imgmgr-lightbox';
        lb.className = 'nb-imgmgr-lightbox';
        lb.innerHTML =
            '<div class="nb-imgmgr-lightbox-content">' +
                '<button type="button" class="nb-imgmgr-lightbox-close" aria-label="Close">&times;</button>' +
                '<button type="button" class="nb-imgmgr-lightbox-nav nb-imgmgr-lightbox-nav--prev" data-action="lightbox-prev" aria-label="' + escapeHtml(t('media.previous_image')) + '">' + Icons.chevronLeft + '</button>' +
                '<button type="button" class="nb-imgmgr-lightbox-nav nb-imgmgr-lightbox-nav--next" data-action="lightbox-next" aria-label="' + escapeHtml(t('media.next_image')) + '">' + Icons.chevronRight + '</button>' +
                '<div class="nb-imgmgr-lightbox-stage"></div>' +
                '<div class="nb-imgmgr-lightbox-info"></div>' +
            '</div>';
        document.body.appendChild(lb);

        lb.addEventListener('click', function (e) {
            if (e.target === lb) closeLightbox();
        });
        lb.querySelector('.nb-imgmgr-lightbox-close').addEventListener('click', closeLightbox);
        lb.querySelector('[data-action="lightbox-prev"]').addEventListener('click', function(e) {
            e.stopPropagation();
            showAdjacentLightboxImage(-1);
        });
        lb.querySelector('[data-action="lightbox-next"]').addEventListener('click', function(e) {
            e.stopPropagation();
            showAdjacentLightboxImage(1);
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && lb.classList.contains('active')) closeLightbox();
            if (lb.classList.contains('active') && e.key === 'ArrowLeft') {
                e.preventDefault();
                showAdjacentLightboxImage(-1);
            }
            if (lb.classList.contains('active') && e.key === 'ArrowRight') {
                e.preventDefault();
                showAdjacentLightboxImage(1);
            }
        });
    }

    function openLightbox(itemOrPath, name) {
        var item = typeof itemOrPath === 'object'
            ? itemOrPath
            : { type: 'image', path: itemOrPath, name: name || '' };
        state.lightboxItem = item;
        var lb = document.getElementById('nb-imgmgr-lightbox');
        if (!lb) { createLightbox(); lb = document.getElementById('nb-imgmgr-lightbox'); }
        var stage = lb.querySelector('.nb-imgmgr-lightbox-stage');
        var label = mediaDisplayName(item);
        stage.classList.toggle('nb-imgmgr-lightbox-stage--image', isImage(item));
        stage.classList.remove('nb-imgmgr-has-transparency');
        if (isImage(item)) {
            stage.innerHTML = '<img alt="" src="' + escapeHtml(previewSrc(item)) + '" onload="window.NbImageManager && NbImageManager.detectTransparency(this)">';
        } else if (isAudio(item)) {
            stage.innerHTML = '<div class="nb-imgmgr-lightbox-media nb-imgmgr-lightbox-media--audio">' +
                mediaIcon(item) +
                '<audio controls src="' + escapeHtml(item.path) + '"></audio>' +
            '</div>';
        } else if (isVideo(item)) {
            stage.innerHTML = '<video class="nb-imgmgr-lightbox-video" controls src="' + escapeHtml(item.path) + '"></video>';
        } else {
            stage.innerHTML = '<div class="nb-imgmgr-lightbox-media nb-imgmgr-lightbox-media--document">' +
                (item.thumb ? '<img src="' + escapeHtml(thumbSrc(item)) + '" alt="">' : mediaIcon(item)) +
                '<a href="' + escapeHtml(item.path) + '" target="_blank" rel="noopener">' + escapeHtml(t('media.open_file')) + '</a>' +
            '</div>';
        }
        lb.querySelector('.nb-imgmgr-lightbox-info').textContent = label;
        updateLightboxNav();
        lb.classList.add('active');
    }

    function lightboxImages() {
        var items = (state.filtered && state.filtered.length ? state.filtered : state.data).filter(isImage);
        return items.length ? items : (state.lightboxItem && isImage(state.lightboxItem) ? [state.lightboxItem] : []);
    }

    function updateLightboxNav() {
        var lb = document.getElementById('nb-imgmgr-lightbox');
        if (!lb) return;
        var items = lightboxImages();
        var canNavigate = items.length > 1 && state.lightboxItem && isImage(state.lightboxItem);
        lb.querySelectorAll('.nb-imgmgr-lightbox-nav').forEach(function(btn) {
            btn.hidden = !canNavigate;
        });
    }

    function showAdjacentLightboxImage(direction) {
        var items = lightboxImages();
        if (items.length <= 1 || !state.lightboxItem) return;
        var index = items.findIndex(function(item) { return item.path === state.lightboxItem.path; });
        if (index === -1) index = 0;
        var nextIndex = (index + direction + items.length) % items.length;
        openLightbox(items[nextIndex]);
    }

    function closeLightbox() {
        var lb = document.getElementById('nb-imgmgr-lightbox');
        if (lb) {
            lb.querySelectorAll('audio, video').forEach(function (media) { media.pause(); });
            lb.classList.remove('active');
        }
        state.lightboxItem = null;
    }

    // ============================================================
    // REPLACE DIALOG
    // ============================================================
    function createReplaceDialog() {
        if (document.getElementById('nb-imgmgr-replace')) return;

        var dialog = document.createElement('div');
        dialog.id = 'nb-imgmgr-replace';
        dialog.className = 'nb-imgmgr-replace';
        dialog.innerHTML =
            '<div class="nb-imgmgr-replace-backdrop"></div>' +
            '<div class="nb-imgmgr-replace-dialog">' +
                '<div class="nb-imgmgr-replace-header">' +
                    '<h3>' + escapeHtml(t('image.replace')) + '</h3>' +
                    '<button type="button" class="nb-imgmgr-close" aria-label="Close">&times;</button>' +
                '</div>' +
                '<div class="nb-imgmgr-replace-body">' +
                    '<p class="nb-imgmgr-replace-intro">' + escapeHtml(t('image.replacing')) + ' <strong class="nb-imgmgr-replace-target"></strong></p>' +
                    '<div class="nb-imgmgr-replace-options">' +
                        '<label class="nb-imgmgr-replace-option selected" data-option="replace">' +
                            '<input type="radio" name="nb-replace-option" value="replace" checked>' +
                            '<div class="nb-imgmgr-replace-option-content">' +
                                '<div class="nb-imgmgr-replace-option-title">' + escapeHtml(t('image.overwrite_file')) + '</div>' +
                                '<div class="nb-imgmgr-replace-option-desc">' + escapeHtml(t('image.overwrite_desc')) + '</div>' +
                            '</div>' +
                        '</label>' +
                        '<label class="nb-imgmgr-replace-option" data-option="new">' +
                            '<input type="radio" name="nb-replace-option" value="new">' +
                            '<div class="nb-imgmgr-replace-option-content">' +
                                '<div class="nb-imgmgr-replace-option-title">' + escapeHtml(t('image.save_new_name')) + '</div>' +
                                '<div class="nb-imgmgr-replace-option-desc">' + escapeHtml(t('image.save_new_desc')) + '</div>' +
                            '</div>' +
                        '</label>' +
                    '</div>' +
                    '<div class="nb-imgmgr-replace-file">' +
                        '<label>' + Icons.upload + ' <span>' + escapeHtml(t('image.choose_file')) + '</span>' +
                            '<input type="file" accept=".jpg,.jpeg,.png,.webp">' +
                        '</label>' +
                        '<div class="nb-imgmgr-replace-filename"></div>' +
                    '</div>' +
                '</div>' +
                '<div class="nb-imgmgr-replace-footer">' +
                    '<button type="button" class="nb-imgmgr-btn nb-imgmgr-btn--secondary" data-action="cancel">' + escapeHtml(t('cancel')) + '</button>' +
                    '<button type="button" class="nb-imgmgr-btn nb-imgmgr-btn--primary" data-action="submit" disabled>' + escapeHtml(t('image.upload')) + '</button>' +
                '</div>' +
            '</div>';
        document.body.appendChild(dialog);

        dialog.querySelector('.nb-imgmgr-replace-backdrop').addEventListener('click', closeReplaceDialog);
        dialog.querySelector('.nb-imgmgr-close').addEventListener('click', closeReplaceDialog);
        dialog.querySelector('[data-action="cancel"]').addEventListener('click', closeReplaceDialog);
        dialog.querySelector('[data-action="submit"]').addEventListener('click', handleReplaceSubmit);

        dialog.querySelectorAll('.nb-imgmgr-replace-option').forEach(function (opt) {
            opt.addEventListener('click', function () {
                dialog.querySelectorAll('.nb-imgmgr-replace-option').forEach(function (o) {
                    o.classList.remove('selected');
                });
                opt.classList.add('selected');
                opt.querySelector('input[type="radio"]').checked = true;
            });
        });

        var fileInput = dialog.querySelector('input[type="file"]');
        fileInput.addEventListener('change', function (e) {
            var file = e.target.files[0];
            var filenameEl = dialog.querySelector('.nb-imgmgr-replace-filename');
            var submitBtn = dialog.querySelector('[data-action="submit"]');
            if (file) {
                filenameEl.textContent = file.name;
                submitBtn.disabled = false;
            } else {
                filenameEl.textContent = '';
                submitBtn.disabled = true;
            }
        });
    }

    function openReplaceDialog(filename, filepath) {
        replaceTarget = { name: filename, path: filepath };
        var dialog = document.getElementById('nb-imgmgr-replace');
        if (!dialog) { createReplaceDialog(); dialog = document.getElementById('nb-imgmgr-replace'); }

        dialog.querySelector('.nb-imgmgr-replace-target').textContent = filename;
        dialog.querySelector('input[type="file"]').value = '';
        dialog.querySelector('.nb-imgmgr-replace-filename').textContent = '';
        dialog.querySelector('[data-action="submit"]').disabled = true;

        dialog.querySelectorAll('.nb-imgmgr-replace-option').forEach(function (o, i) {
            o.classList.toggle('selected', i === 0);
        });
        dialog.querySelector('input[name="nb-replace-option"][value="replace"]').checked = true;

        dialog.classList.add('active');
    }

    function closeReplaceDialog() {
        var dialog = document.getElementById('nb-imgmgr-replace');
        if (dialog) dialog.classList.remove('active');
        replaceTarget = null;
    }

    function handleReplaceSubmit() {
        var dialog = document.getElementById('nb-imgmgr-replace');
        var fileInput = dialog.querySelector('input[type="file"]');
        var file = fileInput.files[0];
        if (!file || !replaceTarget) return;

        var allowed = ['image/jpeg', 'image/png', 'image/webp'];
        if (allowed.indexOf(file.type) === -1) {
            config.showToast(t('image.format_error'), 'error');
            return;
        }
        if (file.size > mediaTypes.image.maxSize) {
            config.showToast(t('media.size_limit_error', { name: file.name, max: megabytes(mediaTypes.image.maxSize) }), 'error');
            return;
        }

        var option = dialog.querySelector('input[name="nb-replace-option"]:checked').value;
        var targetFilename = replaceTarget.name;

        if (option === 'new') {
            targetFilename = file.name;
            var existing = state.data.find(function (img) {
                return (img.name || '').toLowerCase() === targetFilename.toLowerCase();
            });
            if (existing) {
                config.showToast(t('image.exists', { filename: targetFilename }), 'error');
                return;
            }
        }

        var formData = new FormData();
        formData.append('action', 'upload-image');
        formData.append('image', file);
        formData.append('filename', targetFilename);
        formData.append('replace', option === 'replace' ? '1' : '0');
        formData.append('csrf_token', config.csrfToken);

        config.showToast(t('image.uploading'), 'info');

        fetch(config.apiUrl, { method: 'POST', body: formData })
            .then(function (r) { return r.json(); })
            .then(function (result) {
                if (result.success) {
                    config.showToast(option === 'replace' ? t('image.replaced') : t('image.uploaded'), 'success');
                    if (result.data) announceAiLabel('image', result.data.name, result.data.aiLabel);
                    closeReplaceDialog();
                    state.sort = { field: 'date', dir: 'desc' };
                    loadImages();
                } else {
                    config.showToast(result.message || t('toast.error'), 'error');
                }
            })
            .catch(function (err) {
                config.showToast(err.message || t('toast.error'), 'error');
            });
    }

    // ============================================================
    // MOVE DIALOG
    // ============================================================
    function createMoveDialog() {
        if (document.getElementById('nb-imgmgr-move')) return;

        var dialog = document.createElement('div');
        dialog.id = 'nb-imgmgr-move';
        dialog.className = 'nb-imgmgr-move';
        dialog.innerHTML =
            '<div class="nb-imgmgr-move-backdrop"></div>' +
            '<div class="nb-imgmgr-move-dialog">' +
                '<div class="nb-imgmgr-move-header">' +
                    '<h3>' + escapeHtml(t('media.move_file')) + '</h3>' +
                    '<button type="button" class="nb-imgmgr-close" aria-label="Close">&times;</button>' +
                '</div>' +
                '<div class="nb-imgmgr-move-body">' +
                    '<p class="nb-imgmgr-move-filename"></p>' +
                    '<label>' + escapeHtml(t('media.folder')) + '</label>' +
                    '<select class="nb-imgmgr-move-select"></select>' +
                '</div>' +
                '<div class="nb-imgmgr-move-footer">' +
                    '<button type="button" class="nb-imgmgr-btn nb-imgmgr-btn--secondary" data-action="cancel">' + escapeHtml(t('cancel')) + '</button>' +
                    '<button type="button" class="nb-imgmgr-btn nb-imgmgr-btn--primary" data-action="submit">' + escapeHtml(t('media.move_file')) + '</button>' +
                '</div>' +
            '</div>';
        document.body.appendChild(dialog);

        dialog.querySelector('.nb-imgmgr-move-backdrop').addEventListener('click', closeMoveDialog);
        dialog.querySelector('.nb-imgmgr-close').addEventListener('click', closeMoveDialog);
        dialog.querySelector('[data-action="cancel"]').addEventListener('click', closeMoveDialog);
        dialog.querySelector('[data-action="submit"]').addEventListener('click', function () {
            var select = dialog.querySelector('.nb-imgmgr-move-select');
            moveMedia(moveTarget, select ? select.value : '');
        });
    }

    function openMoveDialog(item) {
        moveTarget = item;
        var dialog = document.getElementById('nb-imgmgr-move');
        if (!dialog) { createMoveDialog(); dialog = document.getElementById('nb-imgmgr-move'); }
        dialog.querySelector('.nb-imgmgr-move-filename').textContent = mediaDisplayName(item);
        var select = dialog.querySelector('.nb-imgmgr-move-select');
        select.innerHTML = '<option value="">' + escapeHtml(t('media.folder_root')) + '</option>' +
            state.folders.map(function(folder) {
                var depth = folder.split('/').length - 1;
                var label = new Array(depth + 1).join('\u2003') + (depth ? folder.slice(folder.lastIndexOf('/') + 1) : folder);
                return '<option value="' + escapeHtml(folder) + '">' + escapeHtml(label) + '</option>';
            }).join('');
        select.value = item.folder || '';
        dialog.classList.add('active');
        select.focus();
    }

    function closeMoveDialog() {
        var dialog = document.getElementById('nb-imgmgr-move');
        if (dialog) dialog.classList.remove('active');
        moveTarget = null;
    }

    // ============================================================
    // ORIGINAL DIALOG: where the uploaded file went, and what to do with it
    // ============================================================
    var originalTarget = null;

    function createOriginalDialog() {
        if (document.getElementById('nb-imgmgr-original')) return;
        var dialog = document.createElement('div');
        dialog.id = 'nb-imgmgr-original';
        dialog.className = 'nb-imgmgr-move';
        dialog.innerHTML =
            '<div class="nb-imgmgr-move-backdrop"></div>' +
            '<div class="nb-imgmgr-move-dialog nb-imgmgr-original-dialog" role="dialog" aria-modal="true" aria-labelledby="nb-imgmgr-original-title">' +
                '<div class="nb-imgmgr-move-header">' +
                    '<h3 id="nb-imgmgr-original-title">' + escapeHtml(t('media.original_dialog_title')) + '</h3>' +
                    '<button type="button" class="nb-imgmgr-close" aria-label="Close">&times;</button>' +
                '</div>' +
                '<div class="nb-imgmgr-move-body">' +
                    '<p class="nb-imgmgr-move-filename"></p>' +
                    '<p class="nb-imgmgr-original-info"></p>' +
                    '<p class="nb-imgmgr-original-path"><code></code></p>' +
                    '<p class="nb-imgmgr-original-hint">' + escapeHtml(t('media.original_hint')) + '</p>' +
                '</div>' +
                '<div class="nb-imgmgr-move-footer nb-imgmgr-original-footer">' +
                    '<button type="button" class="nb-imgmgr-btn nb-imgmgr-btn--secondary" data-action="view">' + escapeHtml(t('media.original_view')) + '</button>' +
                    '<button type="button" class="nb-imgmgr-btn nb-imgmgr-btn--secondary" data-action="copy">' + escapeHtml(t('media.original_copy_path')) + '</button>' +
                    '<a class="nb-imgmgr-btn nb-imgmgr-btn--primary" data-action="download" href="#" download>' + escapeHtml(t('media.download_file')) + '</a>' +
                '</div>' +
            '</div>';
        document.body.appendChild(dialog);
        dialog.querySelector('.nb-imgmgr-move-backdrop').addEventListener('click', closeOriginalDialog);
        dialog.querySelector('.nb-imgmgr-close').addEventListener('click', closeOriginalDialog);
        dialog.querySelector('[data-action="view"]').addEventListener('click', function () {
            if (!originalTarget) return;
            var original = originalTarget.original;
            closeOriginalDialog();
            openLightbox(mediaDownloadUrl(original), original.name ? original.name.split('/').pop() : mediaDisplayName(originalTarget));
        });
        dialog.querySelector('[data-action="copy"]').addEventListener('click', function () {
            if (originalTarget) copyPath(String(originalTarget.original.path || '').replace(/^\.\.\//, '/'));
        });
    }

    function openOriginalDialog(item) {
        if (!item || !item.original) return;
        originalTarget = item;
        var dialog = document.getElementById('nb-imgmgr-original');
        if (!dialog) { createOriginalDialog(); dialog = document.getElementById('nb-imgmgr-original'); }
        var original = item.original;
        var originalName = original.name ? original.name.split('/').pop() : mediaDisplayName(item);
        dialog.querySelector('.nb-imgmgr-move-filename').textContent = originalName;
        dialog.querySelector('.nb-imgmgr-original-info').textContent = t('media.original_info', { size: original.size || '', width: original.width || '?', height: original.height || '?', web: item.size || '' });
        dialog.querySelector('.nb-imgmgr-original-path code').textContent = String(original.path || '').replace(/^\.\.\//, '/');
        var link = dialog.querySelector('[data-action="download"]');
        link.href = mediaDownloadUrl(original);
        link.setAttribute('download', originalName);
        dialog.classList.add('active');
        dialog.querySelector('[data-action="download"]').focus();
    }

    function closeOriginalDialog() {
        var dialog = document.getElementById('nb-imgmgr-original');
        if (dialog) dialog.classList.remove('active');
        originalTarget = null;
    }

    // ============================================================
    // RENAME DIALOG
    // ============================================================
    function createRenameDialog() {
        if (document.getElementById('nb-imgmgr-rename')) return;

        var dialog = document.createElement('div');
        dialog.id = 'nb-imgmgr-rename';
        dialog.className = 'nb-imgmgr-move';
        dialog.innerHTML =
            '<div class="nb-imgmgr-move-backdrop"></div>' +
            '<div class="nb-imgmgr-move-dialog nb-imgmgr-rename-dialog">' +
                '<div class="nb-imgmgr-move-header">' +
                    '<h3>' + escapeHtml(t('media.rename_file')) + '</h3>' +
                    '<button type="button" class="nb-imgmgr-close" aria-label="Close">&times;</button>' +
                '</div>' +
                '<div class="nb-imgmgr-move-body">' +
                    '<p class="nb-imgmgr-move-filename"></p>' +
                    '<label>' + escapeHtml(t('media.rename_new_name')) + '</label>' +
                    '<input type="text" class="nb-imgmgr-rename-input" maxlength="180" spellcheck="false">' +
                    '<label class="nb-imgmgr-rename-check">' +
                        '<input type="checkbox" class="nb-imgmgr-rename-scan" checked> ' +
                        '<span>' + escapeHtml(t('media.rename_scan_references')) + '</span>' +
                    '</label>' +
                    '<p class="nb-imgmgr-rename-hint">' + escapeHtml(t('media.rename_extension_hint')) + '</p>' +
                    '<div class="nb-imgmgr-rename-references" hidden></div>' +
                '</div>' +
                '<div class="nb-imgmgr-move-footer">' +
                    '<button type="button" class="nb-imgmgr-btn nb-imgmgr-btn--secondary" data-action="cancel">' + escapeHtml(t('cancel')) + '</button>' +
                    '<button type="button" class="nb-imgmgr-btn nb-imgmgr-btn--primary" data-action="submit">' + escapeHtml(t('media.rename_file')) + '</button>' +
                '</div>' +
            '</div>';
        document.body.appendChild(dialog);

        dialog.querySelector('.nb-imgmgr-move-backdrop').addEventListener('click', closeRenameDialog);
        dialog.querySelector('.nb-imgmgr-close').addEventListener('click', closeRenameDialog);
        dialog.querySelector('[data-action="cancel"]').addEventListener('click', closeRenameDialog);
        dialog.querySelector('[data-action="submit"]').addEventListener('click', function () {
            submitRename(false);
        });
        dialog.querySelector('.nb-imgmgr-rename-input').addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                submitRename(false);
            }
        });
    }

    function openRenameDialog(item) {
        if (!item || !item.name || state.mode !== 'library') return;
        renameTarget = item;
        pendingRename = null;
        var dialog = document.getElementById('nb-imgmgr-rename');
        if (!dialog) { createRenameDialog(); dialog = document.getElementById('nb-imgmgr-rename'); }
        dialog.querySelector('.nb-imgmgr-move-filename').textContent = item.name;
        dialog.querySelector('.nb-imgmgr-rename-input').value = mediaDisplayName(item);
        dialog.querySelector('.nb-imgmgr-rename-scan').checked = true;
        var refs = dialog.querySelector('.nb-imgmgr-rename-references');
        refs.hidden = true;
        refs.innerHTML = '';
        dialog.classList.add('active');
        dialog.querySelector('.nb-imgmgr-rename-input').focus();
        dialog.querySelector('.nb-imgmgr-rename-input').select();
    }

    function closeRenameDialog() {
        var dialog = document.getElementById('nb-imgmgr-rename');
        if (dialog) dialog.classList.remove('active');
        renameTarget = null;
        pendingRename = null;
    }

    // ============================================================
    // MEDIA STATES PANEL: a small popover at the properties button. Bool states are
    // checkboxes, choice states a radio group (none + options); every change saves at
    // once (set-media-states) and refreshes the item's badges without reloading the list.
    // ============================================================
    function toggleStatesPanel(item, button, element) {
        if (statesTarget && statesTarget.item === item) { closeStatesPanel(true); return; }
        openStatesPanel(item, button, element);
    }

    function openStatesPanel(item, button, element) {
        if (!canHaveStates(item) || !item.name || state.mode !== 'library') return;
        closeStatesPanel(false);
        var states = itemStates(item);
        var panel = document.createElement('div');
        panel.id = 'nb-imgmgr-states';
        panel.className = 'nb-imgmgr-states';
        panel.setAttribute('role', 'dialog');
        panel.setAttribute('aria-modal', 'false');
        panel.setAttribute('aria-labelledby', 'nb-imgmgr-states-title');
        var html = '<div class="nb-imgmgr-states__head">' +
                '<strong id="nb-imgmgr-states-title">' + escapeHtml(t('media.states')) + '</strong>' +
                '<button type="button" class="nb-imgmgr-states__close" aria-label="' + escapeHtml(t('close')) + '">&times;</button>' +
            '</div>' +
            '<p class="nb-imgmgr-states__file">' + escapeHtml(item.name) + '</p>';
        statesForType(item.type).forEach(function (st) {
            if (st.type === 'choice') {
                html += '<fieldset class="nb-imgmgr-states__group">' +
                    '<legend class="nb-imgmgr-states__group-title">' + escapeHtml(st.label) + '</legend>' +
                    statesOptionHtml(st, '', t('media.states_none'), '', !states[st.id]);
                Object.keys(st.options || {}).forEach(function (value) {
                    var option = st.options[value];
                    html += statesOptionHtml(st, value, option.label, option.description, states[st.id] === value);
                });
                html += (st.description ? '<p class="nb-imgmgr-states__hint">' + escapeHtml(st.description) + '</p>' : '') + '</fieldset>';
                return;
            }
            html += '<label class="nb-imgmgr-states__option' + (states[st.id] ? ' is-active' : '') + '">' +
                '<input type="checkbox" data-state="' + escapeHtml(st.id) + '"' + (states[st.id] ? ' checked' : '') + '>' +
                '<span class="nb-imgmgr-states__text"><span class="nb-imgmgr-states__title">' + escapeHtml(st.label) + '</span>' +
                (st.description ? '<span class="nb-imgmgr-states__desc">' + escapeHtml(st.description) + '</span>' : '') + '</span>' +
            '</label>';
        });
        panel.innerHTML = html;
        document.body.appendChild(panel);
        statesTarget = { item: item, button: button, element: element, panel: panel };
        positionStatesPanel();
        button.setAttribute('aria-expanded', 'true');

        panel.querySelector('.nb-imgmgr-states__close').addEventListener('click', function () { closeStatesPanel(true); });
        panel.addEventListener('change', function (e) {
            var input = e.target;
            if (!input || !input.dataset.state) return;
            var value = input.type === 'checkbox' ? input.checked : input.value;
            saveState(input.dataset.state, value, input);
        });
        panel.addEventListener('click', function (e) { e.stopPropagation(); });
        document.addEventListener('click', onStatesOutsideClick, true);
        window.addEventListener('resize', positionStatesPanel);
        document.addEventListener('scroll', positionStatesPanel, true);
        var first = panel.querySelector('input:checked') || panel.querySelector('input');
        if (first) first.focus();
    }

    function statesOptionHtml(st, value, label, description, checked) {
        return '<label class="nb-imgmgr-states__option' + (checked ? ' is-active' : '') + '">' +
            '<input type="radio" name="nb-imgmgr-state-' + escapeHtml(st.id) + '" data-state="' + escapeHtml(st.id) + '" value="' + escapeHtml(value) + '"' + (checked ? ' checked' : '') + '>' +
            '<span class="nb-imgmgr-states__text"><span class="nb-imgmgr-states__title">' + escapeHtml(label) + '</span>' +
            (description ? '<span class="nb-imgmgr-states__desc">' + escapeHtml(description) + '</span>' : '') + '</span>' +
        '</label>';
    }

    function onStatesOutsideClick(e) {
        if (!statesTarget) return;
        if (statesTarget.panel.contains(e.target) || statesTarget.button.contains(e.target)) return;
        closeStatesPanel(false);
    }

    // Below the button, right-aligned to it; above when there is no room below
    function positionStatesPanel() {
        if (!statesTarget || !document.body.contains(statesTarget.button)) { closeStatesPanel(false); return; }
        var panel = statesTarget.panel;
        var rect = statesTarget.button.getBoundingClientRect();
        var width = panel.offsetWidth, height = panel.offsetHeight;
        var left = Math.max(8, Math.min(rect.right - width, window.innerWidth - width - 8));
        var top = rect.bottom + 6;
        if (top + height > window.innerHeight - 8) {
            // Above the button when that fits, else as far down as the window allows (the panel scrolls)
            top = rect.top - height - 6 > 8 ? rect.top - height - 6 : Math.max(8, window.innerHeight - 8 - height);
        }
        panel.style.left = Math.round(left) + 'px';
        panel.style.top = Math.round(top) + 'px';
    }

    function closeStatesPanel(refocus) {
        if (!statesTarget) return;
        var target = statesTarget;
        statesTarget = null;
        target.panel.remove();
        target.button.removeAttribute('aria-expanded');
        document.removeEventListener('click', onStatesOutsideClick, true);
        window.removeEventListener('resize', positionStatesPanel);
        document.removeEventListener('scroll', positionStatesPanel, true);
        if (refocus && document.body.contains(target.button)) target.button.focus();
    }

    function saveState(id, value, input) {
        if (!statesTarget) return;
        var target = statesTarget;
        var item = target.item;
        var previous = itemStates(item)[id] || '';
        var changes = {};
        changes[id] = value === true ? true : (value === false ? '' : value);
        var formData = new FormData();
        formData.append('action', 'set-media-states');
        formData.append('type', item.type || 'image');
        formData.append('filename', item.name);
        formData.append('states', JSON.stringify(changes));
        formData.append('csrf_token', config.csrfToken);
        target.panel.classList.add('is-saving');

        fetch(config.apiUrl, { method: 'POST', body: formData })
            .then(function (r) { return r.json(); })
            .then(function (result) {
                if (!result.success) throw new Error(result.message || t('toast.error'));
                var states = result.data && result.data.states && !Array.isArray(result.data.states) ? result.data.states : {};
                applyItemStates(item, states, result.data ? result.data.aiLabel : '');
                refreshItemStates(target);
                config.showToast(t('media.states_saved'), 'success');
                announceStates(item.type || 'image', item.name, states);
                if (id === 'ai') announceAiLabel(item.type || 'image', item.name, states.ai || '');
            })
            .catch(function (err) {
                config.showToast(err.message || t('toast.error'), 'error');
                // Put the control back
                if (input.type === 'checkbox') input.checked = !!previous;
                else {
                    var back = target.panel.querySelector('input[data-state="' + id + '"][value="' + previous + '"]');
                    if (back) back.checked = true;
                }
                refreshItemStates(target);
            })
            .finally(function () {
                if (document.body.contains(target.panel)) target.panel.classList.remove('is-saving');
            });
    }

    // Keep the loaded data current, so re-renders (sorting, filtering) show the new states
    function applyItemStates(item, states, aiLabel) {
        item.states = states;
        item.aiLabel = aiLabel || states.ai || '';
        state.data.forEach(function (entry) {
            if (entry !== item && entry.path === item.path) { entry.states = states; entry.aiLabel = item.aiLabel; }
        });
    }

    // Badges on the thumbnail, the button's title and the panel's active rows
    function refreshItemStates(target) {
        var item = target.item;
        var states = itemStates(item);
        if (document.body.contains(target.element)) {
            var badges = target.element.querySelector('.nb-imgmgr-state-badges');
            if (badges) badges.outerHTML = stateBadgesHtml(item);
            var fresh = document.createElement('div');
            fresh.innerHTML = statesActionHtml(item);
            var button = fresh.querySelector('button');
            if (button) {
                target.button.className = button.className;
                target.button.title = button.title;
                target.button.setAttribute('aria-label', button.getAttribute('aria-label'));
            }
        }
        if (document.body.contains(target.panel)) {
            target.panel.querySelectorAll('.nb-imgmgr-states__option').forEach(function (option) {
                var input = option.querySelector('input');
                option.classList.toggle('is-active', !!input && input.checked && (input.type === 'checkbox' || input.value !== ''));
            });
        }
    }

    function renderRenameReferences(references) {
        var dialog = document.getElementById('nb-imgmgr-rename');
        if (!dialog) return;
        var box = dialog.querySelector('.nb-imgmgr-rename-references');
        references = Array.isArray(references) ? references : [];
        if (!references.length) {
            box.hidden = true;
            box.innerHTML = '';
            return;
        }
        var count = references.reduce(function(total, item) {
            return total + (parseInt(item.count || 0, 10) || 0);
        }, 0);
        box.hidden = false;
        box.innerHTML =
            '<strong>' + escapeHtml(t('media.rename_references_found', { count: count })) + '</strong>' +
            '<ul>' + references.slice(0, 10).map(function(ref) {
                var first = ref.matches && ref.matches[0] ? ref.matches[0] : null;
                var line = first && first.line ? ':' + first.line : '';
                var snippet = first && first.snippet ? '<small>' + escapeHtml(first.snippet) + '</small>' : '';
                return '<li><span>' + escapeHtml(ref.file + line) + '</span>' + snippet + '</li>';
            }).join('') + '</ul>' +
            '<p>' + escapeHtml(t('media.rename_references_confirm')) + '</p>' +
            '<button type="button" class="nb-imgmgr-btn nb-imgmgr-btn--primary" data-action="confirm-rename">' + escapeHtml(t('media.rename_confirm_anyway')) + '</button>';
        box.querySelector('[data-action="confirm-rename"]').addEventListener('click', function () {
            submitRename(true);
        });
    }

    function submitRename(confirmReferences) {
        if (!renameTarget || !renameTarget.name) return;
        var dialog = document.getElementById('nb-imgmgr-rename');
        var input = dialog.querySelector('.nb-imgmgr-rename-input');
        var submit = dialog.querySelector('[data-action="submit"]');
        var newName = (input.value || '').trim();
        if (!newName) {
            input.focus();
            return;
        }

        var formData = new FormData();
        formData.append('action', 'rename-media');
        formData.append('type', renameTarget.type || 'image');
        formData.append('filename', renameTarget.name);
        formData.append('newName', newName);
        formData.append('scanReferences', dialog.querySelector('.nb-imgmgr-rename-scan').checked ? '1' : '0');
        formData.append('confirmReferences', confirmReferences ? '1' : '0');
        formData.append('csrf_token', config.csrfToken);

        submit.disabled = true;
        fetch(config.apiUrl, { method: 'POST', body: formData })
            .then(function (r) { return r.json(); })
            .then(function (result) {
                if (result.success) {
                    var oldPath = renameTarget.path;
                    config.showToast(t('media.file_renamed'), 'success');
                    if (state.selectedPath === renameTarget.path && result.data && result.data.path) {
                        state.selectedPath = result.data.path.replace(/^\.\.\//, '/');
                    }
                    state.selectedPaths = state.selectedPaths.map(function(path) {
                        return path === oldPath && result.data && result.data.path
                            ? result.data.path.replace(/^\.\.\//, '/')
                            : path;
                    });
                    closeRenameDialog();
                    loadImages();
                    return;
                }
                if (result.data && result.data.requiresConfirmation) {
                    pendingRename = result.data;
                    renderRenameReferences(result.data.references || []);
                    return;
                }
                config.showToast(result.message || t('toast.error'), 'error');
            })
            .catch(function (err) {
                config.showToast(err.message || t('toast.error'), 'error');
            })
            .finally(function () {
                submit.disabled = false;
            });
    }

    // ============================================================
    // PUBLIC API
    // ============================================================
    window.NbImageManager = {
        init: function (options) {
            Object.assign(config, options || {});
        },
        open: open,
        mount: mount,
        preview: function (path, name) {
            var item = state.data.find(function (entry) { return entry.path === path; });
            openLightbox(item || path, name || path);
        },
        detectTransparency: detectTransparency,
        close: close,
        confirmSelection: confirmSelection,
        refresh: function () {
            if (!document.getElementById('nb-imgmgr-modal')) return;
            updateModeUI();
            updateTypeUI();
            filterAndRender();
        },
    };
})();
