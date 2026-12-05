/** Click-to-load external video. No cookies, storage, thumbnails or eager requests. */
(function () {
    'use strict';
    if (window.NibblyVideo) return;

    function validSource(src) {
        if (typeof src !== 'string' || /\s/.test(src)) return false;
        return /^https:\/\/www\.youtube-nocookie\.com\/embed\/[A-Za-z0-9_-]{11}$/.test(src)
            || /^https:\/\/player\.vimeo\.com\/video\/[0-9]+(?:\?h=[A-Za-z0-9]+(?:&dnt=1)?|\?dnt=1)?$/.test(src)
            || /^https:\/\/w\.soundcloud\.com\/player\/\?url=https?(?:%3A|%3a|:)(?:%2F%2F|%2f%2f|\/\/)[^\s"'<>]+$/.test(src)
            || /^https:\/\/open\.spotify\.com\/embed\/(?:track|album|playlist|artist|episode|show)\/[A-Za-z0-9]+$/.test(src)
            || /^https:\/\/player-widget\.mixcloud\.com\/widget\/iframe\/\?hide_cover=1&light=0&feed=%2F[\w.-]+%2F[\w.-]+%2F$/.test(src)
            || /^https:\/\/www\.dailymotion\.com\/embed\/video\/[A-Za-z0-9]+$/.test(src);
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

    function resolveVideoEmbedUrl(raw) {
        const val = String(raw || '').trim();
        if (!val) return '';

        const vimeoMatch = val.match(/^(?:(?:https?:)?\/\/)?(?:www\.|player\.)?vimeo\.com\/(?:video\/|channels\/[^/]+\/|groups\/[^/]+\/videos\/)?(\d{5,12})(?:\/([a-f0-9]+))?(?:\?([^#]*))?(?:#.*)?$/i)
            || val.match(/^vimeo:(\d{5,12})(?:\/([a-f0-9]+))?$/i);
        if (vimeoMatch) {
            const id = vimeoMatch[1];
            let hash = vimeoMatch[2] || '';
            if (!hash && vimeoMatch[3]) {
                try {
                    const hParam = new URLSearchParams(vimeoMatch[3]).get('h') || '';
                    if (/^[a-f0-9]+$/i.test(hParam)) hash = hParam;
                } catch (_) {}
            }
            return `https://player.vimeo.com/video/${id}${hash ? '?h=' + hash + '&dnt=1' : '?dnt=1'}`;
        }

        const ytMatch = val.match(/(?:youtube(?:-nocookie)?\.com\/(?:watch\?(?:[^#]*&)?v=|embed\/|shorts\/|live\/)|youtu\.be\/)([A-Za-z0-9_-]{11})/i)
            || val.match(/^youtube:([A-Za-z0-9_-]{11})$/i);
        if (ytMatch) {
            return `https://www.youtube-nocookie.com/embed/${ytMatch[1]}`;
        }

        if (/^[A-Za-z0-9_-]+$/.test(val)) {
            return `https://www.youtube-nocookie.com/embed/${val}`;
        }

        return '';
    }

    function editorPreview(raw, translate) {
        const src = resolveVideoEmbedUrl(raw);
        if (!src) return null;
        const provider = src.startsWith('https://player.vimeo.com/') ? 'Vimeo' : 'YouTube';
        return create(src, provider + '-Video', {
            load: translate('video.load_youtube').replace('YouTube', provider),
            notice: translate('video.youtube_notice').replace('YouTube', provider)
        });
    }

    window.NibblyVideo = { create: create, editorPreview: editorPreview };
})();
