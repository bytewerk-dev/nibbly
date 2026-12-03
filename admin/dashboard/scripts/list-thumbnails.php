// Shared optional featured-image column. Initial settings also cover direct list entry.
window.NbListThumbnails = (() => {
    const initial = <?php echo json_encode($siteSettings['dashboard']['thumbnails'] ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    function enabled(kind) {
        return (currentSettings?.dashboard?.thumbnails?.[kind] ?? initial[kind] ?? true) !== false;
    }
    function header(kind) {
        if (!enabled(kind)) return '';
        return '<th scope="col" class="nb-list-image-col">' + escapeHtml(t('lists.image')) + '</th>';
    }
    function cell(kind, image) {
        if (!enabled(kind)) return '';
        const td = document.createElement('td');
        td.className = 'nb-list-image-col';
        const frame = document.createElement('span');
        frame.className = 'nb-list-thumbnail';
        frame.setAttribute('aria-hidden', 'true');
        frame.title = t('lists.no_image');
        frame.innerHTML = icon('image', 20, '1.5');
        let source = typeof image === 'string' ? image : image?.src;
        source = typeof source === 'string' ? source.trim() : '';
        // Accept site-relative assets and HTTP(S) images; never executable URL schemes.
        if (source && !/[\\\x00-\x1f]/.test(source) && !source.startsWith('//') &&
            (!/^[a-z][a-z0-9+.-]*:/i.test(source) || /^https?:\/\//i.test(source))) {
            const img = document.createElement('img');
            img.className = 'nb-list-thumbnail__image';
            img.alt = ''; img.width = 48; img.height = 48;
            img.loading = 'lazy'; img.decoding = 'async';
            img.src = /^https?:\/\//i.test(source) ? source : '../' + source.replace(/^\/+/, '');
            frame.title = '';
            frame.appendChild(img);
        }
        td.appendChild(frame);
        return td.outerHTML;
    }
    function setHeader(row, kind) {
        row.querySelector('.nb-list-image-col')?.remove();
        row.insertAdjacentHTML('afterbegin', header(kind));
    }
    document.addEventListener('error', event => {
        const img = event.target;
        if (img instanceof HTMLImageElement && img.classList.contains('nb-list-thumbnail__image')) {
            img.parentElement.title = t('lists.no_image');
            img.remove();
        }
    }, true);
    return { enabled, header, cell, setHeader };
})();
