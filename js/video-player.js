/** Click-to-load external video. No cookies, storage, thumbnails or eager requests. */
(function () {
    'use strict';
    if (window.NibblyVideo) return;

    function validSource(src) {
        if (typeof src !== 'string' || /\s/.test(src)) return false;
        return /^https:\/\/www\.youtube-nocookie\.com\/embed\/[A-Za-z0-9_-]{11}$/.test(src)
            || /^https:\/\/player\.vimeo\.com\/video\/[0-9]+(?:\?h=[A-Za-z0-9]+)?$/.test(src)
            || /^https:\/\/w\.soundcloud\.com\/player\/\?url=https?(?:%3A|%3a|:)(?:%2F%2F|%2f%2f|\/\/)[^\s"'<>]+$/.test(src);
    }

    // Also used by the inline editor: typing a video ID never loads the provider.
    function create(src, title, labels) {
        if (!validSource(src)) return null;
        const wrapper = document.createElement('div');
        wrapper.className = 'video-container video-container-framed nb-video';
        const placeholder = document.createElement('div');
        placeholder.className = 'nb-video-placeholder';
        placeholder.dataset.nbVideoSrc = src;
        placeholder.dataset.nbVideoTitle = title;
        const heading = document.createElement('p');
        heading.className = 'nb-video-title';
        heading.textContent = title;
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'nb-video-load';
        button.dataset.nbVideoLoad = '';
        button.textContent = labels.load;
        const notice = document.createElement('p');
        notice.className = 'nb-video-notice';
        notice.textContent = labels.notice;
        placeholder.append(heading, button, notice);
        wrapper.append(placeholder);
        return wrapper;
    }

    document.addEventListener('click', function (event) {
        const button = event.target instanceof Element ? event.target.closest('[data-nb-video-load]') : null;
        const placeholder = button && button.closest('.nb-video-placeholder');
        if (!placeholder || !validSource(placeholder.dataset.nbVideoSrc || '')) return;
        const frame = document.createElement('iframe');
        frame.title = placeholder.dataset.nbVideoTitle || 'Video';
        frame.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
        frame.allowFullscreen = true;
        frame.referrerPolicy = 'no-referrer';
        frame.tabIndex = 0;
        if (placeholder.dataset.nbEmbedHeight) {
            const rawHeight = String(placeholder.dataset.nbEmbedHeight).trim();
            if (/^\d+(?:\.\d+)?(?:px|rem|em|vh|%)?$/.test(rawHeight)) {
                const numeric = /^\d+$/.test(rawHeight) ? rawHeight : (rawHeight.endsWith('px') ? String(parseInt(rawHeight, 10)) : '');
                if (numeric) frame.height = numeric;
                frame.style.height = /^\d+$/.test(rawHeight) ? rawHeight + 'px' : rawHeight;
            }
        }
        frame.src = placeholder.dataset.nbVideoSrc;
        placeholder.replaceWith(frame);
        frame.focus();
    });

    window.NibblyVideo = { create: create };
})();
