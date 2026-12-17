/* Shared saved-page tools for the dashboard and visual editor. No AI action writes automatically. */
(function () {
    'use strict';
    const t = key => (window.NB_LANG || {})['page_tools.' + key] || key;
    const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    let active = null;
    const toolsLabel = () => t('open_tools');
    const token = () => window.NB_PAGE_TOOLS_HOST?.csrf || document.querySelector('meta[name="csrf-token"]')?.content || '';
    const apiUrl = () => window.NB_ADMIN_API_URL || window.NB_PAGE_TOOLS_HOST?.api || 'api.php';
    async function request(action, params = {}, read = false) {
        const body = new URLSearchParams({action, ...params, csrf_token: token()});
        const response = await fetch(apiUrl() + (read ? '?' + body : ''), read ? {cache:'no-store'} : {method:'POST', body});
        const result = await response.json();
        if (!result.success) throw new Error(result.message || t('error'));
        return result.data;
    }
    function field(key, label, value, multiline = false, extra = '') {
        return `<label class="nb-pt-field"><span>${esc(t(label))}</span>${multiline ? `<textarea rows="3" data-meta="${key}" ${extra}>${esc(value)}</textarea>` : `<input data-meta="${key}" value="${esc(value)}" ${extra}>`}</label>`;
    }
    const button = (action, label, extra = '') => `<button type="button" class="nb-btn nb-btn--${['seo','save','save-seo','use-seo','apply-review'].includes(action) ? 'primary' : 'secondary'}" data-action="${action}" ${extra}>${esc(t(label))}</button>`;
    const summary = key => `<summary><svg class="nb-pt-chevron" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m9 5 7 7-7 7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>${esc(t(key))}</summary>`;
    const newsLabel = key => (window.NB_LANG || {})['news.' + key] || key;
    const clocks = new Map();
    function publicationInstant(date, time, zone) {
        const wall = date + 'T' + (time || '00:00') + ':00Z';
        const target = Date.parse(wall);
        if (!Number.isFinite(target)) return NaN;
        if (!clocks.has(zone)) clocks.set(zone, new Intl.DateTimeFormat('sv-SE', {
            timeZone:zone, year:'numeric', month:'2-digit', day:'2-digit', hour:'2-digit', minute:'2-digit', hourCycle:'h23'
        }));
        const asLocal = instant => {
            const parts = Object.fromEntries(clocks.get(zone).formatToParts(instant).map(p => [p.type, p.value]));
            return Date.parse(parts.year + '-' + parts.month + '-' + parts.day + 'T' + parts.hour + ':' + parts.minute + ':00Z');
        };
        // Try the offsets on both sides of the selected date. A skipped minute has no
        // match; in a repeated hour the later instant matches the server's policy.
        const day = 86400000;
        const candidates = [target - day, target + day].map(sample => target - (asLocal(sample) - sample));
        const matches = candidates.filter(instant => asLocal(instant) === target);
        return matches.length ? Math.max(...matches) : NaN;
    }
    function updatePublication(date, time, draft, saveButton, hint, saveLabel, draftButton, zone) {
        clearTimeout(hint.releaseTimer);
        time.disabled = !date.value || !!time.closest('.nb-page-tools.is-busy');
        const instant = publicationInstant(date.value, time.value, zone);
        const invalid = date.value && !Number.isFinite(instant);
        time.setCustomValidity(invalid ? newsLabel('invalid_schedule') : '');
        const delay = instant - Date.now();
        const scheduled = delay > 0;
        draftButton.hidden = !scheduled || !draft.checked;
        const label = scheduled ? newsLabel('schedule') : saveLabel;
        if (saveButton.textContent !== label) saveButton.textContent = label;
        let notice = '';
        if (scheduled) {
            const day = new Intl.DateTimeFormat(document.documentElement.lang || 'de', {
                timeZone:zone, day:'2-digit', month:'2-digit', year:'numeric'
            }).format(instant);
            notice = newsLabel(draft.checked ? 'schedule_draft' : 'schedule_notice').replace('{date}', day).replace('{time}', time.value || '00:00').replace('{zone}', zone);
        }
        if (hint.textContent !== notice) hint.textContent = notice;
        hint.hidden = !notice;
        if (scheduled) hint.releaseTimer = setTimeout(() => {
            if (!date.isConnected || !hint.isConnected) return;
            if (active?.root.contains(hint)) syncSaveButtons(active);
            else updatePublication(date, time, draft, saveButton, hint, saveLabel, draftButton, zone);
        }, Math.min(delay + 1, 2147483647));
    }
    const isFuture = (date, time, zone) => publicationInstant(date, time, zone) > Date.now();
    // Shared by the writing view and the visual editor. Keep generated filenames short enough for backups.
    function slugFromTitle(title) {
        const letters = {ä:'ae', ö:'oe', ü:'ue', ß:'ss', æ:'ae', ø:'o', œ:'oe', ł:'l', đ:'d', ı:'i'};
        return String(title || '').normalize('NFC').toLowerCase()
            .replace(/[äöüßæøœłđı]/g, ch => letters[ch])
            .normalize('NFKD').replace(/[\u0300-\u036f]/g, '')
            .replace(/[^a-z0-9]+/g, '-').replace(/^-/, '').slice(0, 180).replace(/-$/, '');
    }
    window.NbNewsPublication = {update: updatePublication, isFuture, slugFromTitle};
    window.updateNewsSchedule?.();

    function articlePanel(data) {
        const input = (name, label, type='text', attrs='') => `<label class="nb-pt-field"><span>${esc(newsLabel(label).replace('{zone}', data.timezone))}</span><input data-news-setting="${name}" type="${type}" value="${esc(data[name])}" ${attrs}></label>`;
        const choices = new Map(data.choices.map(row => [row.slug, row.name]));
        data.categories.forEach(slug => { if (!choices.has(slug)) choices.set(slug, slug); });
        return `<section data-panel="article" hidden><div class="nb-pt-settings-grid"><div class="nb-pt-box"><h3>${esc(newsLabel('writing_settings'))}</h3>
            ${input('slug','post_slug','text','required pattern="[a-z0-9]+(-[a-z0-9]+)*"')}
            <button type="button" class="nb-news-slug-action" data-action="slug-from-title">${esc(newsLabel('slug_from_title'))}</button>
            <p class="nb-pt-field-help" data-slug-notice role="status" hidden>${esc(newsLabel('slug_change_notice'))}</p>
            ${input('date','post_date','date',data.date ? 'required' : '')}
            ${input('publishTime','publish_time','time','step="60"')}
            <p class="nb-pt-field-help" data-news-schedule aria-live="polite" hidden></p>${input('author','post_author')}
            <label class="nb-pt-field"><span>${esc(newsLabel('url'))}</span><output data-news-url></output></label>
            <label class="nb-pt-article-draft"><input type="checkbox" data-news-setting="hidden" ${data.hidden ? 'checked' : ''}>${esc(newsLabel('draft'))}</label></div>
            <div class="nb-pt-box"><h3>${esc(newsLabel('taxonomy_title'))}</h3><fieldset><legend>${esc(newsLabel('post_categories'))}</legend>
            <div class="nb-pt-article-options">${[...choices].map(([slug, name]) => `<label><input type="checkbox" data-news-category value="${esc(slug)}" ${data.categories.includes(slug) ? 'checked' : ''}>${esc(name)}</label>`).join('')}</div></fieldset>
            ${input('tags','post_tags')}<p class="nb-pt-field-help">${esc(newsLabel('post_tags_hint'))}</p>
            ${input('flags','post_flags')}<p class="nb-pt-field-help">${esc(newsLabel('post_flags_hint'))}</p></div></div></section>`;
    }
    function articleValues(state) {
        const values = {};
        for (const input of state.root.querySelectorAll('[data-news-setting]')) {
            const key = input.dataset.newsSetting;
            values[key] = input.type === 'checkbox' ? input.checked : ['tags','flags'].includes(key)
                ? input.value.split(',').map(s => s.trim()).filter(Boolean) : input.value;
        }
        const checked = [...state.root.querySelectorAll('[data-news-category]:checked')].map(el => el.value);
        // The first category drives the article navigation. Keep existing selections in their saved order.
        values.categories = [...new Set([...state.data.newsSettings.categories.filter(slug => checked.includes(slug)), ...checked])];
        return values;
    }
    function articlePatch(state) {
        if (!state.articleBaseline) return {};
        return Object.fromEntries(Object.entries(articleValues(state)).filter(([key,value]) =>
            JSON.stringify(value) !== JSON.stringify(state.articleBaseline[key])));
    }
    function syncArticle(state) {
        const panel = state.root.querySelector('[data-panel="article"]');
        if (!panel) return;
        const field = name => panel.querySelector(`[data-news-setting="${name}"]`);
        const date = field('date'), time = field('publishTime');
        const [year='0000',month='00',day='00'] = date.value ? date.value.split('-') : [];
        const path = state.data.newsSettings.pattern.replace('{yyyy}', year).replace('{mm}', month)
            .replace('{dd}', day).replace('{slug}', field('slug').value || '…');
        panel.querySelector('[data-news-url]').textContent = path;
        const suggested = slugFromTitle(state.data.title);
        panel.querySelector('[data-action="slug-from-title"]').disabled = !suggested || field('slug').value === suggested;
        panel.querySelector('[data-slug-notice]').hidden = state.data.newsSettings.hidden || field('slug').value === state.data.newsSettings.slug;
        const save = state.root.querySelector('[data-action=save]'), draftSave = state.root.querySelector('[data-action=save-draft]');
        const hint = panel.querySelector('[data-news-schedule]');
        if (panel.hidden) {
            clearTimeout(hint.releaseTimer);
            draftSave.hidden = true;
            if (save.textContent !== t('save')) save.textContent = t('save');
            return false;
        }
        updatePublication(date, time, field('hidden'), save, hint, t('save'), draftSave, state.data.newsSettings.timezone);
        return !draftSave.hidden;
    }
    function target(kind) {
        if (window.NB_PAGE_TOOLS_HOST) return window.NB_PAGE_TOOLS_HOST.target(kind);
        const news = window.__cmsNewsPost && document.querySelector('[data-news-post]')?.getAttribute('data-news-post');
        return {key:news ? 'news:' + news : document.querySelector('meta[name="content-page"]')?.content,
            url:location.href, dirty:window.InlineEditor?.hasUnsavedChanges?.() || false, reload:() => location.reload()};
    }
    // One rendered-heading observation for both the toolbar and the tools dialog.
    async function renderedFacts(dest) {
        if (!dest.url) return '';
        try {
            const url = new URL(dest.url, location.href);
            if (url.origin !== location.origin) return '';
            let doc = document;
            if (window.NB_PAGE_TOOLS_HOST) {
                const response = await fetch(url.href, {cache:'no-store', headers:{'X-Nibbly-Readonly':'1'}});
                if (!response.ok || new URL(response.url).pathname.includes('/admin/')) return '';
                doc = new DOMParser().parseFromString(await response.text(), 'text/html');
            }
            const main = doc.querySelector('main');
            return main ? JSON.stringify({h1Count:main.querySelectorAll('h1').length,
                headings:[...main.querySelectorAll('h1,h2,h3')].slice(0,40).map(el=>el.tagName+': '+el.textContent.trim().slice(0,160))}) : '';
        } catch (_) { return ''; }
    }
    let dashboardHealthRequest = 0;
    async function refreshDashboardHealth(kind = 'page') {
        const host = window.NB_PAGE_TOOLS_HOST;
        const dest = target(kind);
        if (!host || !dest?.key) return;
        const requestId = ++dashboardHealthRequest;
        try {
            const rendered = await renderedFacts(dest);
            const data = await request('load-page-tools', {contentPage:dest.key, rendered});
            // A slower request for another page or an older saved revision must not win.
            if (requestId === dashboardHealthRequest && target(kind)?.key === dest.key) {
                host.updateHealth?.(dest.key, data.health);
            }
        } catch (_) { /* Keep the stored assessment if the rendered page is unavailable. */ }
    }
    function syncVisualHealth(h, dest) {
        if (window.NB_PAGE_TOOLS_HOST) {
            ++dashboardHealthRequest;
            window.NB_PAGE_TOOLS_HOST.updateHealth?.(dest?.key, h);
            return;
        }
        window.NB_SEO_HEALTH = h;
        const badge = document.querySelector('#admin-bar .admin-bar-seo');
        if (!badge) return;
        const status = ['green','yellow','red'].includes(h.status) ? h.status : 'yellow';
        for (const value of ['green','yellow','red']) badge.classList.toggle('admin-bar-seo--'+value, value===status);
        badge.removeAttribute('aria-busy');
        badge.setAttribute('aria-label', [h.label, `${Number(h.score)}/100`, ...(h.issues || [])].join('. '));
        badge.querySelector('.admin-bar-seo-label').textContent = h.label;
        badge.querySelector('.admin-bar-seo-score').textContent = `${Number(h.score)}/100`;
        badge.querySelector('.admin-bar-seo-popover').innerHTML = `<strong>${esc(h.label)}</strong><ul>${(h.issues || []).map(issue=>`<li>${esc(issue)}</li>`).join('')}</ul>`;
    }
    async function refreshVisualHealth(badge) {
        const dest = target('visual');
        if (!dest?.key) return;
        badge.setAttribute('aria-busy', 'true');
        badge.querySelector('.admin-bar-seo-score').textContent = '…';
        try {
            const rendered = await renderedFacts(dest);
            const data = await request('load-page-tools', {contentPage:dest.key, rendered});
            // An open dialog will publish its own, possibly newer result.
            if (!active) syncVisualHealth(data.health);
        } catch (_) {
            if (!active && window.NB_SEO_HEALTH) syncVisualHealth(window.NB_SEO_HEALTH);
        }
    }
    function message(state, text, error = false) {
        if (!state.root.isConnected) return;
        const el = state.root.querySelector('.nb-pt-status');
        el.textContent = text; el.classList.toggle('is-error', error);
    }
    function metadataValue(state, path) {
        const [group, key] = path.split('.');
        const raw = key ? state.data?.metadata?.[group]?.[key] : state.data?.metadata?.[group];
        if (group === 'seo' && !String(raw ?? '').trim() && key in (state.data?.effectiveSeo || {})) return state.data.effectiveSeo[key];
        return raw ?? '';
    }
    function automaticSeoHints(state) {
        state.root.querySelectorAll('[data-meta^="seo."]').forEach(input=>{
            const key=input.dataset.meta.slice(4), raw=state.data?.metadata?.seo?.[key];
            const fallback=state.data?.effectiveSeo?.[key];
            const automatic=!String(raw ?? '').trim() && !!fallback && input.value===fallback;
            let hint=input.parentElement.querySelector('.nb-pt-auto-value');
            if(automatic && !hint){hint=document.createElement('small');hint.className='nb-pt-auto-value';input.parentElement.append(hint);}
            if(hint){hint.hidden=!automatic;hint.textContent=t('automatic_'+key);}
        });
    }
    function metadataPatch(state) {
        const patch = {};
        state.root.querySelectorAll('[data-meta]').forEach(input => {
            const [group, key] = input.dataset.meta.split('.');
            const old = metadataValue(state,input.dataset.meta);
            if (input.value === String(old ?? '')) return;
            if (key) (patch[group] ||= {})[key] = input.value;
            else patch[group] = input.value;
        });
        return patch;
    }
    function hasMetadataChanges(state) {
        return Object.keys(metadataPatch(state)).length > 0 || Object.keys(articlePatch(state)).length > 0;
    }
    function syncSaveButtons(state) {
        automaticSeoHints(state);
        const offerPlan = syncArticle(state);
        const dirty = hasMetadataChanges(state);
        state.root.querySelector('[data-action=save]').hidden = ['proofread','formatting','newsletter'].includes(state.root.querySelector('[aria-selected=true][data-tab]')?.dataset.tab) && !dirty;
        state.root.querySelectorAll('[data-action=save],[data-action=save-draft],[data-action=save-seo]').forEach(button => {
            button.disabled = state.busy || !(dirty || (offerPlan && button.dataset.action === 'save'));
        });
    }
    function close(state) {
        if (state.writing) return;
        if (hasMetadataChanges(state) && !window.confirm(t('discard'))) return;
        state.root.remove(); active = null;
        document.removeEventListener('keydown', state.keydown, true);
        for (const [el, inert] of state.background) if (el.isConnected) el.inert = inert;
        document.body.style.overflow = state.overflow;
        if (state.changed) state.target.reload();
        else state.opener?.focus();
    }
    function choosePanel(state, name) {
        if (state.target.dirty && name !== 'formatting') return;
        if (!window.NbFormatReview && name === 'formatting') name = state.data?.ai === false ? 'seo' : 'proofread';
        if (state.data?.ai === false && name === 'proofread') name = 'seo';
        if (name === 'newsletter' && !state.mailPanel) return;
        if (!['proofread', 'seo', 'image', 'formatting', 'article', 'newsletter'].includes(name) || (name === 'article' && !state.data?.newsSettings)) name = state.data?.ai === false ? 'seo' : 'proofread';
        if (name === 'newsletter' && state.mailPanel.hidden) {
            window.NbPostMail.open(state.mailPanel, state.target.key.slice(5), request, state.mailDirty);
        }
        state.root.querySelectorAll('[data-panel]').forEach(el => { el.hidden = el.dataset.panel !== name; });
        state.root.querySelectorAll('[data-tab]').forEach(el => {
            el.setAttribute('aria-selected', String(el.dataset.tab === name));
            el.tabIndex = el.dataset.tab === name ? 0 : -1;
        });
        syncSaveButtons(state);
        state.root.querySelector('.nb-pt-body').scrollTop = 0;
    }
    function health(state) {
        const h = state.data.health;
        syncVisualHealth(h, state.target);
        const status = ['green','yellow','red'].includes(h.status) ? h.status : 'yellow';
        state.root.querySelector('.nb-pt-health').innerHTML = `<h3>${esc(t('health_title'))}</h3><span class="nb-pt-score nb-pt-score--${status}"><span class="nb-pt-score-dot" aria-hidden="true"></span><strong>${esc(h.label)}</strong><span>${Number(h.score)}/100</span></span><h4>${esc(t('health_checks'))}</h4><ul>${(h.issues || []).map(x => `<li>${esc(x)}</li>`).join('')}</ul>`;
    }
    function notes(state, area, result) {
        state.root.querySelector(area).innerHTML = `<ul>${(result.notes || []).map(n => `<li>${esc(n)}</li>`).join('')}</ul>${result.truncated ? `<p>${esc(t('truncated'))}</p>` : ''}`;
    }
    function seoNotes(state, result) {
        const area = state.root.querySelector('.nb-pt-seo-notes');
        const items = result?.notes || [];
        state.seoNotes = items;
        const reviewNotes = state.root.querySelector('.nb-pt-proofread-notes');
        reviewNotes.replaceChildren();
        if (items.length) reviewNotes.innerHTML = `<h3>${esc(t('review_notes_title'))}</h3><p>${esc(t('review_notes_hint'))}</p>${items.map((n,i)=>`<label class="nb-pt-note-selection"><input type="checkbox" data-review-note="${i}"><span>${esc(n)}</span></label>`).join('')}`;
        area.replaceChildren();
        if (!items.length && !result?.truncated) return;
        area.innerHTML = `<h3>${esc(t('content_notes'))}</h3><p>${esc(t('content_notes_hint'))}</p>${result.createdAt ? `<small>${esc(t('notes_date'))} ${esc(new Date(result.createdAt).toLocaleString())}</small>` : ''}<ul>${items.map(n=>`<li>${esc(n)}</li>`).join('')}</ul>${result.truncated ? `<p>${esc(t('truncated'))}</p>` : ''}${button('show-proofread','show_proofread')}`;
    }
    function seoProposal(state, stage = 'new') {
        state.seoStage = stage;
        const area = state.root.querySelector('.nb-pt-seo-proposal');
        area.innerHTML = `<h3 tabindex="-1">${esc(t('proposal_'+stage))}</h3><p>${esc(t('proposal_'+stage+'_hint'))}</p><details ${stage === 'new' ? 'open' : ''}>${summary('proposed_fields')}<dl>${Object.entries(state.seo || {}).map(([k,v])=>`<dt>${esc(t('seo_'+k))}</dt><dd>${esc(v)}</dd>`).join('')}</dl></details>${stage === 'new' ? button('use-seo','use_suggestions') : stage === 'fields' ? button('save-seo','save') : ''}`;
    }
    function imagePreview(state) {
        const path = state.root.querySelector('[data-meta="image"]')?.value || '';
        const preview = state.root.querySelector('.nb-pt-image');
        preview.replaceChildren();
        if (path && /^(\/assets\/images\/|assets\/images\/|\.\.\/assets\/images\/)/.test(path)) {
            const img = document.createElement('img'); img.src = path; img.alt = ''; preview.append(img);
        }
        const hint = state.root.querySelector('.nb-pt-missing-image');
        hint.hidden = !!path || !state.data.suggestImage;
    }
    async function save(state, patch, releaseDraft = false) {
        state.writing = true;
        try {
            const news = articlePatch(state);
            if (releaseDraft) news.hidden = false;
            if (Object.keys(news).length) {
                const saved = await request('save-news', {post:JSON.stringify({id:state.data.newsSettings.recordKey}),
                    revision:state.data.revision, settingsPatch:JSON.stringify({news, metadata:patch.metadata || {}})});
                const destination = new URL(saved.url, location.href);
                if (destination.pathname === location.pathname) location.reload();
                else location.assign(destination.href);
                return;
            }
            const data = await request('page-tools-save', {contentPage:state.target.key, withNewsSettings:state.data.newsSettings ? '1' : '', revision:state.data.revision, rendered:state.rendered||'', patch:JSON.stringify(patch)});
            state.data = data; state.changed = true;
            // Keep the form aligned with the actual normalized values returned by the server.
            state.root.querySelectorAll('[data-meta]').forEach(input => { input.value = metadataValue(state,input.dataset.meta); });
            state.changes = []; state.root.querySelector('.nb-pt-review').replaceChildren();
            state.root.querySelector('[data-action="apply-review"]').hidden = true;
            if (patch.metadata && state.seoStage === 'fields') seoProposal(state, 'saved');
            health(state); message(state, t('saved'));
        } finally { state.writing = false; }
    }
    function renderReview(state) {
        state.root.querySelector('.nb-pt-review').innerHTML = state.changes.map((change,i) => `<article class="nb-pt-change"><label class="nb-pt-selection"><input type="checkbox" data-change="${i}" ${change.kind === 'correction' ? 'checked' : ''}><strong>${esc(t(change.kind))}</strong></label><p>${esc(change.reason)}</p><details>${summary('location')}<code>${esc(change.path)}</code></details><div class="nb-pt-diff"><div><small>${esc(t('before'))}</small><p>${esc(change.before)}</p></div><div><small>${esc(t('after'))}</small><p>${esc(change.after)}</p></div></div></article>`).join('');
        state.root.querySelector('[data-action="apply-review"]').hidden = !state.changes.length || !state.data.canApply;
        if (state.skipped?.length) {
            const warning = document.createElement('div'); warning.className = 'nb-pt-box nb-pt-review-warnings';
            warning.innerHTML = `<h3>${esc(t('review_skipped_title'))}</h3><p>${esc(t('review_skipped_hint'))}</p><ul>${state.skipped.map(item=>`<li>${item.before ? `<q>${esc(item.before)}</q> — ` : ''}${esc(t('review_skip_'+item.reason))}</li>`).join('')}</ul>`;
            state.root.querySelector('.nb-pt-review').prepend(warning);
        }
    }
    async function proofread(state) {
        if (hasMetadataChanges(state)) throw new Error(t('save_settings_first'));
        state.changes = []; state.skipped = [];
        state.root.querySelector('.nb-pt-review').replaceChildren();
        const apply = state.root.querySelector('[data-action="apply-review"]'); apply.hidden = true;
        const selectedNotes = [...state.root.querySelectorAll('[data-review-note]:checked')].map(el=>state.seoNotes[Number(el.dataset.reviewNote)]);
        let cursor = 0;
        try {
            do {
                message(state, t('review_progress').replace('{done}',cursor).replace('{total}',state.data.segmentCount));
                const result = await request('page-tools-review',{contentPage:state.target.key,revision:state.data.revision,mode:'proofread',cursor,selectedNotes:JSON.stringify(selectedNotes)});
                if (!state.root.isConnected) return;
                state.changes.push(...result.changes); state.skipped.push(...(result.skipped || [])); cursor = result.next;
            } while (cursor !== null);
        } catch (error) {
            throw new Error(t('review_incomplete') + ' ' + error.message);
        } finally {
            if (state.root.isConnected) renderReview(state);
        }
        message(state, (state.changes.length ? t('review_done').replace('{count}', state.changes.length) : state.skipped.length ? t('review_finished') : t('no_changes')) + (state.skipped.length ? ' ' + t('review_skipped_count').replace('{count}',state.skipped.length) : ''));
    }
    function pickImage(state, key) {
        if (!window.NbImageManager) throw new Error(t('error'));
        window.NbImageManager.init({apiUrl:apiUrl(),csrfToken:token(),t: k => (window.NB_LANG || {})[k] || k,showToast: text => message(state,text)});
        const input = state.root.querySelector(`[data-meta="${key}"]`);
        window.NbImageManager.open(path => {
            input.value = path.replace(/^(\.\.\/)+/, '/'); imagePreview(state); syncSaveButtons(state);
        }, input.value, {types:['image']});
        // The media dialog is a sibling, so it must not inherit our background inertness.
        const modal = document.getElementById('nb-imgmgr-modal');
        if (modal) {
            modal.inert = false;
            const observer = new MutationObserver(() => {
                if (modal.classList.contains('active')) return;
                observer.disconnect();
                if (state.root.isConnected) document.body.style.overflow = 'hidden';
            });
            observer.observe(modal,{attributes:true,attributeFilter:['class']});
        }
    }
    async function generateImage(state) {
        const prompt = state.root.querySelector('#nb-pt-prompt').value.trim();
        if (!prompt) throw new Error(t('prompt_required'));
        const result = await request('ai-generate-image',{prompt,aspectRatio:'16:9',size:'1536x1024',count:'1',filenameHint:'featured-image'});
        if (!result.job?.id) throw new Error(t('error'));
        message(state,t('generating'));
        // Jobs persist independently of this panel; closing it never loses a generated file.
        const run = request('ai-image-job-run',{job_id:result.job.id}).catch(error => { if (state.root.isConnected) message(state,error.message,true); });
        const started = Date.now();
        while (state.root.isConnected && Date.now() - started < 600000) {
            await new Promise(resolve => setTimeout(resolve,2000));
            if (!state.root.isConnected) return;
            const jobs = await request('ai-image-jobs',{open_only:'0',limit:'30'},true);
            const job = jobs.jobs?.find(j => j.id === result.job.id);
            if (job?.status === 'error') throw new Error(job.error || t('error'));
            if (job?.status === 'success') {
                const path = job.result?.path || job.result?.paths?.[0];
                if (!path) throw new Error(t('error'));
                state.generated = path;
                const area = state.root.querySelector('.nb-pt-generated'); area.replaceChildren();
                const img = document.createElement('img'); img.src = path; img.alt = ''; area.append(img);
                area.insertAdjacentHTML('beforeend',button('use-image','use_image'));
                message(state,t('image_ready')); return;
            }
        }
        void run;
        message(state,t('job_pending'));
    }
    async function action(state, name) {
        if (state.busy) return;
        if (name === 'slug-from-title' && state.articleBaseline) {
            const slug = state.root.querySelector('[data-news-setting="slug"]');
            slug.value = slugFromTitle(state.data.title);
            slug.dispatchEvent(new Event('input', {bubbles:true}));
            slug.focus();
            return;
        }
        if (['save','save-seo','save-draft'].includes(name) && state.articleBaseline) {
            const invalid = [...state.root.querySelectorAll('[data-news-setting]')].find(input => !input.validity.valid);
            if (invalid) { choosePanel(state,'article'); invalid.reportValidity(); return; }
        }
        state.busy = true;
        state.root.classList.add('is-busy');
        const controls = [...state.root.querySelectorAll('[data-action],input,textarea,select')];
        controls.forEach(b => b.disabled = true);
        state.root.querySelector('.nb-pt-body').setAttribute('aria-busy','true');
        try {
            if (['save','save-seo','save-draft'].includes(name)) {
                const values = state.articleBaseline ? articleValues(state) : null;
                const releaseDraft = name === 'save' && values?.hidden && isFuture(values.date, values.publishTime, state.data.newsSettings.timezone)
                    && state.root.querySelector('[data-tab=article]')?.getAttribute('aria-selected') === 'true';
                const patch = metadataPatch(state);
                if (releaseDraft || hasMetadataChanges(state)) await save(state,{metadata:patch},releaseDraft);
                else message(state,t('unchanged'));
            } else if (name === 'proofread') await proofread(state);
            else if (name === 'apply-review') {
                if (hasMetadataChanges(state)) throw new Error(t('save_settings_first'));
                const changes = [...state.root.querySelectorAll('[data-change]:checked')].map(el => state.changes[Number(el.dataset.change)]);
                if (!changes.length) throw new Error(t('select_changes'));
                await save(state,{changes});
            } else if (name === 'seo' || name === 'image-prompt') {
                message(state,t('working'));
                if (name === 'seo') {
                    state.root.querySelector('.nb-pt-seo-progress').hidden = false;
                    if (state.seo) {
                        state.root.querySelector('.nb-pt-seo-proposal h3').textContent = t('previous_proposal');
                    }
                }
                const result = await request('page-tools-review',{contentPage:state.target.key,revision:state.data.revision,rendered:state.rendered||'',mode:name});
                if (!state.root.isConnected) return;
                if (name === 'seo') {
                    state.seo = result.seo;
                    seoProposal(state);
                    seoNotes(state, result.seoNotes || result);
                    const heading = state.root.querySelector('.nb-pt-seo-proposal h3');
                    heading.scrollIntoView({block:'start'}); heading.focus({preventScroll:true});
                } else {
                    state.root.querySelector('#nb-pt-prompt').value = result.prompt;
                    state.suggestedAlt = result.alt;
                    notes(state,'.nb-pt-image-notes',result);
                }
                message(state,t('preview_ready'));
            } else if (name === 'use-seo') {
                Object.entries(state.seo || {}).forEach(([key,value]) => {
                    const el = state.root.querySelector(`[data-meta="seo.${key}"]`); if (el) el.value = value;
                });
                seoProposal(state, 'fields');
                message(state,t('save_to_apply'));
            } else if (name === 'show-proofread') { choosePanel(state,'proofread'); state.root.querySelector('[data-tab=proofread]').focus(); }
            else if (name === 'pick-image') pickImage(state,'image');
            else if (name === 'pick-og') pickImage(state,'seo.ogImage');
            else if (name === 'remove-image') { state.root.querySelector('[data-meta="image"]').value = ''; imagePreview(state); }
            else if (name === 'generate') await generateImage(state);
            else if (name === 'use-image') {
                state.root.querySelector('[data-meta="image"]').value = state.generated;
                if (state.suggestedAlt) state.root.querySelector('[data-meta="imageAlt"]').value = state.suggestedAlt;
                imagePreview(state); message(state,t('verify_alt'));
            }
        } catch (error) {
            if (name === 'seo' && state.seo) seoProposal(state,state.seoStage);
            message(state,error.message,true);
        }
        finally {
            state.root.classList.remove('is-busy');
            state.root.querySelector('.nb-pt-seo-progress').hidden = true;
            state.busy = false; controls.forEach(b => b.disabled = false);
            state.root.querySelector('.nb-pt-body').removeAttribute('aria-busy');
            syncSaveButtons(state);
        }
    }
    async function open(kind, panel = 'proofread') {
        if (active) return;
        const dest = target(kind);
        if (!dest?.key) { window.alert(t('save_first')); return; }
        if (dest.dirty && panel !== 'formatting') { window.alert(t('unsaved')); return; }
        const visualNews = kind === 'visual' && dest.key.startsWith('news:');
        if (visualNews && arguments.length < 2) panel = 'article';
        const root = document.createElement('div'); root.className = 'nb-page-tools';
        const scope = window.NB_PAGE_TOOLS_HOST ? document.getElementById(kind === 'news' ? 'newsEditorContainer' : 'editorContainer') : document.querySelector('main') || document.body;
        const state = {scope,root,target:dest,opener:document.activeElement,changed:false,busy:false,writing:false,changes:[],background:[],overflow:document.body.style.overflow};
        active = state;
        // On the website, dashboard theme tokens are scoped to the admin bar.
        const themeSource = document.getElementById('admin-bar');
        if (themeSource) {
            const style = getComputedStyle(themeSource);
            for (const name of style) if (name.startsWith('--nb-') || name.startsWith('--editor-')) root.style.setProperty(name,style.getPropertyValue(name));
        }
        const tabs = visualNews ? ['article','proofread','seo','image','formatting'] : ['proofread','seo','image','formatting'];
        if (dest.key.startsWith('news:') && window.NbPostMail?.enabled) tabs.push('newsletter');
        root.innerHTML = `<section class="nb-pt-dialog" role="dialog" aria-modal="true" aria-labelledby="nb-pt-title"><header><div><h2 id="nb-pt-title">${esc(t('title'))}</h2><p class="nb-pt-page"></p></div><button type="button" class="nb-pt-close" aria-label="${esc(t('close'))}"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></button></header><nav role="tablist" aria-label="${esc(t('title'))}">${tabs.map(name=>`<button type="button" data-tab="${name}" id="nb-pt-tab-${name}" role="tab" aria-controls="nb-pt-panel-${name}" aria-selected="false" tabindex="-1"${(name==='proofread'&&window.NB_PAGE_TOOLS_AI_AVAILABLE===false)||(name==='formatting'&&!window.NbFormatReview)?' hidden':''}>${esc(name === 'newsletter' ? window.NbPostMail.label : t(name))}</button>`).join('')}</nav><div class="nb-pt-body"><p>${esc(t('loading'))}</p></div><footer><p class="nb-pt-status" role="status" aria-live="polite"></p>${visualNews ? `<div class="nb-pt-actions"><button type="button" class="nb-btn nb-btn--secondary" data-action="save-draft" hidden>${esc(newsLabel('save_draft'))}</button>${button('save','save')}</div>` : button('save','save')}</footer></section>`;
        for (const el of document.body.children) { state.background.push([el,el.inert]); el.inert = true; }
        document.body.append(root); document.body.style.overflow = 'hidden';
        root.querySelector('.nb-pt-close').onclick = () => close(state);
        function selectTab(name) {
            if (state.data) choosePanel(state, name);
            else panel = name;
        }
        root.querySelectorAll('[data-tab]').forEach(b=>b.onclick=()=>selectTab(b.dataset.tab));
        root.querySelector('[role=tablist]').addEventListener('keydown',event=>{
            const tabs=[...root.querySelectorAll('[data-tab]')].filter(el=>!el.hidden&&!el.disabled);
            const current=tabs.indexOf(document.activeElement);
            if(current < 0 || !['ArrowLeft','ArrowRight','Home','End'].includes(event.key)) return;
            event.preventDefault();
            const next=event.key==='Home'?0:event.key==='End'?tabs.length-1:(current+(event.key==='ArrowRight'?1:-1)+tabs.length)%tabs.length;
            selectTab(tabs[next].dataset.tab);tabs[next].focus();
        });
        root.addEventListener('input', event => {
            if (event.target.matches('[data-news-setting],[data-news-category]') && root.querySelector('.nb-pt-status.is-error')) message(state, '');
            if (state.seoStage === 'saved' && event.target.dataset.meta?.startsWith('seo.')) seoProposal(state,'fields');
            syncSaveButtons(state);
        });
        root.addEventListener('change',()=>syncSaveButtons(state));
        root.addEventListener('click',event=>{ const b=event.target.closest('[data-action]'); if(b) action(state,b.dataset.action); });
        state.keydown = event => {
            if (document.getElementById('nb-imgmgr-modal')?.classList.contains('active')) return;
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') { event.preventDefault(); event.stopImmediatePropagation(); return; }
            if (event.key === 'Escape') {event.preventDefault();event.stopImmediatePropagation();close(state);}
            if (event.key === 'Tab') {
                const elements = [...root.querySelectorAll('button,input,textarea,select,summary,[tabindex="0"]')].filter(el=>!el.disabled&&el.getClientRects().length);
                const first=elements[0],last=elements.at(-1);
                if (event.shiftKey && document.activeElement===first) {event.preventDefault();last?.focus();}
                else if (!event.shiftKey && document.activeElement===last) {event.preventDefault();first?.focus();}
            }
        };
        document.addEventListener('keydown',state.keydown,true); root.querySelector('.nb-pt-close').focus();
        try {
            state.rendered = await renderedFacts(dest);
            state.data = await request('load-page-tools',{contentPage:dest.key,withNewsSettings:visualNews?'1':'',rendered:state.rendered||''});
            if (!root.isConnected) return;
            const d=state.data,m=d.metadata,s=m.seo;
            window.NB_PAGE_TOOLS_AI_AVAILABLE = !!d.ai;
            document.querySelectorAll('[data-page-tools]').forEach(button => { button.textContent = toolsLabel(); });
            root.querySelector('#nb-pt-title').textContent = t('title');
            root.querySelector('[role=tablist]').hidden = false;
            root.querySelector('[data-tab="proofread"]').hidden = !d.ai;
            if (dest.dirty) root.querySelectorAll('[data-tab]:not([data-tab=formatting])').forEach(b=>b.disabled=true);
            root.querySelector('.nb-pt-page').textContent=d.title;
            root.querySelector('.nb-pt-body').innerHTML = `<section data-panel="proofread"><h3>${esc(t('proofread'))}</h3><p>${esc(t('proofread_hint'))}</p><div class="nb-pt-box nb-pt-proofread-notes"></div>${d.ai?button('proofread','start_review'):`<p>${esc(t('ai_unavailable'))}</p>`}<div class="nb-pt-review"></div>${button('apply-review','apply_selected','hidden')}</section>
                <section data-panel="seo" hidden>
                    <div class="nb-pt-seo-overview"><div class="nb-pt-health"></div><div class="nb-pt-seo-start"><h3>${esc(t('seo_assistant'))}</h3><p>${esc(t('seo_assistant_hint'))}</p>${d.ai?button('seo','seo_review'):`<p>${esc(t('ai_unavailable'))}</p>`}<div class="nb-pt-seo-progress" role="status" hidden><span class="nb-pt-spinner" aria-hidden="true"></span><span>${esc(t('working'))}</span></div></div></div>
                    <div class="nb-pt-seo-proposal"></div>
                    <div class="nb-pt-settings-grid"><div class="nb-pt-box nb-pt-seo-settings"><h3>${esc(t('settings'))}</h3>${field('seo.title','seo_title',s.title)}${field('seo.description','seo_description',s.description,true)}${field('seo.answerSummary','seo_answerSummary',s.answerSummary,true,'aria-describedby="nb-pt-summary-help"')}<p id="nb-pt-summary-help" class="nb-pt-field-help">${esc(t('seo_answerSummary_hint'))}</p></div>
                    <div class="nb-pt-box nb-pt-sharing"><h3>${esc(t('sharing_title'))}</h3>${field('seo.ogTitle','seo_ogTitle',s.ogTitle)}${field('seo.ogDescription','seo_ogDescription',s.ogDescription,true)}${field('seo.ogImage','seo_ogImage',s.ogImage)}${button('pick-og','pick_image')}<p>${esc(t('og_hint'))}</p></div></div>
                    <div class="nb-pt-box nb-pt-seo-notes"></div><div class="nb-pt-box"><h3>${esc(t('technical_settings'))}</h3>${field('seo.canonical','canonical',s.canonical)}<p id="nb-pt-canonical-help" class="nb-pt-field-help">${esc(t('canonical_hint'))}</p><label class="nb-pt-field"><span>${esc(t('robots'))}</span><select data-meta="seo.robots">${['','index, follow','noindex, follow','noindex, nofollow'].map(v=>`<option value="${v}" ${v===(s.robots||'')?'selected':''}>${esc(v||t('default'))}</option>`).join('')}</select></label><p>${esc(t('robots_hint'))}</p></div>
                </section>
                <section data-panel="image" hidden><h3>${esc(t('image'))}</h3><p>${esc(t('image_hint'))}</p><p class="nb-pt-missing-image" hidden>${esc(t('missing_image'))}</p>${d.imageSupported?`<div class="nb-pt-image"></div>${field('image','image_path',m.image,false,'readonly')}<div class="nb-pt-actions">${button('pick-image','pick_image')}${button('remove-image','remove_image')}</div>${field('imageAlt','alt',m.imageAlt)}${d.isNews?field('photoCredit','credit',m.photoCredit)+`<label class="nb-pt-field"><span>${esc(t('image_layout'))}</span><select data-meta="imageLayout">${['',...new Set([...(d.imageLayouts||[]),...(['column','full'].includes(m.imageLayout)?[m.imageLayout]:[])]),'hidden'].map(v=>`<option value="${v}" ${v===(m.imageLayout||'')?'selected':''}>${esc(t(v?'layout_'+v:'default'))}</option>`).join('')}</select></label>`:''}`:`<p>${esc(t('image_unsupported'))}</p>`}${(d.ai||d.canGenerateImage)&&d.imageSupported?`<details class="nb-pt-image-ai">${summary('image_ai')}<p>${esc(t('generation_hint'))}</p>${d.ai?button('image-prompt','draft_prompt'):''}<label class="nb-pt-field"><span>${esc(t('prompt'))}</span><textarea id="nb-pt-prompt" rows="6"></textarea></label><div class="nb-pt-image-notes"></div>${d.canGenerateImage?button('generate','generate'):`<p>${esc(t('generation_unavailable'))}</p>`}<div class="nb-pt-generated"></div></details>`:''}</section>`;
            if (visualNews && d.newsSettings) {
                const article = d.newsSettings;
                root.querySelector('.nb-pt-body').insertAdjacentHTML('afterbegin', articlePanel({...article,
                    publishTime: article.publishTime || '00:00', tags:article.tags.join(', '), flags:article.flags.join(', ')}));
                state.articleBaseline = articleValues(state);
            }
            if (window.NbFormatReview) {
                const formatPanel = document.createElement('section'); formatPanel.dataset.panel = 'formatting'; formatPanel.hidden = true;
                const heading = document.createElement('h3'); heading.textContent = window.NbFormatReview.t('check');
                const hint = document.createElement('p'); hint.textContent = window.NbFormatReview.t(window.NB_PAGE_TOOLS_HOST ? 'hint' : 'page_hint');
                const results = document.createElement('div'); results.className = 'nb-format-results'; results.setAttribute('aria-live','polite');
                const scan = window.NbFormatReview.button('scan', () => {
                    results.replaceChildren();
                    if (!window.NB_PAGE_TOOLS_HOST) window.InlineEditor?.prepareFormatReview?.();
                    const entries = window.NbFormatReview.scan(state.scope || document);
                    const title = document.createElement('p'); title.textContent = entries.length ? window.NbFormatReview.t('result') + ': ' + entries.length : window.NbFormatReview.t('clear'); results.append(title);
                    const list = document.createElement('ul'); results.append(list);
                    entries.forEach((entry,index) => {
                        const li = document.createElement('li'), label = document.createElement('span'); label.textContent = (index+1) + '. ' + entry.label();
                        const go = window.NbFormatReview.button('goto', () => { close(state); if (!state.root.isConnected && !state.changed) entry.focus(); }); li.append(label,go); list.append(li);
                    });
                }, true);
                formatPanel.append(heading,hint,scan,results); root.querySelector('.nb-pt-body').append(formatPanel); scan.click();
            } else {
                root.querySelector('[data-tab="formatting"]')?.setAttribute('hidden', '');
            }
            if (tabs.includes('newsletter')) {
                state.mailPanel = document.createElement('section');
                state.mailPanel.dataset.panel = 'newsletter';
                state.mailPanel.className = 'nb-pt-mail';
                state.mailPanel.hidden = true;
                state.mailDirty = () => hasMetadataChanges(state) || target(kind)?.dirty;
                root.querySelector('.nb-pt-body').append(state.mailPanel);
            }
            root.querySelectorAll('[data-panel]').forEach(el=>{el.id='nb-pt-panel-'+el.dataset.panel;el.setAttribute('role','tabpanel');el.setAttribute('aria-labelledby','nb-pt-tab-'+el.dataset.panel);});
            root.querySelectorAll('[data-meta]').forEach(input=>{input.value=metadataValue(state,input.dataset.meta);});
            root.querySelector('[data-meta="seo.canonical"]').setAttribute('aria-describedby','nb-pt-canonical-help');
            health(state); seoNotes(state,d.seoNotes); imagePreview(state); choosePanel(state,panel); syncSaveButtons(state);
            if (!d.ai) {
                root.querySelectorAll('.nb-pt-seo-start,.nb-pt-seo-proposal,.nb-pt-seo-notes,.nb-pt-image-ai,[data-panel="proofread"]').forEach(el => { el.hidden = true; });
            }
        } catch(error) {
            state.data={metadata:{}}; root.querySelector('[data-action="save"]').disabled=true;
            message(state,error.message,true);
        }
    }
    function install() {
        const bar=document.querySelector('#admin-bar .admin-bar-center');
        if(bar&&!bar.querySelector('[data-page-tools]')) {
            const b=document.createElement('button');b.type='button';b.dataset.pageTools='visual';b.className='admin-bar-btn';b.textContent=toolsLabel();b.setAttribute('aria-haspopup','dialog');b.onclick=()=>open('visual');bar.append(b);
            const seo=document.querySelector('#admin-bar .admin-bar-seo');if(seo){seo.addEventListener('click',e=>{e.preventDefault();open('visual','seo');});void refreshVisualHealth(seo);}
        }
        for(const [id,kind] of [['editorContainer','page'],['newsEditorContainer','news']]) {
            const holder=document.querySelector(`#${id} .nb-page-tools-row`) || document.querySelector(`#${id} .editor-header-right`);
            if(holder&&!document.querySelector(`#${id} [data-page-tools]`)) {
                const b=document.createElement('button');b.type='button';b.className='btn btn-secondary btn-sm';b.dataset.pageTools=kind;b.textContent=toolsLabel();b.setAttribute('aria-haspopup','dialog');b.onclick=()=>open(kind);holder.prepend(b);
            }
        }
    }
    function installFormatButtons() {
        if (!window.NbFormatReview) return;
        document.querySelectorAll('[data-format-page]').forEach(b=>{ if (!b._tools?.isConnected) b.remove(); });
        document.querySelectorAll('[data-page-tools]').forEach(tools => {
            let b = tools._formatButton;
            if (!b) {
                b = window.NbFormatReview.button('check', () => open(tools.dataset.pageTools,'formatting'), true);
                tools._formatButton = b; b._tools = tools;
                b.dataset.formatPage = tools.dataset.pageTools; b.className = tools.className;
                b.title = window.NbFormatReview.t('scan'); b.setAttribute('aria-label',b.title); b.lastChild.remove();
            }
            if (tools.nextElementSibling !== b) tools.after(b);
        });
    }
    let scheduled=false;
    new MutationObserver(()=>{if(scheduled)return;scheduled=true;queueMicrotask(()=>{scheduled=false;install();installFormatButtons();});}).observe(document.body,{childList:true,subtree:true});
    install(); installFormatButtons();
    window.NbPageTools={open,refreshHealth:refreshDashboardHealth};
})();
