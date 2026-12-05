/* Turns media, headings, quotes and lists inside one text block into blocks of their own.
   Runs only on an explicit toolbar action and leaves everything it does not recognise in the text. */
(() => {
    'use strict';
    const fallback = { label: 'Detect blocks', empty: 'No matching elements found in this text block.' };
    const t = key => (window.NB_LANG || {})['block_detect.' + key] || fallback[key];
    const label = () => t('label');
    const emptyMessage = () => t('empty');
    // Sites add their own providers: register(type, (url, title) => block | null).
    const detectors = [];
    // randomUUID exists only in secure contexts; sites served over plain HTTP still need ids
    const uid = () => crypto.randomUUID ? crypto.randomUUID() : Date.now().toString(36) + Math.random().toString(36).slice(2, 10);
    const icon = '<svg class="nb-format-icon" width="15" height="16" style="width:15px;height:16px;flex:none" viewBox="0 0 15.34 16.33" fill="none" stroke="currentColor" stroke-width="1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path vector-effect="non-scaling-stroke" d="M.51,1.11h5.65M.51,3.54h5.65M.51,5.97h3.22"/><rect vector-effect="non-scaling-stroke" x="8.76" y=".51" width="6.08" height="6.08" rx="1.22" ry="1.22"/><path vector-effect="non-scaling-stroke" d="M9.29,5.69l1.86-1.86,2.59,2.59"/><path vector-effect="non-scaling-stroke" d="M9.7,14.3v-4.65l5.13-.86v4.65"/><circle vector-effect="non-scaling-stroke" cx="8.18" cy="14.3" r="1.52"/><circle vector-effect="non-scaling-stroke" cx="13.32" cy="13.44" r="1.52"/><path vector-effect="non-scaling-stroke" d="M.68,9.09l4.86,2.84L.68,14.76v-5.67Z"/></svg>';
    function button(action) {
        const b = document.createElement('button');
        b.type = 'button'; b.className = 'nb-block-detect'; b.innerHTML = icon;
        b.title = b.dataset.editorTooltip = label(); b.setAttribute('aria-label', label());
        b.addEventListener('mousedown', event => event.preventDefault());
        b.addEventListener('click', event => { event.preventDefault(); event.stopPropagation(); action(); });
        return b;
    }
    function webUrl(raw) {
        if (!raw || /[\s<>"\\]/.test(raw.trim())) return null;
        try {
            const url = new URL(raw, location.origin + '/');
            return /^https?:$/.test(url.protocol) && !url.username && !url.password ? url : null;
        } catch { return null; }
    }
    function asset(raw) {
        const url = webUrl(raw);
        if (!url || /^([?#]|$)/.test(raw.trim())) return '';
        return url.origin === location.origin ? url.pathname + url.search + url.hash : url.href;
    }
    function mediaLink(raw, title = '') {
        const url = webUrl(raw);
        if (!url) return null;
        for (const detect of detectors) {
            const found = detect(url, title);
            if (found) return found;
        }
        const host = url.hostname.replace(/^(www\.|m\.)/, ''), path = url.pathname;
        const parts = path.split('/').filter(Boolean);
        if (['youtu.be','youtube.com','youtube-nocookie.com'].includes(host)) {
            const id = host === 'youtu.be' ? parts[0] : path === '/watch' ? url.searchParams.get('v') :
                ['embed','shorts','live'].includes(parts[0]) ? parts[1] : '';
            return /^[\w-]{11}$/.test(id || '') ? {type:'youtube', videoId:id, title} : null;
        }
        if (['vimeo.com','player.vimeo.com'].includes(host) && /^\/(?:video\/|channels\/[^/]+\/|groups\/[^/]+\/videos\/)?\d{5,12}(?:\/[a-f0-9]+)?\/?$/i.test(path)) {
            return {type:'youtube', videoId:url.href.replace(/\/(?=[?#]|$)/,''), title};
        }
        if (host === 'w.soundcloud.com' && /^\/player\/?$/.test(path)) {
            const track = webUrl(url.searchParams.get('url'));
            if (!track || !['api.soundcloud.com','soundcloud.com','www.soundcloud.com'].includes(track.hostname)) return null;
            return mediaLink(track.href, title);
        }
        if (host === 'api.soundcloud.com' && /^\/tracks\/\d+\/?$/.test(path)) return {type:'soundcloud',trackId:parts[1],url:url.href,title};
        if (host === 'soundcloud.com' && parts.length >= 2 && !['discover','search','you','stream'].includes(parts[0])) return {type:'soundcloud',url:url.href, title};
        if (host === 'on.soundcloud.com' && parts.length === 1) return {type:'soundcloud',url:url.href,title};
        const spotify = host === 'open.spotify.com' && path.match(/^\/(?:intl-[a-z-]+\/)?(?:embed\/)?(track|album|playlist|artist|episode|show)\/([a-zA-Z0-9]+)\/?$/);
        if (spotify) return {type:'embed',title,url:'https://open.spotify.com/'+spotify[1]+'/'+spotify[2]};
        if (['mixcloud.com','player-widget.mixcloud.com'].includes(host)) {
            const feed = path.startsWith('/widget/iframe') ? url.searchParams.get('feed') : path;
            const parsed = feed && webUrl(feed.startsWith('/') && !feed.startsWith('//') ? 'https://www.mixcloud.com' + feed : feed);
            if (parsed && ['www.mixcloud.com','mixcloud.com'].includes(parsed.hostname) && /^\/[\w.-]+\/[\w.-]+\/?$/.test(parsed.pathname)) return {type:'embed',title,url:'https://www.mixcloud.com'+parsed.pathname};
        }
        const daily = ['dai.ly','dailymotion.com'].includes(host) && path.match(host === 'dai.ly' ? /^\/([a-z0-9]+)\/?$/i : /^\/(?:embed\/)?video\/([a-z0-9]+)(?:_[^/]*)?\/?$/i);
        if (daily) return {type:'embed',title,url:'https://www.dailymotion.com/video/'+daily[1]};
        if (/\.(mp3|m4a|aac|ogg|oga|wav|flac|opus)$/i.test(path)) return {type:'audio',src:asset(raw),title};
        if (/\.(jpe?g|png|gif|webp|avif|svg)$/i.test(path)) return {type:'image',src:asset(raw),alt:title,lightbox:true};
        return null;
    }
    // Preserve recognized iframe URLs through the existing rich-text sanitizer. Only inert links
    // enter the editable DOM. Conversion into a playable block is a separate editorial action.
    function preserveEmbeds(fragment) {
        for (const frame of fragment.querySelectorAll('iframe[src]')) {
            const raw = frame.getAttribute('src');
            if (!mediaLink(raw)) continue;
            const a = document.createElement('a');
            a.href = webUrl(raw).href; a.textContent = a.href;
            if (frame.title) a.title = frame.title;
            frame.replaceWith(a);
        }
    }
    function imageBlock(img, figure) {
        const src = asset(img.getAttribute('src') || img.getAttribute('data-src'));
        if (!src) return null;
        const caption = figure?.querySelector('figcaption');
        const credit = caption?.querySelector('.block-image__credit');
        const copy = caption?.cloneNode(true); copy?.querySelector('.block-image__credit')?.remove();
        const block = {type:'image',src,alt:img.getAttribute('alt') || '',caption:copy?.textContent.trim() || '',credit:credit?.textContent.trim() || '',lightbox:false};
        const a = img.closest('a[href]');
        if (a) {
            const link = asset(a.getAttribute('href'));
            if (!link) return null;
            block.lightbox = link === src;
            if (!block.lightbox) { block.link = link; block.linkTarget = a.target; block.linkRel = a.rel; }
        }
        return block;
    }
    const urlPattern = /(?:https?:\/\/|www\.)[^\s<>"\u00a0\[\]]+/gi;
    const trimUrl = value => value.replace(/[.,;:!?)}\]]+$/, '');
    function textMedia(value) {
        const raw = trimUrl(value);
        return mediaLink(raw.startsWith('www.') ? 'https://'+raw : raw);
    }
    function hasMedia(node) {
        return !!node.querySelector('img,iframe,audio') ||
            [...node.querySelectorAll('a[href]')].some(a => mediaLink(a.getAttribute('href'))) ||
            [...node.textContent.matchAll(urlPattern)].some(match => textMedia(match[0]));
    }
    const meaningful = fragment => !!fragment.textContent.trim() || !!fragment.querySelector('img,audio,video,iframe,hr,table,[id],br+br');
    function split(block, allowed) {
        if (block?.type !== 'text') return null;
        const template = document.createElement('template'); template.innerHTML = block.content || '';
        const root = template.content, hits = [];
        function mark(node, result) {
            if (!result || !allowed.includes(result.type)) return false;
            const marker = document.createComment('media'); node.replaceWith(marker); hits.push({marker,result}); return true;
        }
        function scan(node) {
            if (node.nodeType === Node.TEXT_NODE) {
                const shortcode = /^\s*\[embed(?:\s[^\]]*)?\]\s*(https?:\/\/[^\s[\]]+)\s*\[\/embed\]\s*$/i.exec(node.data);
                if (shortcode && mark(node, mediaLink(shortcode[1]))) return;
                for (const match of node.data.matchAll(urlPattern)) {
                    const raw = trimUrl(match[0]);
                    const result = textMedia(raw);
                    if (!result || !allowed.includes(result.type)) continue;
                    const start = node.splitText(match.index), end = start.splitText(raw.length);
                    mark(start,result); scan(end); break;
                }
                return;
            }
            if (node.nodeType !== Node.ELEMENT_NODE) return;
            const tag = node.tagName;
            if (['SCRIPT','STYLE','PRE','CODE','TEXTAREA','TABLE','SVG','VIDEO','PICTURE'].includes(tag)) return;
            if (node.matches('.wp-block-gallery,.gallery,figure.block-gallery')) {
                const imgs = [...node.querySelectorAll('img')];
                const images = imgs.map(img => imageBlock(img, img.closest('figure') === node ? null : img.closest('figure')));
                const rest = node.cloneNode(true); rest.querySelectorAll('img,figure > figcaption').forEach(el => el.remove());
                if (imgs.length > 1 && images.every(img => img && !img.link) && !rest.textContent.trim() && !node.querySelector(':scope > figcaption') &&
                    mark(node,{type:'gallery',layout:'grid',images:images.map(({src,alt,caption,credit})=>({src,alt,caption,credit}))})) return;
            }
            if (tag === 'FIGURE' && node.querySelectorAll('img').length === 1) {
                const rest = node.cloneNode(true); rest.querySelectorAll('img,figcaption').forEach(el=>el.remove());
                if (!meaningful(rest) && !node.querySelector('figcaption a,video,audio,iframe,picture') && mark(node,imageBlock(node.querySelector('img'),node))) return;
            }
            if (tag === 'A') {
                const img = node.querySelector('img:only-child');
                if (img && !node.textContent.trim()) { mark(node,imageBlock(img,null)); return; }
                if (node.children.length && node.querySelector('img,video,audio')) return;
                const raw = node.getAttribute('href'), title = node.textContent.trim();
                const result = mediaLink(raw, node.title || (webUrl(title)?.href === webUrl(raw)?.href ? '' : title));
                if (result && allowed.includes(result.type)) {
                    // Named links inside a sentence also carry editorial text. Retain their label
                    // at precisely that position while the destination becomes a standalone player.
                    if (title && title !== raw && !/^https?:\/\//i.test(title)) node.before(...node.childNodes);
                    mark(node,result);
                }
                return;
            }
            if (tag === 'IMG') { mark(node,imageBlock(node,null)); return; }
            if (tag === 'IFRAME') { mark(node,mediaLink(node.getAttribute('src'),node.title)); return; }
            if (tag === 'AUDIO') {
                const src = asset(node.getAttribute('src') || node.querySelector('source[src]')?.getAttribute('src'));
                if (src) mark(node,{type:'audio',src,title:node.title}); return;
            }
            if (/^H[1-6]$/.test(tag) && !hasMedia(node) && !node.querySelector('a,img,span.footnote') && node.textContent.trim() && mark(node,{type:'heading',level:tag.toLowerCase(),text:node.textContent.trim()})) return;
            if (tag === 'HR' && mark(node,{type:'divider'})) return;
            if (node.matches('.wp-block-spacer') && !meaningful(node) && mark(node,{type:'spacer',height:'md'})) return;
            if (['UL','OL'].includes(tag) && !hasMedia(node) && mark(node,{type:'list',style:tag==='OL'?'numbered':'bullet',content:node.outerHTML})) return;
            if (tag === 'BLOCKQUOTE' && !hasMedia(node) && !node.querySelector('a,img,iframe,audio,ul,ol,strong,em,span.footnote')) {
                const copy=node.cloneNode(true), cite=copy.querySelector('cite');
                const attribution=cite?.textContent.trim() || ''; cite?.remove();
                copy.querySelectorAll('br').forEach(br=>br.replaceWith('\n'));
                copy.querySelectorAll('p').forEach(p=>p.append('\n'));
                if (copy.textContent.trim() && mark(node,{type:'quote',text:copy.textContent.trim(),attribution})) return;
            }
            [...node.childNodes].forEach(scan);
        }
        [...root.childNodes].forEach(scan);
        if (!hits.length) return null;
        const parts = [];
        const seenIds = new Set();
        function addText(fragment) {
            // A DOM Range can clone a partially selected ancestor into both text blocks.
            for (const el of fragment.querySelectorAll('[id]')) {
                if (seenIds.has(el.id)) el.removeAttribute('id');
                else seenIds.add(el.id);
            }
            if (!meaningful(fragment)) return;
            const box = document.createElement('template'); box.content.append(fragment);
            parts.push({type:'text',content:box.innerHTML,style:block.style || ''});
        }
        for (const {marker,result} of hits) {
            const range = document.createRange(); range.setStart(root,0); range.setEndBefore(marker);
            addText(range.extractContents()); marker.remove(); parts.push(result);
        }
        addText(root);
        // Keep the original anchor, block title and optional illustration at the start; never
        // duplicate them on subsequent text fragments or expose parts of a hidden block.
        if (parts[0].type !== 'text' && (block.title || block.image)) parts.unshift({type:'text',content:''});
        return parts.map((part,index) => ({
            ...(index===0 && part.type==='text' ? block : {}),
            ...(block.hidden ? {hidden:true}:{}), ...(block.display ? {display:block.display}:{}),
            ...part, id:index===0 && block.id ? block.id : 'block_'+uid()
        }));
    }
    const types = ['image','gallery','youtube','soundcloud','audio','embed','heading','quote','list','divider','spacer'];
    function dashboard(field, source, bars) {
        const item = field.closest('.section-item[data-type="text"]');
        if (!item || source.dataset.key !== 'content') return;
        const news = item.closest('#newsBlocks-sections,#newsBlocks-aside');
        if (!news && !item.closest('#sectionsLegacyContainer')) return;
        const run = () => {
            const index = Number(item.dataset.index);
            const area = news?.id.replace('newsBlocks-','');
            const list = news ? collectNewsBlocks(area) : currentContent.sections;
            const block = list[index];
            if (!block) return;
            const parts = split({...block,content:source.value}, news ? NEWS_BLOCK_TYPES[area] : types);
            if (!parts) { showToast(emptyMessage()); return; }
            pushUndoSnapshot();
            list.splice(index,1,...parts);
            if (news) renderNewsBlocks(area); else { renderEditor(); setActiveSection(index); }
            markDirty();
        };
        for (const bar of bars) bar.querySelector('.nb-format-check')?.after(button(run));
    }
    function register(type, detect) {
        if (typeof type !== 'string' || typeof detect !== 'function') return;
        if (!types.includes(type)) types.push(type);
        detectors.push(detect);
    }
    window.NbBlockDetect = {button,split,types,emptyMessage,dashboard,preserveEmbeds,register};
})();
