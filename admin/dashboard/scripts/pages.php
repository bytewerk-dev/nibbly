<?php if (!defined('NIBBLY_DASHBOARD')) { http_response_code(404); exit; } ?>
    // Intercept all fetch calls — redirect to login on session expiry
    const _origFetch = window.fetch;
    window.fetch = async function(...args) {
        const response = await _origFetch.apply(this, args);
        if (response.status === 401) {
            try {
                const clone = response.clone();
                const data = await clone.json();
                if (data.session_expired) {
                    window.location.href = 'index.php?timeout=' + Math.floor(Date.now() / 1000);
                    return response;
                }
            } catch(e) {}
        }
        return response;
    };

    // Shared date formatting for the whole dashboard (locale = admin language from <html lang>)
    window.nbFormatDate = function(value, style) {
        if (value === null || value === undefined || value === '') return '';
        var d;
        if (value instanceof Date) {
            d = value;
        } else if (typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)) {
            var p = value.split('-');
            d = new Date(Number(p[0]), Number(p[1]) - 1, Number(p[2]));
        } else {
            d = new Date(value);
        }
        if (isNaN(d.getTime())) return '';
        var locale = document.documentElement.lang || navigator.language;
        var options;
        switch (style) {
            case 'datetime': options = { dateStyle: 'medium', timeStyle: 'short' }; break;
            case 'time': options = { timeStyle: 'short' }; break;
            case 'short': options = { month: 'short', day: 'numeric' }; break;
            default: options = { dateStyle: 'medium' };
        }
        try {
            return new Intl.DateTimeFormat(locale, options).format(d);
        } catch (e) {
            return new Intl.DateTimeFormat(undefined, options).format(d);
        }
    };

    // Shared empty state row for list tables
    window.nbRenderEmptyRow = function(tbody, colCount, text, cta) {
        var tr = document.createElement('tr');
        tr.className = 'page-list-empty-row';
        var td = document.createElement('td');
        td.className = 'page-list-empty';
        td.colSpan = colCount;
        var p = document.createElement('p');
        p.className = 'page-list-empty__text';
        p.textContent = text;
        td.appendChild(p);
        if (cta && cta.label) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn btn-secondary btn-sm page-list-empty__cta';
            btn.textContent = cta.label;
            if (typeof cta.onClick === 'function') btn.addEventListener('click', cta.onClick);
            td.appendChild(btn);
        }
        tr.appendChild(td);
        tbody.appendChild(tr);
        return tr;
    };

    let currentPage = null;
    let currentContent = null;
    let sectionCounter = 0;
    let htmlFieldPaths = new Set(); // fields of a custom template that it outputs as HTML (editableHtml)
    const DASHBOARD_LIST_DEFAULT_PAGE_SIZE = 50;
    const dashboardListPages = {
        pages: 1,
        trash: 1,
        events: 1,
        eventsTrash: 1,
        news: 1,
        mails: 1,
        icons: 1
    };

    function clampDashboardPageSize(value) {
        const parsed = parseInt(value, 10);
        if (!Number.isFinite(parsed)) return DASHBOARD_LIST_DEFAULT_PAGE_SIZE;
        return Math.max(10, Math.min(500, parsed));
    }

    function clampMediaPageSize(value) {
        const parsed = parseInt(value, 10);
        if (!Number.isFinite(parsed)) return 25;
        return Math.max(10, Math.min(500, parsed));
    }

    function getDashboardPageSize(kind = 'default') {
        const dashboardSettings = currentSettings?.dashboard || {};
        return kind === 'icons'
            ? clampDashboardPageSize(dashboardSettings.iconManagerItemsPerPage)
            : clampDashboardPageSize(dashboardSettings.itemsPerPage);
    }

    function pageSlice(items, pageKey, pageSize) {
        const list = Array.isArray(items) ? items : [];
        const pages = Math.max(1, Math.ceil(list.length / pageSize));
        const current = Math.max(1, Math.min(dashboardListPages[pageKey] || 1, pages));
        dashboardListPages[pageKey] = current;
        const start = (current - 1) * pageSize;
        return {
            items: list.slice(start, start + pageSize),
            total: list.length,
            current,
            pages,
            from: list.length ? start + 1 : 0,
            to: Math.min(start + pageSize, list.length)
        };
    }

    function renderAdminListFooter(footerId, pageKey, total, pageSize, renderCallback, topFooterId = '') {
        const bottomFooter = document.getElementById(footerId);
        const topFooter = topFooterId ? document.getElementById(topFooterId) : null;
        if (!bottomFooter && !topFooter) return;
        const page = Math.max(1, Math.min(dashboardListPages[pageKey] || 1, Math.max(1, Math.ceil(total / pageSize))));
        const pages = Math.max(1, Math.ceil(total / pageSize));
        const from = total ? ((page - 1) * pageSize) + 1 : 0;
        const to = total ? Math.min(page * pageSize, total) : 0;
        const summary = total
            ? t('lists.summary_range', {from, to, total})
            : t('lists.summary_empty');
        const hasPagination = total > pageSize;

        function paginationIcon(direction) {
            const path = direction === 'prev' ? 'M15 18l-6-6 6-6' : 'M9 18l6-6-6-6';
            return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path data-nb-motion="' + (direction === 'prev' ? 'left' : 'right') + '" d="' + path + '"/></svg>';
        }

        function addButton(nav, label, targetPage, disabled, currentPage, direction = '') {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'admin-pagination__btn' + (currentPage ? ' is-current' : '');
            if (direction) {
                button.classList.add('admin-pagination__btn--arrow');
                button.innerHTML = paginationIcon(direction);
                button.setAttribute('aria-label', direction === 'prev' ? t('lists.previous_page') : t('lists.next_page'));
            } else {
                button.textContent = label;
            }
            button.disabled = !!disabled;
            if (currentPage) button.setAttribute('aria-current', 'page');
            button.addEventListener('click', function() {
                if (disabled || currentPage) return;
                dashboardListPages[pageKey] = targetPage;
                renderCallback();
            });
            nav.appendChild(button);
        }

        function buildNav() {
            const nav = document.createElement('nav');
            nav.className = 'admin-pagination';
            nav.setAttribute('aria-label', t('lists.pagination'));
            addButton(nav, '', page - 1, page <= 1, false, 'prev');
            const pageNumbers = [];
            for (let i = 1; i <= pages; i++) {
                if (i === 1 || i === pages || Math.abs(i - page) <= 1) pageNumbers.push(i);
            }
            let previous = 0;
            pageNumbers.forEach(number => {
                if (previous && number - previous > 1) {
                    const ellipsis = document.createElement('span');
                    ellipsis.className = 'admin-pagination__ellipsis';
                    ellipsis.textContent = '...';
                    nav.appendChild(ellipsis);
                }
                addButton(nav, String(number), number, false, number === page);
                previous = number;
            });
            addButton(nav, '', page + 1, page >= pages, false, 'next');
            return nav;
        }

        function renderFooter(footer, showOnlyWhenPaginated) {
            if (!footer) return;
            if (showOnlyWhenPaginated && !hasPagination) {
                footer.innerHTML = '';
                footer.hidden = true;
                return;
            }
            footer.hidden = false;
            footer.innerHTML = '<span class="admin-list-summary">' + escapeHtml(summary) + '</span>';
            if (hasPagination) footer.appendChild(buildNav());
        }

        renderFooter(topFooter, true);
        renderFooter(bottomFooter, false);
    }

    // The page list groups the language versions of a page; every version has its own slug
    // (translated URL paths: de "leistungen", en "services"). Everything that opens, previews,
    // duplicates or trashes a page uses the slug of that language version.
    function pageVersionSlug(page, lang) {
        return page?.languages?.[lang]?.slug || page?.slug || '';
    }

    function findPageGroup(lang, slug) {
        const pages = pageListCache?.pages || [];
        return pages.find(p => p.languages?.[lang]?.exists && pageVersionSlug(p, lang) === slug) || null;
    }

    // The slug the same page has in another language, or null when it has no version there.
    function translatedSlug(fromLang, slug, toLang) {
        const group = findPageGroup(fromLang, slug);
        const target = group?.languages?.[toLang];
        return target && target.exists ? pageVersionSlug(group, toLang) : null;
    }

    let topbarLang = '';

    // The language select changed: stay on the same page when it has a version in the new language.
    function onTopbarLanguageChanged() {
        const newLang = document.getElementById('langSelect').value;
        const oldSlug = document.getElementById('pageSelect').value;
        const translated = topbarLang && topbarLang !== newLang ? translatedSlug(topbarLang, oldSlug, newLang) : null;
        updatePageSelect(translated !== null ? translated : oldSlug);
    }

    // Update page dropdown from pageListCache (both desktop and mobile)
    function updatePageSelect(selectedSlug = document.getElementById('pageSelect').value) {
        const lang = document.getElementById('langSelect').value;
        topbarLang = lang;
        const pageSelect = document.getElementById('pageSelect');
        const pageSelectMobile = document.getElementById('pageSelectMobile');
        pageSelect.innerHTML = '';
        if (pageSelectMobile) pageSelectMobile.innerHTML = '';

        if (!pageListCache) return;

        for (const page of pageListCache.pages) {
            const langInfo = page.languages[lang];
            if (!langInfo || !langInfo.exists) continue;
            const option = document.createElement('option');
            option.value = pageVersionSlug(page, lang);
            option.textContent = langInfo.title || page.title;
            pageSelect.appendChild(option);
            if (pageSelectMobile) pageSelectMobile.appendChild(option.cloneNode(true));
        }

        // Background list refreshes must not reset the editor to the first page.
        if (Array.from(pageSelect.options).some(option => option.value === selectedSlug)) {
            pageSelect.value = selectedSlug;
        }
        if (pageSelectMobile) pageSelectMobile.value = pageSelect.value;
        const langSelectMobile = document.getElementById('langSelectMobile');
        if (langSelectMobile) langSelectMobile.value = lang;
    }

    // Sync selectors between desktop and mobile
    function syncSelect(targetId, value) {
        const target = document.getElementById(targetId);
        if (target) target.value = value;
        if (targetId === 'langSelect') {
            onTopbarLanguageChanged();
        } else {
            updatePageSelect();
        }
    }

    // Page list
    let pageListCache = null;
    let currentSeoHealth = null;
    let pageListSearchQuery = '';
    let pageStatusFilter = 'all';
    let pageTrashCount = 0;

    function pageContentKey(lang, path) {
        return lang + '_' + String(path || '').replaceAll('/', '__');
    }

    async function loadPageList() {
        try {
            // The trash only contributes its count to the filter links
            const [result, trash] = await Promise.all([
                fetch('api.php?action=list-pages&_=' + Date.now()).then(r => r.json()),
                fetch('api.php?action=list-trash&_=' + Date.now()).then(r => r.json()).catch(() => null)
            ]);
            if (trash?.success) pageTrashCount = (trash.data || []).length;
            if (result.success) {
                applyPageList(result.data);
                if(pageListSearchScope==='content'&&pageListSearchQuery&&pageListContentMatches===null)handlePageListSearch(pageListSearchRaw);
                PageDirectory.restoreScroll();
            }
        } catch (error) {
            console.error('Error loading page list:', error);
        }
    }

    function normalizePageListSearchValue(value) {
        return String(value || '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .trim()
            .toLowerCase();
    }

    // Search scope: "title" filters the loaded list in the browser, "content" asks the server for the
    // pages whose text contains the words (list-page-matches, debounced) and shows only those
    let pageListSearchScope = 'title';
    let pageListSearchRaw = '';
    let pageListContentMatches = null; // Set of "lang|slug" for the current query, null = not loaded
    let pageListSearchTimer = null;

    function handlePageListSearch(value) {
        pageListSearchRaw = String(value || '');
        pageListSearchQuery = normalizePageListSearchValue(value);
        dashboardListPages.pages = 1;
        if (pageListSearchScope === 'content') {
            window.clearTimeout(pageListSearchTimer);
            if (!pageListSearchQuery) { pageListContentMatches = null; rerenderPageList(); return; }
            pageListSearchTimer = window.setTimeout(async () => {
                const query = pageListSearchRaw;
                try {
                    const result = await (await fetch('api.php?action=list-page-matches&q=' + encodeURIComponent(query) + '&_=' + Date.now())).json();
                    if (query !== pageListSearchRaw) return; // a newer query is on its way
                    pageListContentMatches = new Set(result.success ? result.data : []);
                } catch (error) {
                    pageListContentMatches = new Set();
                }
                rerenderPageList();
            }, 250);
            return;
        }
        rerenderPageList();
    }

    function setPageListSearchScope(scope) {
        pageListSearchScope = scope === 'content' ? 'content' : 'title';
        pageListContentMatches = null;
        handlePageListSearch(pageListSearchRaw);
    }

    function rerenderPageList() {
        if (pageListCache) {
            const viewLang = document.getElementById('pageListLang').value;
            renderPageList(pageListCache, viewLang);
        }
    }

    function applyPageList(pageListData) {
        pageListCache = pageListData;
        const viewLang = document.getElementById('pageListLang').value;
        renderPageList(pageListData, viewLang);
        updatePageSelect();
    }

    function renderPageListForLang(lang) {
        document.getElementById('pageListLang').value = lang;
        dashboardListPages.pages = 1;
        if (pageListCache) {
            renderPageList(pageListCache, lang);
        }
    }

    function renderPageList(data, viewLang) {
        PageDirectory.render();
        const { pages, languages } = data;
        const langs = Object.keys(languages);
        const otherLangs = langs.filter(l => l !== viewLang);
        const thead = document.querySelector('#pageListTable thead tr');
        const tbody = document.getElementById('pageListBody');

        // Build header: Title | Content type | Date | lang columns...
        thead.innerHTML = NbListThumbnails.header('pages');
        const thTitle = document.createElement('th');
        thTitle.className = 'page-list-col-title page-list-sortable';
        thTitle.dataset.sort = 'title';
        thTitle.innerHTML = t('pages.col_title') + ' <span class="page-list-sort-icon"></span>';
        thTitle.onclick = () => sortPageList('title');
        thead.appendChild(thTitle);

        const thType=document.createElement('th');
        thType.className='page-list-col-type';thType.textContent=t('directory.type');thType.scope='col';thead.appendChild(thType);

        const thDate = document.createElement('th');
        thDate.className = 'page-list-col-date page-list-sortable';
        thDate.dataset.sort = 'date';
        thDate.innerHTML = t('pages.col_date') + ' <span class="page-list-sort-icon"></span>';
        thDate.onclick = () => sortPageList('date');
        thead.appendChild(thDate);

        otherLangs.forEach(lang => {
            const th = document.createElement('th');
            th.className = 'page-list-col-lang';
            th.textContent = languages[lang];
            thead.appendChild(th);
        });

        // Build rows — only show pages that exist in the view language (or are defined for it)
        tbody.innerHTML = '';
        const sortedPages=[...pages].sort((a,b)=>{const x=a.languages[viewLang]||{},y=b.languages[viewLang]||{};const k=pageListSortField==='date'?'lastModified':'title';return String(x[k]||'').localeCompare(String(y[k]||''),viewLang)*(pageListSortDir==='asc'?1:-1);});
        const visiblePages = sortedPages.filter(page => {
            const viewInfo = page.languages[viewLang];
            // Skip pages that have no entry at all for this language
            if (!viewInfo) return false;
            if (!PageDirectory.matches(viewInfo)) return false;
            if (pageStatusFilter !== 'all' && (viewInfo.visibility || 'public') !== pageStatusFilter) return false;
            const titleText = viewInfo.title || pageVersionSlug(page, viewLang);
            if (pageListSearchQuery) {
                if (pageListSearchScope === 'content') {
                    // server answer pending: keep the list as it is until the matches arrive
                    if (pageListContentMatches && !pageListContentMatches.has(viewLang + '|' + pageVersionSlug(page, viewLang))) return false;
                } else if (!normalizePageListSearchValue(titleText).includes(pageListSearchQuery)) {
                    return false;
                }
            }
            return true;
        });
        window.NB_SEO_LISTS ||= {};
        window.NB_SEO_LISTS.typeLabels = data.contentTypes || {};
        window.NB_SEO_LISTS.pages = pageListSearchScope === 'content' && pageListSearchQuery && pageListContentMatches === null ? null : visiblePages.filter(p=>p.languages[viewLang]?.exists).map(p=>pageContentKey(viewLang,pageVersionSlug(p,viewLang)));
        renderPageFilterLinks(document.getElementById('pageFilterLinks'), false);
        const pageSize = getDashboardPageSize();
        const outlinedPages=PageDirectory.outline(visiblePages,viewLang);
        const paged = pageSlice(outlinedPages, 'pages', pageSize);
        renderAdminListFooter('pageListFooter', 'pages', visiblePages.length, pageSize, function() {
            renderPageList(data, viewLang);
        }, 'pageListFooterTop');
        const directorySummary = document.getElementById('pageDirectorySummary');
        const summary = document.querySelector('#pageListFooter .admin-list-summary');
        if (directorySummary && summary) directorySummary.replaceChildren(summary.cloneNode(true));
        document.querySelector('#pageListFooterTop .admin-list-summary')?.remove();

        paged.items.forEach(({page,depth,context},index) => {
            const viewInfo = page.languages[viewLang];
            const viewSlug = pageVersionSlug(page, viewLang);
            const tr = document.createElement('tr');
            tr.className = 'page-list-row';
            tr.insertAdjacentHTML('afterbegin', NbListThumbnails.cell('pages', viewInfo.image));

            // Title cell — slug above, title below, hover actions underneath
            const tdTitle = document.createElement('td');
            tdTitle.className = 'page-list-cell-title';

            const slugSpan = document.createElement('span');
            slugSpan.className = 'page-list-slug';
            slugSpan.textContent = '/' + viewSlug;
            tdTitle.appendChild(slugSpan);

            const titleLink = document.createElement('a');
            titleLink.href = '#';
            titleLink.className = 'page-list-title-link';
            titleLink.textContent = viewInfo.title || viewSlug;
            titleLink.onclick = (e) => {
                e.preventDefault();
                openPageFromList(viewLang, viewSlug);
            };
            const titleRow = document.createElement('div');
            titleRow.className = 'page-list-title-row';
            titleRow.appendChild(titleLink);
            const seoBadge = createSeoHealthBadge(viewInfo.seoHealth, 'page-list');
            if (seoBadge) titleRow.appendChild(seoBadge);
            tdTitle.appendChild(titleRow);

            // Hover action row (WordPress-style)
            const actions = document.createElement('div');
            actions.className = 'page-list-row-actions';

            if (viewInfo.exists) {
                // Edit
                const editLink = document.createElement('a');
                editLink.href = '#';
                editLink.className = 'page-list-row-action';
                editLink.innerHTML = icon('edit', 12, '2') + ' ' + t('pages.edit');
                editLink.onclick = (e) => { e.preventDefault(); openPageFromList(viewLang, viewSlug); };
                actions.appendChild(editLink);

                // View
                const sep1 = document.createElement('span');
                sep1.className = 'page-list-row-action-sep';
                sep1.textContent = '|';
                actions.appendChild(sep1);

                const viewLink = document.createElement('a');
                const frontendPath = viewSlug === 'home'
                    ? ((viewLang === DEFAULT_LANG) ? '../' : '../' + viewLang + '/')
                    : ((viewLang === DEFAULT_LANG) ? '../' + viewSlug : '../' + viewLang + '/' + viewSlug);
                viewLink.href = frontendPath;
                viewLink.target = '_blank';
                viewLink.className = 'page-list-row-action';
                viewLink.innerHTML = icon('eye', 12, '2') + ' ' + t('pages.view');
                actions.appendChild(viewLink);

                // Duplicate
                const sep2 = document.createElement('span');
                sep2.className = 'page-list-row-action-sep';
                sep2.textContent = '|';
                actions.appendChild(sep2);

                const dupLink = document.createElement('a');
                dupLink.href = '#';
                dupLink.className = 'page-list-row-action';
                dupLink.innerHTML = icon('duplicate', 12, '2') + ' ' + t('pages.duplicate');
                dupLink.onclick = async (e) => {
                    e.preventDefault();
                    dupLink.classList.add('disabled');
                    try {
                        const result = await duplicatePage(viewLang, viewSlug);
                        showToast(t('toast.page_duplicated', {slug: result.slug}), 'success');
                        if (result.pageList) applyPageList(result.pageList);
                    } catch (err) {
                        showToast(err.message, 'error');
                        dupLink.classList.remove('disabled');
                    }
                };
                actions.appendChild(dupLink);

                // Trash
                const sep3 = document.createElement('span');
                sep3.className = 'page-list-row-action-sep';
                sep3.textContent = '|';
                actions.appendChild(sep3);

                const trashLink = document.createElement('a');
                trashLink.href = '#';
                trashLink.className = 'page-list-row-action page-list-row-action--danger';
                trashLink.innerHTML = icon('trash', 12, '2') + ' ' + t('pages.trash');
                trashLink.onclick = async (e) => {
                    e.preventDefault();
                    const pageName = pageContentKey(viewLang, viewSlug);
                    try {
                        const result = await deletePage(pageName);
                        showToast(t('toast.page_trashed'), 'success');
                        if (result.pageList) applyPageList(result.pageList);
                    } catch (err) {
                        showToast(err.message, 'error');
                    }
                };
                actions.appendChild(trashLink);
            }

            tdTitle.appendChild(actions);
            // Separate editing from navigating into a page's child contents.
            tr.appendChild(tdTitle);
            PageDirectory.decorate(tr, viewInfo, depth, context||(index===0&&depth?PageDirectory.ancestors(viewInfo.directory.parent).map(n=>n.label).join(' › '):''));

            // Date cell — show date for this language
            const tdDate = document.createElement('td');
            tdDate.className = 'page-list-cell-date';
            if (viewInfo.lastModified) {
                const d = new Date(viewInfo.lastModified);
                tdDate.textContent = nbFormatDate(d, 'date');
            } else {
                tdDate.textContent = '—';
            }
            tr.appendChild(tdDate);

            // Other language columns
            otherLangs.forEach(lang => {
                const td = document.createElement('td');
                td.className = 'page-list-cell-lang';
                const langInfo = page.languages[lang];
                if (langInfo && langInfo.exists) {
                    const editBtn = document.createElement('a');
                    editBtn.href = '#';
                    editBtn.className = 'btn btn-secondary btn-sm page-list-lang-btn';
                    editBtn.innerHTML = icon('edit', 12) + ' ' + t('pages.edit');
                    editBtn.onclick = (e) => {
                        e.preventDefault();
                        openPageFromList(lang, pageVersionSlug(page, lang));
                    };
                    td.appendChild(editBtn);
                } else if (viewInfo.exists) {
                    // Page doesn't exist in this language — offer to create as copy from view language
                    const createLink = document.createElement('a');
                    createLink.href = '#';
                    createLink.className = 'page-list-create-link';
                    createLink.textContent = t('pages.create');
                    createLink.onclick = async (e) => {
                        e.preventDefault();
                        createLink.classList.add('disabled');
                        createLink.textContent = '...';
                        try {
                            // The path the language mapping intends for the translation; otherwise the same path.
                            const targetSlug = page.targetSlugs?.[lang] || viewSlug;
                            const result = await copyPageToLang(viewLang, viewSlug, lang, targetSlug);
                            showToast(t('toast.page_created', {title: pageContentKey(lang, targetSlug)}), 'success');
                            if (result.data?.pageList) applyPageList(result.data.pageList);
                        } catch (err) {
                            showToast(err.message, 'error');
                            createLink.classList.remove('disabled');
                            createLink.textContent = t('pages.create');
                        }
                    };
                    td.appendChild(createLink);
                } else {
                    td.textContent = '—';
                }
                tr.appendChild(td);
            });

            tbody.appendChild(tr);
        });

        if (visiblePages.length === 0) {
            nbRenderEmptyRow(tbody, 3 + otherLangs.length + Number(NbListThumbnails.enabled('pages')), pageListSearchQuery
                ? t(pageListSearchScope === 'content' ? 'pages.search_none_content' : 'pages.search_none_title')
                : t('pages.no_pages'));
        }

        // Update sort indicators
        updateSortIndicators();
    }

    // Sort state
    let pageListSortField = 'title';
    let pageListSortDir = 'asc';

    function sortPageList(field) {
        if (pageListSortField === field) {
            pageListSortDir = pageListSortDir === 'asc' ? 'desc' : 'asc';
        } else {
            pageListSortField = field;
            pageListSortDir = 'asc';
        }
        if (pageListCache) {
            const viewLang = document.getElementById('pageListLang').value;
            // Sort the pages array in place
            pageListCache.pages.sort((a, b) => {
                let valA, valB;
                if (field === 'title') {
                    const aInfo = a.languages[viewLang];
                    const bInfo = b.languages[viewLang];
                    valA = (aInfo?.title || a.slug).toLowerCase();
                    valB = (bInfo?.title || b.slug).toLowerCase();
                } else {
                    const aInfo = a.languages[viewLang];
                    const bInfo = b.languages[viewLang];
                    valA = aInfo?.lastModified || '';
                    valB = bInfo?.lastModified || '';
                }
                let cmp = valA < valB ? -1 : valA > valB ? 1 : 0;
                return pageListSortDir === 'asc' ? cmp : -cmp;
            });
            renderPageList(pageListCache, viewLang);
        }
    }

    function updateSortIndicators() {
        document.querySelectorAll('.page-list-sortable').forEach(th => {
            const icon = th.querySelector('.page-list-sort-icon');
            if (th.dataset.sort === pageListSortField) {
                th.classList.add('sorted');
                icon.textContent = pageListSortDir === 'asc' ? '▲' : '▼';
            } else {
                th.classList.remove('sorted');
                icon.textContent = '';
            }
        });
    }

    function openPageFromList(lang, slug) {
        if(document.getElementById('pageListContainer').style.display!=='none')PageDirectory.remember();
        // Set selectors and load
        document.getElementById('langSelect').value = lang;
        updatePageSelect(slug);
        const m = document.getElementById('langSelectMobile');
        if (m) m.value = lang;
        const pm = document.getElementById('pageSelectMobile');
        if (pm) pm.value = slug;
        return loadContent();
    }

    function getPageSeoHealth(lang, slug) {
        const pageData = findPageGroup(lang, slug);
        return pageData?.languages?.[lang]?.seoHealth || null;
    }

    function setPageSeoHealth(lang, slug, seoHealth) {
        if (!pageListCache || !seoHealth) return;
        const pageData = findPageGroup(lang, slug);
        if (pageData?.languages?.[lang]) {
            pageData.languages[lang].seoHealth = seoHealth;
        }
    }

    function createSeoHealthBadge(health, context = '') {
        if (!health) return null;
        const status = ['green', 'yellow', 'red'].includes(health.status) ? health.status : 'yellow';
        const score = Number.isFinite(Number(health.score)) ? Number(health.score) : 0;
        const label = health.label || 'SEO';
        const issues = Array.isArray(health.issues) ? health.issues : [];
        const badge = document.createElement(context === 'editor' ? 'button' : 'span');
        badge.className = `seo-health-badge seo-health-badge--${status}${context ? ' seo-health-badge--' + context : ''}`;
        badge.tabIndex = 0;
        if (context === 'editor') {
            badge.type = 'button';
            badge.setAttribute('aria-haspopup', 'dialog');
            badge.addEventListener('click', () => window.NbPageTools?.open('page', 'seo'));
        } else badge.setAttribute('role', 'status');
        badge.setAttribute('aria-label', (context === 'editor' ? t('page_tools.open_seo') + ': ' : '') + [label + ' ' + score + '/100'].concat(issues).map(text=>text.replace(/\.+$/, '')).join('. '));
        badge.title = [label + ' ' + score + '/100'].concat(issues).join('\n');
        badge.innerHTML = `
            <span class="seo-health-badge__dot" aria-hidden="true"></span>
            <span class="seo-health-badge__text">${escapeHtml(label)}</span>
            <span class="seo-health-badge__score">${score}/100</span>
        `;
        if (issues.length) {
            const popover = document.createElement('span');
            popover.className = 'seo-health-badge__popover';
            popover.innerHTML = `<strong>${escapeHtml(label)}</strong><ul>${issues.map(issue => `<li>${escapeHtml(issue)}</li>`).join('')}</ul>`;
            badge.appendChild(popover);
        }
        return badge;
    }

    function updateEditorSeoHealth(health) {
        const holder = document.getElementById('editorSeoHealth');
        if (!holder) return;
        holder.innerHTML = '';
        const badge = createSeoHealthBadge(health, 'editor');
        if (badge) holder.appendChild(badge);
    }

    async function copyPageToLang(sourceLang, sourceSlug, targetLang, targetSlug) {
        const formData = new FormData();
        formData.append('action', 'copy-page');
        formData.append('csrf_token', CSRF_TOKEN);
        formData.append('source', pageContentKey(sourceLang, sourceSlug));
        formData.append('targetLang', targetLang);
        formData.append('slug', targetSlug);

        const response = await fetch('api.php', { method: 'POST', body: formData });
        const result = await response.json();
        if (!result.success) {
            throw new Error(result.message || 'Error creating page');
        }
        return result;
    }

    async function duplicatePage(lang, slug) {
        const formData = new FormData();
        formData.append('action', 'duplicate-page');
        formData.append('csrf_token', CSRF_TOKEN);
        formData.append('source', pageContentKey(lang, slug));

        const response = await fetch('api.php', { method: 'POST', body: formData });
        const result = await response.json();
        if (!result.success) {
            throw new Error(result.message || 'Error duplicating page');
        }
        return result.data;
    }

    async function deletePage(pageName) {
        const formData = new FormData();
        formData.append('action', 'delete-page');
        formData.append('csrf_token', CSRF_TOKEN);
        formData.append('page', pageName);

        const response = await fetch('api.php', { method: 'POST', body: formData });
        const result = await response.json();
        if (!result.success) {
            throw new Error(result.message || 'Error deleting page');
        }
        return result.data;
    }

    async function trashCurrentPage() {
        if (!currentPage) return;
        try {
            const result = await deletePage(currentPage);
            showToast(t('toast.page_trashed'), 'success');
            if (result.pageList) applyPageList(result.pageList);
            showPageList();
        } catch (err) {
            showToast(err.message, 'error');
        }
    }

    // Status (all / published / private / trash) and view language as WordPress-style filter links
    function renderPageFilterLinks(target, inTrash) {
        if (!pageListCache) return;
        const { pages, languages } = pageListCache;
        const viewLang = document.getElementById('pageListLang').value;
        const versions = pages.map(page => page.languages[viewLang]).filter(v=>v&&PageDirectory.matches(v));
        const count = status => versions.filter(v => (v.visibility || 'public') === status).length;
        const status = (value, label, total) => ({ value, label, count: total, active: !inTrash && pageStatusFilter === value, onSelect() {
            pageStatusFilter = value;
            dashboardListPages.pages = 1;
            if (inTrash) showPageList(); else renderPageList(pageListCache, viewLang);
        } });
        const langs = Object.keys(languages);
        renderFilterLinks(target, [
            { items: [
                status('all', t('filter.all'), versions.length),
                status('public', t('filter.published'), count('public')),
                status('draft', t('filter.draft'), count('draft')),
                status('private', t('filter.private'), count('private')),
                { value: 'trash', label: t('pages.trash'), count: pageTrashCount, active: inTrash, onSelect: showTrash }
            ] },
            !inTrash && langs.length > 1 && { label: t('filter.language'), icon: 'language', items: langs.map(lang => ({
                value: lang, label: languages[lang], count: pages.filter(page => page.languages[lang]).length,
                active: lang === viewLang, onSelect() { renderPageListForLang(lang); }
            })) }
        ]);
    }

    function showPageList(pushHistory = true) {
        document.getElementById('pageListContainer').style.display = 'block';
        document.getElementById('trashContainer').style.display = 'none';
        document.getElementById('editorContainer').style.display = 'none';
        document.getElementById('backupContainer').hidden = true;
        currentPage = null;
        currentContent = null;
        if (typeof isDirty !== 'undefined') isDirty = false;
        // Update topbar
        const topbarTitle = document.getElementById('topbarTitle');
        if (topbarTitle) topbarTitle.textContent = t('pages.title');
        // Hide topbar selectors, show them only when editing
        loadPageList();
        if (pushHistory) {
            updateDashboardHash('content');
        }
    }

    // ============================================================
    // TRASH
    // ============================================================

    async function showTrash() {
        document.getElementById('pageListContainer').style.display = 'none';
        document.getElementById('editorContainer').style.display = 'none';
        document.getElementById('backupContainer').hidden = true;
        document.getElementById('trashContainer').style.display = 'block';
        const topbarTitle = document.getElementById('topbarTitle');
        if (topbarTitle) topbarTitle.textContent = t('trash.title');
        await loadTrash();
    }

    async function loadTrash() {
        try {
            const response = await fetch('api.php?action=list-trash&_=' + Date.now());
            const result = await response.json();
            if (result.success) {
                renderTrash(result.data);
            }
        } catch (error) {
            console.error('Error loading trash:', error);
        }
    }

    function renderTrash(items) {
        pageTrashCount = (items || []).length;
        renderPageFilterLinks(document.getElementById('trashFilterLinks'), true);
        const tbody = document.getElementById('trashBody');
        const emptyMsg = document.getElementById('trashEmptyMsg');
        const emptyBtn = document.getElementById('emptyTrashBtn');
        const table = document.getElementById('trashTable');
        tbody.innerHTML = '';

        if (!items || items.length === 0) {
            table.style.display = 'none';
            emptyMsg.style.display = 'block';
            emptyBtn.style.display = 'none';
            renderAdminListFooter('trashListFooter', 'trash', 0, getDashboardPageSize(), function() {
                renderTrash(items);
            }, 'trashListFooterTop');
            return;
        }

        table.style.display = '';
        emptyMsg.style.display = 'none';
        emptyBtn.style.display = '';

        const pageSize = getDashboardPageSize();
        const paged = pageSlice(items, 'trash', pageSize);
        renderAdminListFooter('trashListFooter', 'trash', items.length, pageSize, function() {
            renderTrash(items);
        }, 'trashListFooterTop');

        paged.items.forEach(item => {
            const tr = document.createElement('tr');

            const tdTitle = document.createElement('td');
            tdTitle.className = 'page-list-cell-title';
            tdTitle.textContent = item.title;
            tr.appendChild(tdTitle);

            const tdPage = document.createElement('td');
            tdPage.textContent = item.page;
            tdPage.className = 'page-list-cell-slug';
            tr.appendChild(tdPage);

            const tdDate = document.createElement('td');
            tdDate.className = 'page-list-cell-date';
            tdDate.textContent = item.deletedDate + ' ' + item.deletedTime;
            tr.appendChild(tdDate);

            const tdActions = document.createElement('td');
            tdActions.className = 'page-list-cell-actions';

            const restoreBtn = document.createElement('button');
            restoreBtn.className = 'btn btn-primary btn-sm';
            restoreBtn.textContent = t('btn.restore');
            restoreBtn.onclick = async () => {
                restoreBtn.disabled = true;
                restoreBtn.textContent = '...';
                try {
                    const formData = new FormData();
                    formData.append('action', 'restore-page');
                    formData.append('csrf_token', CSRF_TOKEN);
                    formData.append('filename', item.filename);
                    const response = await fetch('api.php', { method: 'POST', body: formData });
                    const result = await response.json();
                    if (result.success) {
                        showToast(t('toast.page_restored'), 'success');
                        if (result.data?.pageList) applyPageList(result.data.pageList);
                        loadTrash();
                    } else {
                        showToast(result.message || 'Error', 'error');
                        restoreBtn.disabled = false;
                        restoreBtn.textContent = t('btn.restore');
                    }
                } catch (err) {
                    showToast(err.message, 'error');
                    restoreBtn.disabled = false;
                    restoreBtn.textContent = t('btn.restore');
                }
            };
            tdActions.appendChild(restoreBtn);

            const delBtn = document.createElement('button');
            delBtn.className = 'btn btn-danger btn-sm';
            delBtn.textContent = t('btn.delete');
            delBtn.onclick = () => {
                showModal(t('modal.delete_permanently'), t('modal.delete_confirm', {title: item.title, page: item.page}), async () => {
                    closeModal();
                    try {
                        const formData = new FormData();
                        formData.append('action', 'delete-trash');
                        formData.append('csrf_token', CSRF_TOKEN);
                        formData.append('filename', item.filename);
                        const response = await fetch('api.php', { method: 'POST', body: formData });
                        const result = await response.json();
                        if (result.success) {
                            showToast(t('toast.page_deleted'), 'success');
                            loadTrash();
                        } else {
                            showToast(result.message || 'Error', 'error');
                        }
                    } catch (err) {
                        showToast(err.message, 'error');
                    }
                });
            };
            tdActions.appendChild(delBtn);

            tr.appendChild(tdActions);
            tbody.appendChild(tr);
        });
    }

    async function emptyTrash() {
        showModal(t('modal.empty_trash'), t('modal.empty_trash_confirm'), async () => {
            closeModal();
            try {
                const formData = new FormData();
                formData.append('action', 'empty-trash');
                formData.append('csrf_token', CSRF_TOKEN);
                const response = await fetch('api.php', { method: 'POST', body: formData });
                const result = await response.json();
                if (result.success) {
                    showToast(result.message || t('toast.trash_emptied'), 'success');
                    loadTrash();
                } else {
                    showToast(result.message || 'Error', 'error');
                }
            } catch (err) {
                showToast(err.message, 'error');
            }
        });
    }

    // Parent choice for the new-page and move dialogs: every page of the language, indented by depth.
    // The home page and (when moving) the page itself with its subpages are left out.
    function parentPageOptions(lang, selected = '', exclude = '') {
        const pages = (pageListCache?.pages || [])
            .filter(p => p.languages?.[lang]?.exists)
            .map(p => ({ path: pageVersionSlug(p, lang), title: p.languages[lang].title || p.title || '' }))
            .filter(p => p.path && p.path !== 'home' && !(exclude && (p.path === exclude || p.path.startsWith(exclude + '/'))))
            .sort((a, b) => a.path.localeCompare(b.path));
        let html = `<option value=""${selected === '' ? ' selected' : ''}>${escapeHtml(t('modal.page_parent_none'))}</option>`;
        for (const p of pages) {
            const depth = p.path.split('/').length - 1;
            html += `<option value="${escapeHtml(p.path)}"${p.path === selected ? ' selected' : ''}>${'   '.repeat(depth)}${escapeHtml(p.title)} (/${escapeHtml(p.path)})</option>`;
        }
        return html;
    }

    function slugifyPageTitle(text) {
        return String(text || '').toLowerCase()
            .replace(/[äöüß]/g, m => ({ä:'ae',ö:'oe',ü:'ue',ß:'ss'})[m])
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-|-$/g, '');
    }

    const PAGE_SEGMENT_PATTERN = /^[a-z0-9]+(?:-[a-z0-9]+)*$/;

    function joinPagePath(parent, segment) {
        return (parent ? parent + '/' : '') + segment;
    }

    // New page modal: title, parent page and the last part of the address
    function showNewPageModal() {
        const lang = document.getElementById('pageListLang').value;
        const overlay = document.getElementById('modalOverlay');
        const title = document.getElementById('modalTitle');
        const text = document.getElementById('modalText');
        const confirmBtn = document.getElementById('modalConfirm');

        title.textContent = t('modal.new_page');
        text.innerHTML =
            '<div class="modal-form">' +
                '<label class="modal-label">' + t('modal.new_page_title') + '<input type="text" id="newPageTitle" class="modal-input" placeholder="' + t('modal.new_page_title_placeholder') + '" autofocus></label>' +
                '<label class="modal-label">' + t('modal.page_parent') + '<select data-native-select id="newPageParent" class="modal-input">' + parentPageOptions(lang,PageDirectory.current()?.slug==='home'?'':PageDirectory.current()?.slug||'') + '</select></label>' +
                '<label class="modal-label">'+escapeHtml(t('directory.type'))+'<select id="newPageContentType" class="modal-input">'+Object.entries(pageListCache.contentTypes||{}).map(([k,d])=>'<option value="'+escapeHtml(k)+'"'+(k===(PageDirectory.current()?.childType||'page')?' selected':'')+'>'+escapeHtml(d.label)+'</option>').join('')+'</select></label>' +
                '<label class="modal-label">' + t('modal.new_page_slug') + '<input type="text" id="newPageSlug" class="modal-input" placeholder="' + t('modal.new_page_slug_placeholder') + '"><span class="modal-hint">' + t('modal.new_page_slug_hint') + '</span></label>' +
                '<p class="modal-hint modal-address">' + t('modal.page_address') + ': <code id="newPageAddress">/</code></p>' +
            '</div>';

        confirmBtn.textContent = t('modal.create_page');
        confirmBtn.className = 'btn btn-primary';
        confirmBtn.style.display = '';
        overlay.style.display = 'flex';
        overlay.setAttribute('aria-hidden', 'false');

        const titleInput = document.getElementById('newPageTitle');
        const parentSelect = document.getElementById('newPageParent');
        PageDirectory.enhanceParentSelect(parentSelect,'slug');
        const slugInput = document.getElementById('newPageSlug');
        const address = document.getElementById('newPageAddress');
        let slugManuallyEdited = false;
        const updateAddress = () => { address.textContent = '/' + joinPagePath(parentSelect.value, slugInput.value.trim()); };

        titleInput.addEventListener('input', () => {
            if (!slugManuallyEdited) slugInput.value = slugifyPageTitle(titleInput.value);
            updateAddress();
        });
        slugInput.addEventListener('input', () => { slugManuallyEdited = true; updateAddress(); });
        parentSelect.addEventListener('change', ()=>{updateAddress();const type=document.getElementById('newPageContentType');type.value=PageDirectory.nodes().find(n=>n.slug===parentSelect.value)?.childType||'page';type.dispatchEvent(new Event('change',{bubbles:true}));});
        updateAddress();

        confirmBtn.onclick = async () => {
            const pageTitle = titleInput.value.trim();
            const segment = slugInput.value.trim();
            if (!pageTitle) { titleInput.focus(); return; }
            if (!PAGE_SEGMENT_PATTERN.test(segment)) {
                slugInput.focus();
                return;
            }
            const pageSlug = joinPagePath(parentSelect.value, segment);

            confirmBtn.disabled = true;
            confirmBtn.textContent = '...';
            try {
                const parentNode=PageDirectory.nodes().find(n=>n.slug===parentSelect.value);
                const result = await createPage(lang, pageTitle, pageSlug, document.getElementById('newPageContentType').value,parentNode?.id||'');
                closeModal();
                showToast(t('toast.page_created', {title: pageTitle}), 'success');
                if (result.pageList) applyPageList(result.pageList);
            } catch (err) {
                showToast(err.message, 'error');
                confirmBtn.disabled = false;
                confirmBtn.textContent = t('modal.create_page');
            }
        };

        setTimeout(() => titleInput.focus(), 100);
    }

    // Move dialog (Basics → "Move / rename …"): new parent and last segment; the API renames the page
    // and its subpages, rewrites links, redirects the old address and updates the menus
    function showMovePageModal() {
        if (!currentPage) return;
        if (isDirty) { showToast(t('editor.page_move_save_first'), 'error'); return; }
        const lang = currentPage.slice(0, 2);
        const path = currentPage.slice(3).replace(/__/g, '/');
        const parent = path.includes('/') ? path.slice(0, path.lastIndexOf('/')) : '';
        const segment = path.split('/').pop();
        const html =
            '<div class="modal-form">' +
                '<p class="modal-hint">' + escapeHtml(t('modal.move_page_hint')) + '</p>' +
                '<label class="modal-label">' + t('modal.page_parent') + '<select data-native-select id="movePageParent" class="modal-input">' + parentPageOptions(lang, parent, path) + '</select></label>' +
                '<label class="modal-label">' + t('modal.new_page_slug') + '<input type="text" id="movePageSlug" class="modal-input" value="' + escapeHtml(segment) + '"></label>' +
                '<p class="modal-hint modal-address">' + t('modal.page_address') + ': <code id="movePageAddress">/' + escapeHtml(path) + '</code></p>' +
            '</div>';
        showModal(t('modal.move_page'), html, async () => {
            const parentSelect = document.getElementById('movePageParent');
            const slugInput = document.getElementById('movePageSlug');
            const confirmBtn = document.getElementById('modalConfirm');
            const seg = slugInput.value.trim();
            if (!PAGE_SEGMENT_PATTERN.test(seg)) { slugInput.focus(); return; }
            const newPath = joinPagePath(parentSelect.value, seg);
            if (newPath === path) { closeModal(); return; }
            confirmBtn.disabled = true;
            confirmBtn.textContent = '...';
            try {
                const formData = new FormData();
                formData.append('action', 'move-page');
                formData.append('csrf_token', CSRF_TOKEN);
                formData.append('page', currentPage);
                formData.append('slug', newPath);
                formData.append('parentId',PageDirectory.nodes().find(n=>n.slug===parentSelect.value)?.id||'');
                const result = await fetch('api.php', { method: 'POST', body: formData }).then(r => r.json());
                if (!result.success) throw new Error(result.message || 'Error moving page');
                closeModal();
                showToast(t('toast.page_moved', {url: '/' + newPath}), 'success');
                if (result.data?.pageList) applyPageList(result.data.pageList);
                await openPageFromList(lang, newPath);
            } catch (err) {
                showToast(err.message, 'error');
                confirmBtn.disabled = false;
                confirmBtn.textContent = t('modal.move_page_confirm');
            }
        }, { html: true, confirmText: t('modal.move_page_confirm'), confirmClass: 'btn btn-primary', focusSelector: '#movePageSlug' });
        const parentSelect = document.getElementById('movePageParent');
        PageDirectory.enhanceParentSelect(parentSelect,'slug');
        const slugInput = document.getElementById('movePageSlug');
        const address = document.getElementById('movePageAddress');
        const updateAddress = () => { address.textContent = '/' + joinPagePath(parentSelect.value, slugInput.value.trim()); };
        parentSelect.addEventListener('change', updateAddress);
        slugInput.addEventListener('input', updateAddress);
    }

    async function createPage(lang, title, slug, contentType='', parentId='') {
        const formData = new FormData();
        formData.append('action', 'create-page');
        formData.append('csrf_token', CSRF_TOKEN);
        formData.append('lang', lang);
        formData.append('title', title);
        formData.append('slug', slug);
        formData.append('contentType',contentType);
        formData.append('parentId',parentId);

        const response = await fetch('api.php', { method: 'POST', body: formData });
        const result = await response.json();
        if (!result.success) {
            throw new Error(result.message || 'Error creating page');
        }
        return result.data;
    }

    // A custom template's JSON has no field types: its rendered editor markup tells which fields
    // are HTML. Without that answer they stay plain text boxes, the value is not touched either way.
    async function loadHtmlFieldPaths(url) {
        htmlFieldPaths = new Set(pageListCache?.contentTypes?.[currentContent?.contentType]?.htmlFields||[]);
        if (Array.isArray(currentContent.sections)) return;
        try {
            const html = await fetch(url, { cache: 'no-store' }).then(r => r.text());
            new DOMParser().parseFromString(html, 'text/html').querySelectorAll('.editable-field-html[data-field]').forEach(el => {
                if (el.dataset.page === currentPage) htmlFieldPaths.add(el.dataset.field);
            });
        } catch (error) {
            console.warn('HTML fields not detected:', error);
        }
    }

    // Load content
    async function loadContent(pushHistory = true) {
        const lang = document.getElementById('langSelect').value;
        const page = document.getElementById('pageSelect').value;
        currentPage = pageContentKey(lang, page);

        try {
            const response = await fetch(`api.php?action=load&page=${currentPage}`);
            const result = await response.json();

            if (result.success) {
                currentContent = result.data;
                isDirty = false; // Freshly loaded data has no pending editor changes.
                const _defLang = '<?php echo SITE_LANG_DEFAULT; ?>';
                const _viewPath = page === 'home' ? '' : page; // the start page lives at the root, /home is not a page
                const _viewUrl = (lang === _defLang) ? '../' + _viewPath : '../' + lang + '/' + _viewPath;
                await loadHtmlFieldPaths(_viewUrl);
                currentSeoHealth = getPageSeoHealth(lang, page);
                clearUndoHistory();
                renderEditor();
                loadBackups();
                // Hide page list, show editor
                document.getElementById('pageListContainer').style.display = 'none';
                document.getElementById('editorContainer').style.display = 'block';
                document.getElementById('backupContainer').hidden = false;
                document.getElementById('toggleAllBtn').style.display = '';
                allExpanded = false;
                document.getElementById('toggleAllBtn').textContent = t('editor.expand_all');
                // Update topbar title
                const topbarTitle = document.getElementById('topbarTitle');
                if (topbarTitle) topbarTitle.textContent = t('editor.title');
                // Update View button URL
                const viewBtn = document.getElementById('editorViewBtn');
                if (viewBtn) {
                    viewBtn.href = _viewUrl;
                    viewBtn.onclick = e => viewWithUnsavedCheck(e, viewBtn, () => isDirty, saveContent);
                }

                window.NbPageTools?.refreshHealth('page');

                // Push history state so browser back button returns to page list
                if (pushHistory) {
                    history.pushState({ view: 'editor', page: currentPage }, '', DASHBOARD_PATH + '#page/' + currentPage);
                }

            } else {
                showToast(result.message, 'error');
            }
        } catch (error) {
            showToast(t('toast.error_loading', {message: error.message}), 'error');
        }
    }

    // Read-only meta keys that should not be editable
    const META_KEYS = new Set(['page', 'path', 'lang', 'lastModified', 'siteId', 'structure', 'contentType', 'migration', 'migrationOriginalTitle', 'migrationOriginalBody', 'editorLayout']); // path changes via "Move / rename"
    // Keys that get their own special renderer
    const SPECIAL_KEYS = new Set(['sections']);
    // Keys rendered in the dedicated "Page Settings" panel
    const PAGE_SETTINGS_KEYS = new Set(['title', 'description', 'image', 'imageAlt', 'nav', 'breadcrumb', 'visibility', 'published', 'seo']);

    function isEditableTopLevelContentKey(key) {
        return !META_KEYS.has(key) && !PAGE_SETTINGS_KEYS.has(key) && !SPECIAL_KEYS.has(key);
    }

    function createEditorShell(container) {
        const shell = document.createElement('div');
        shell.className = 'ce-editor-shell';

        const tabs = document.createElement('div');
        tabs.className = 'ce-editor-tabs';
        const tabDefs = [
            ['content', t('editor.tab_content')],
            ['settings', t('editor.page_settings')],
            ['seo', t('editor.seo')],
            ['access', t('editor.settings_access')]
        ];
        tabDefs.forEach(([id, label], index) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'ce-editor-tab' + (index === 0 ? ' active' : '');
            btn.dataset.editorTab = id;
            btn.textContent = label;
            btn.addEventListener('click', () => activateEditorTab(id));
            tabs.appendChild(btn);
        });
        shell.appendChild(tabs);

        const panelsWrap = document.createElement('div');
        panelsWrap.className = 'ce-editor-panels';
        const panels = {};
        tabDefs.forEach(([id], index) => {
            const panel = document.createElement('div');
            panel.className = 'ce-editor-panel' + (index === 0 ? ' active' : '');
            panel.dataset.editorPanel = id;
            panels[id] = panel;
            panelsWrap.appendChild(panel);
        });
        shell.appendChild(panelsWrap);
        container.appendChild(shell);
        return panels;
    }

    function activateEditorTab(tabId) {
        document.querySelectorAll('.ce-editor-tab').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.editorTab === tabId);
        });
        document.querySelectorAll('.ce-editor-panel').forEach(panel => {
            panel.classList.toggle('active', panel.dataset.editorPanel === tabId);
        });
    }

    // Render the page metadata panels (basics, SEO, access, navigation)
    function renderPageSettings(panels) {
        const createSettingsSection = (panel, className, title, subtitle = '') => {
            const section = document.createElement('section');
            section.className = `ce-settings-card ${className}`;
            const header = document.createElement('div');
            header.className = 'ce-settings-card__header';
            header.innerHTML = `<h4>${title}</h4>${subtitle ? `<p>${subtitle}</p>` : ''}`;
            section.appendChild(header);
            const sectionBody = document.createElement('div');
            sectionBody.className = 'ce-settings-card__body';
            section.appendChild(sectionBody);
            panel.appendChild(section);
            return sectionBody;
        };

        const basicsBody = createSettingsSection(panels.settings, 'ce-settings-card--basics', t('editor.settings_basics'));
        const navBody = createSettingsSection(panels.settings, 'ce-settings-card--navigation', t('editor.settings_navigation'));
        const seoBody = createSettingsSection(panels.seo, 'ce-settings-card--seo', t('editor.seo'), t('editor.seo_hint'));
        const accessBody = createSettingsSection(panels.access, 'ce-settings-card--access', t('editor.settings_access'));

        // Title
        const titleField = document.createElement('div');
        titleField.className = 'ce-field';
        titleField.innerHTML = `<label class="ce-field-label">${t('editor.meta_title')}</label>`;
        const titleInput = document.createElement('input');
        titleInput.type = 'text';
        titleInput.className = 'ce-input';
        titleInput.value = currentContent.title || '';
        titleInput.dataset.path = 'title';
        titleInput.addEventListener('input', () => markDirty());
        titleField.appendChild(titleInput);
        basicsBody.appendChild(titleField);

        // Description
        const descField = document.createElement('div');
        descField.className = 'ce-field';
        descField.innerHTML = `<label class="ce-field-label">${t('editor.meta_description')}</label>`;
        const descInput = document.createElement('textarea');
        descInput.className = 'ce-textarea';
        descInput.rows = 2;
        descInput.value = currentContent.description || '';
        descInput.dataset.path = 'description';
        descInput.addEventListener('input', () => markDirty());
        descField.appendChild(descInput);
        basicsBody.appendChild(descField);

        // Address of this language version, with the move dialog (not for the home page)
        const pagePath = currentPage.slice(3).replace(/__/g, '/');
        const addressField = document.createElement('div');
        addressField.className = 'ce-field';
        addressField.innerHTML = `<label class="ce-field-label">${t('editor.page_address')}</label>
            <div class="ce-address-row"><code class="ce-address">/${escapeHtml(pagePath === 'home' ? '' : pagePath)}</code>${pagePath !== 'home' ? `<button type="button" class="btn btn-secondary btn-sm" onclick="showMovePageModal()">${t('editor.page_address_change')}</button>` : ''}</div>`;
        basicsBody.appendChild(addressField);

        // Page image: title image of the page and the image on overview cards of the parent page
        const imageValue = String(currentContent.image || '');
        const imageField = document.createElement('div');
        imageField.className = 'ce-field';
        imageField.innerHTML = `<label class="ce-field-label">${t('editor.page_image')}</label>`;
        const imagePreview = document.createElement('div');
        imagePreview.className = 'ce-image-preview';
        imagePreview.innerHTML = `<img src="${escapeHtml(imageValue.startsWith('/') ? '..' + imageValue : imageValue)}" alt="" onerror="this.style.display='none'"${imageValue ? '' : ' style="display:none"'}>`;
        imageField.appendChild(imagePreview);
        const imageRow = document.createElement('div');
        imageRow.className = 'ce-image-input-row';
        const imageInput = document.createElement('input');
        imageInput.type = 'text';
        imageInput.className = 'ce-input';
        imageInput.value = imageValue;
        imageInput.placeholder = '/assets/images/...';
        imageInput.dataset.path = 'image';
        imageInput.addEventListener('input', () => {
            markDirty();
            const img = imagePreview.querySelector('img');
            if (img) { img.src = imageInput.value.startsWith('/') ? '..' + imageInput.value : imageInput.value; img.style.display = imageInput.value ? '' : 'none'; }
        });
        imageRow.appendChild(imageInput);
        const imageBrowse = document.createElement('button');
        imageBrowse.type = 'button';
        imageBrowse.className = 'btn btn-secondary btn-sm';
        imageBrowse.textContent = t('btn.browse');
        imageBrowse.addEventListener('click', () => browseImageForField(imageInput, imagePreview));
        imageRow.appendChild(imageBrowse);
        imageField.appendChild(imageRow);
        const imageHint = document.createElement('small');
        imageHint.className = 'form-hint';
        imageHint.textContent = t('editor.page_image_hint');
        imageField.appendChild(imageHint);
        basicsBody.appendChild(imageField);

        const imageAltField = document.createElement('div');
        imageAltField.className = 'ce-field';
        imageAltField.innerHTML = `<label class="ce-field-label">${t('editor.page_image_alt')}</label>`;
        const imageAltInput = document.createElement('input');
        imageAltInput.type = 'text';
        imageAltInput.className = 'ce-input';
        imageAltInput.value = currentContent.imageAlt || '';
        imageAltInput.dataset.path = 'imageAlt';
        imageAltInput.addEventListener('input', () => markDirty());
        imageAltField.appendChild(imageAltInput);
        basicsBody.appendChild(imageAltField);

        const seo = currentContent.seo || {};
        const seoField = document.createElement('div');
        seoField.className = 'ce-field ce-field--stacked';
        const seoWrap = document.createElement('div');
        seoWrap.className = 'ce-seo-grid';
        seoWrap.innerHTML = `
            ${AI_FEATURES_ENABLED ? `<div class="ce-ai-seo-actions ce-form-tile--wide">
                <button type="button" class="btn btn-secondary btn-sm ce-ai-fill-all" onclick="generateSeoFields('all')">${icon('ai', 14)} ${t('editor.ai_fill_seo')}</button>
                <span class="ce-ai-status" id="seoAiStatus"></span>
            </div>` : ''}
            <label class="ce-form-tile ce-form-tile--wide"><span class="ce-label-with-action">${t('editor.seo_title')}${AI_FEATURES_ENABLED ? `<button type="button" class="ce-ai-field-btn" onclick="generateSeoFields('title')" title="${escapeHtml(t('editor.ai_fill_field'))}" aria-label="${escapeHtml(t('editor.ai_fill_field'))}">${icon('ai', 13)}</button>` : ''}</span><input type="text" class="ce-input" id="seoTitle" value="${escapeHtml(seo.title || '')}"></label>
            <label class="ce-form-tile ce-form-tile--wide ce-form-tile--resizable"><span class="ce-label-with-action">${t('editor.seo_description')}${AI_FEATURES_ENABLED ? `<button type="button" class="ce-ai-field-btn" onclick="generateSeoFields('description')" title="${escapeHtml(t('editor.ai_fill_field'))}" aria-label="${escapeHtml(t('editor.ai_fill_field'))}">${icon('ai', 13)}</button>` : ''}</span><textarea class="ce-textarea ce-textarea--manual-resize" id="seoDescription" rows="2">${escapeHtml(seo.description || '')}</textarea><span class="ce-textarea-resize-handle" aria-hidden="true"></span></label>
            <div class="ce-form-tile--wide"><label class="ce-form-tile ce-form-tile--wide ce-form-tile--resizable"><span class="ce-label-with-action">${t('editor.seo_answer_summary')}${AI_FEATURES_ENABLED ? `<button type="button" class="ce-ai-field-btn" onclick="generateSeoFields('answerSummary')" title="${escapeHtml(t('editor.ai_fill_field'))}" aria-label="${escapeHtml(t('editor.ai_fill_field'))}">${icon('ai', 13)}</button>` : ''}</span><textarea class="ce-textarea ce-textarea--manual-resize" id="seoAnswerSummary" aria-describedby="seoAnswerSummaryHelp" rows="2">${escapeHtml(seo.answerSummary || '')}</textarea><span class="ce-textarea-resize-handle" aria-hidden="true"></span></label><small class="form-hint" id="seoAnswerSummaryHelp">${escapeHtml(t('editor.seo_answer_summary_hint'))}</small></div>
            <label class="ce-form-tile"><span>${t('editor.seo_canonical')}</span><input type="url" class="ce-input" id="seoCanonical" value="${escapeHtml(seo.canonical || '')}"></label>
            <label class="ce-form-tile"><span>Robots</span><select class="ce-input" id="seoRobots">
                    <option value="index, follow">${t('editor.seo_robots_index')}</option>
                    <option value="noindex, follow">${t('editor.seo_robots_noindex')}</option>
                    <option value="noindex, nofollow">${t('editor.seo_robots_private')}</option>
                </select></label>
            <label class="ce-form-tile"><span class="ce-label-with-action">${t('editor.seo_og_title')}${AI_FEATURES_ENABLED ? `<button type="button" class="ce-ai-field-btn" onclick="generateSeoFields('ogTitle')" title="${escapeHtml(t('editor.ai_fill_field'))}" aria-label="${escapeHtml(t('editor.ai_fill_field'))}">${icon('ai', 13)}</button>` : ''}</span><input type="text" class="ce-input" id="seoOgTitle" value="${escapeHtml(seo.ogTitle || '')}"></label>
            <label class="ce-form-tile ce-form-tile--resizable"><span class="ce-label-with-action">${t('editor.seo_og_description')}${AI_FEATURES_ENABLED ? `<button type="button" class="ce-ai-field-btn" onclick="generateSeoFields('ogDescription')" title="${escapeHtml(t('editor.ai_fill_field'))}" aria-label="${escapeHtml(t('editor.ai_fill_field'))}">${icon('ai', 13)}</button>` : ''}</span><textarea class="ce-textarea ce-textarea--manual-resize" id="seoOgDescription" rows="2">${escapeHtml(seo.ogDescription || '')}</textarea><span class="ce-textarea-resize-handle" aria-hidden="true"></span></label>
            <div class="ce-form-tile ce-form-tile--wide">
                <span>${t('editor.seo_og_image')}</span>
                <div class="ce-image-input-row">
                    <input type="text" class="ce-input" id="seoOgImage" placeholder="/assets/images/og-image.jpg" value="${escapeHtml(seo.ogImage || '')}">
                    <button type="button" class="btn btn-secondary btn-sm" onclick="browseSeoOgImage()">${t('btn.browse')}</button>
                </div>
                ${AI_FEATURES_ENABLED ? `<p class="ai-field-hint"${dashboardAiImageUsable ? '' : ' hidden'}>${t('ai.image_field_hint')} <button type="button" class="btn btn-secondary btn-sm" onclick="openAiImageGenerator(getSeoOgImagePrompt(), '16:9')">${t('ai.open_image_generator')}</button></p>` : ''}
            </div>
            <label class="ce-nav-check ce-nav-check--standalone"><input type="checkbox" id="seoSitemap"> ${t('editor.seo_sitemap')}</label>
        `;
        seoWrap.querySelector('#seoRobots').value = seo.robots || 'index, follow';
        seoWrap.querySelector('#seoSitemap').checked = seo.sitemap !== false;
        seoWrap.querySelectorAll('input, textarea, select').forEach(inp => inp.addEventListener('input', () => markDirty()));
        seoWrap.querySelectorAll('input[type="checkbox"]').forEach(inp => inp.addEventListener('change', () => markDirty()));
        seoField.appendChild(seoWrap);
        seoBody.appendChild(seoField);
        refreshSeoAiButtons();
        if (AI_FEATURES_ENABLED && !currentAiSettings) {
            loadAiSettings().then(refreshSeoAiButtons).catch(refreshSeoAiButtons);
        }

        // Nav locations
        const navField = document.createElement('div');
        navField.className = 'ce-field ce-field--stacked';
        navField.innerHTML = `<label class="ce-card-field-label">${t('editor.nav_locations')}</label>`;
        const navRow = document.createElement('div');
        navRow.className = 'ce-nav-checkboxes';
        const navLocations = currentContent.nav || ['header'];
        const registeredMenus = window.NB_MENUS || {};
        const menuIds = Object.keys(registeredMenus);
        const customLocations = navLocations.filter(l => !menuIds.includes(l));
        const adminLang = document.getElementById('langSelect')?.value || document.documentElement.lang || 'en';

        // A managed menu (Menus & Footer) shows whether it holds this page.
        const pageKey = currentPage || '';
        const pageLang = pageKey.slice(0, Math.max(0, pageKey.indexOf('_')));
        const pageSlug = pageKey.slice(pageKey.indexOf('_') + 1).replaceAll('__', '/');
        const menuHasPage = (items, slug) => (items || []).some(item => item && (item.page === slug || menuHasPage(item.children, slug)));

        menuIds.forEach(menuId => {
            const menu = registeredMenus[menuId];
            const label = document.createElement('label');
            label.className = 'ce-nav-check';
            const cb = document.createElement('input');
            cb.type = 'checkbox';
            cb.dataset.navLocation = menuId;
            const managedItems = menu.items && Array.isArray(menu.items[pageLang]) ? menu.items[pageLang] : null;
            cb.checked = managedItems ? menuHasPage(managedItems, pageSlug) : navLocations.includes(menuId);
            cb.addEventListener('change', () => markDirty());
            label.appendChild(cb);
            const displayName = (menu.label && (menu.label[adminLang] || menu.label['en'])) || menuId;
            label.appendChild(document.createTextNode(' ' + displayName));
            navRow.appendChild(label);
        });

        navField.appendChild(navRow);

        // Custom locations (add-row pattern)
        const customContainer = document.createElement('div');
        customContainer.id = 'navCustomContainer';
        customContainer.className = 'ce-breadcrumb-editor ce-nav-custom-editor';
        customLocations.forEach(loc => {
            customContainer.appendChild(createNavCustomRow(loc));
        });
        const addNavBtn = document.createElement('button');
        addNavBtn.type = 'button';
        addNavBtn.className = 'btn btn-secondary btn-sm';
        addNavBtn.textContent = '+ ' + t('editor.nav_add_custom');
        addNavBtn.addEventListener('click', () => {
            customContainer.insertBefore(createNavCustomRow(''), addNavBtn);
            markDirty();
        });
        customContainer.appendChild(addNavBtn);
        navField.appendChild(customContainer);
        navBody.appendChild(navField);

        // Breadcrumb editor
        const bcField = document.createElement('div');
        bcField.className = 'ce-field ce-field--stacked';
        bcField.innerHTML = `<label class="ce-card-field-label">${t('editor.breadcrumb')}</label>
            <small class="form-hint ce-card-field-hint">${t('editor.breadcrumb_hint')}</small>`;
        const bcContainer = document.createElement('div');
        bcContainer.id = 'breadcrumbEditor';
        bcContainer.className = 'ce-breadcrumb-editor';

        const crumbs = currentContent.breadcrumb || [];
        crumbs.forEach((crumb, i) => bcContainer.appendChild(createBreadcrumbRow(crumb, i)));

        const addBtn = document.createElement('button');
        addBtn.type = 'button';
        addBtn.className = 'btn btn-secondary btn-sm';
        addBtn.textContent = '+ ' + t('editor.breadcrumb_add');
        addBtn.addEventListener('click', () => {
            bcContainer.insertBefore(createBreadcrumbRow({label: '', href: ''}, bcContainer.children.length), addBtn);
            markDirty();
        });
        bcContainer.appendChild(addBtn);
        bcField.appendChild(bcContainer);
        navBody.appendChild(bcField);

        // Visibility / password protection
        const visibility = currentContent.visibility || {};
        const visField = document.createElement('div');
        visField.className = 'ce-field ce-field--stacked';
        const visWrap = document.createElement('div');
        visWrap.className = 'ce-visibility-grid';
        visWrap.innerHTML = `
            <label class="ce-form-tile"><span>${t('editor.visibility')}</span><select class="ce-input" id="pageVisibilityStatus" data-native-select>
                    <option value="public">${t('editor.visibility_public')}</option>
                    <option value="private">${t('editor.visibility_private')}</option>
                </select></label>
            <label class="ce-form-tile"><span>${t('editor.visibility_password')}</span><input type="password" class="ce-input" id="pageVisibilityPassword"></label>
            <label class="ce-form-tile"><span>${t('editor.visibility_title')}</span><input type="text" class="ce-input" id="pageVisibilityTitle" value="${escapeHtml(visibility.title || '')}"></label>
            <label class="ce-form-tile ce-form-tile--wide"><span>${t('editor.visibility_text')}</span><textarea class="ce-textarea" id="pageVisibilityText" rows="2">${escapeHtml(visibility.text || '')}</textarea></label>
            <small class="form-hint">${visibility.passwordHash ? t('editor.visibility_password_set') : t('editor.visibility_password_hint')}</small>
        `;
        visWrap.querySelector('#pageVisibilityStatus').value = visibility.status || 'public';
        visWrap.querySelectorAll('input, textarea, select').forEach(inp => inp.addEventListener('input', () => markDirty()));
        visField.appendChild(visWrap);
        accessBody.appendChild(visField);

    }

    function seoAiIsUsable() {
        var settings = currentAiSettings || {};
        return !!settings.enabled && !!(settings.features && settings.features.seoTextGeneration) && aiProviderIsConfigured(settings);
    }

    function refreshSeoAiButtons() {
        var usable = seoAiIsUsable();
        document.querySelectorAll('.ce-ai-fill-all, .ce-ai-field-btn').forEach(function(btn) {
            btn.disabled = !usable;
            btn.title = usable ? t('editor.ai_fill_field') : t('ai.not_configured_text');
        });
        syncAiImageHints();
        var status = document.getElementById('seoAiStatus');
        if (status) status.textContent = usable ? '' : t('editor.ai_unavailable');
    }

    function collectSeoAiContext() {
        collectPageSettings();
        var selectedLang = document.getElementById('langSelect')?.value || currentContent.lang || '';
        var selectedSlug = document.getElementById('pageSelect')?.value || currentPage || '';
        return {
            lang: selectedLang,
            slug: selectedSlug,
            title: currentContent.title || '',
            description: currentContent.description || '',
            seo: currentContent.seo || {},
            contentText: extractContentText(currentContent).slice(0, 9000)
        };
    }

    function extractContentText(value) {
        var chunks = [];
        var seen = new WeakSet();
        function walk(node, key) {
            if (node == null) return;
            if (typeof node === 'string') {
                var clean = node.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
                if (clean && !/^(src|href|url|image|icon|id|slug|class|style)$/i.test(String(key || ''))) {
                    chunks.push(clean);
                }
                return;
            }
            if (typeof node === 'number' || typeof node === 'boolean') return;
            if (typeof node !== 'object' || seen.has(node)) return;
            seen.add(node);
            if (Array.isArray(node)) {
                node.forEach(function(item) { walk(item, key); });
                return;
            }
            Object.keys(node).forEach(function(childKey) {
                if (['seo', 'nav', 'breadcrumb', 'visibility', 'lastModified'].includes(childKey)) return;
                walk(node[childKey], childKey);
            });
        }
        walk(value, '');
        return chunks.join('\n').slice(0, 12000);
    }

    async function generateSeoFields(field) {
        if (!seoAiIsUsable()) {
            showToast(t('ai.not_configured_text'), 'error');
            refreshSeoAiButtons();
            return;
        }
        var buttons = Array.from(document.querySelectorAll('.ce-ai-fill-all, .ce-ai-field-btn'));
        var status = document.getElementById('seoAiStatus');
        buttons.forEach(function(btn) { btn.disabled = true; });
        if (status) status.textContent = t('editor.ai_generating');
        try {
            var formData = new FormData();
            formData.append('action', 'ai-generate-seo');
            formData.append('field', field || 'all');
            formData.append('context', JSON.stringify(collectSeoAiContext()));
            formData.append('csrf_token', CSRF_TOKEN);
            var response = await fetch('api.php', { method: 'POST', body: formData });
            var result = await response.json();
            if (!result.success) throw new Error(result.message || t('toast.error'));
            applySeoAiFields(result.data && result.data.fields ? result.data.fields : {});
            updateAiUsage(result.data ? result.data.limits : null);
            markDirty();
            if (status) status.textContent = t('editor.ai_done');
        } catch (error) {
            if (status) status.textContent = '';
            showToast(error.message, 'error');
        } finally {
            refreshSeoAiButtons();
        }
    }

    function applySeoAiFields(fields) {
        var map = {
            title: 'seoTitle',
            description: 'seoDescription',
            answerSummary: 'seoAnswerSummary',
            ogTitle: 'seoOgTitle',
            ogDescription: 'seoOgDescription'
        };
        Object.keys(map).forEach(function(key) {
            if (typeof fields[key] !== 'string') return;
            var el = document.getElementById(map[key]);
            if (!el) return;
            el.value = fields[key];
            el.dispatchEvent(new Event('input', { bubbles: true }));
        });
    }

    function createNavCustomRow(value) {
        const row = document.createElement('div');
        row.className = 'ce-breadcrumb-row';
        row.innerHTML = `
            <input type="text" class="ce-input ce-input--sm" placeholder="${t('editor.nav_custom_hint')}" value="${escapeHtml(value)}" data-nav-custom>
            <button type="button" class="btn btn-secondary btn-sm ce-breadcrumb-remove" onclick="this.parentElement.remove(); markDirty();">&times;</button>
        `;
        row.querySelector('input').addEventListener('input', () => markDirty());
        return row;
    }

    function createBreadcrumbRow(crumb, index) {
        const row = document.createElement('div');
        row.className = 'ce-breadcrumb-row';
        row.innerHTML = `
            <input type="text" class="ce-input ce-input--sm" placeholder="${t('editor.breadcrumb_label')}" value="${escapeHtml(crumb.label || '')}" data-bc-label>
            <input type="text" class="ce-input ce-input--sm" placeholder="${t('editor.breadcrumb_href')}" value="${escapeHtml(crumb.href || '')}" data-bc-href>
            <button type="button" class="btn btn-secondary btn-sm ce-breadcrumb-remove" onclick="this.parentElement.remove(); markDirty();">&times;</button>
        `;
        row.querySelectorAll('input').forEach(inp => inp.addEventListener('input', () => markDirty()));
        return row;
    }

    // Collect nav locations and breadcrumb from the page settings panel
    function collectPageSettings() {
        const draft = document.getElementById('pageDraft');
        if (draft) currentContent.published = !draft.checked;
        // Nav locations
        const registeredIds = Object.keys(window.NB_MENUS || {});
        const navLocs = [];
        registeredIds.forEach(menuId => {
            const cb = document.querySelector(`[data-nav-location="${menuId}"]`);
            if (cb && cb.checked) navLocs.push(menuId);
        });
        document.querySelectorAll('#navCustomContainer [data-nav-custom]').forEach(input => {
            const loc = input.value.trim();
            if (loc && !navLocs.includes(loc)) navLocs.push(loc);
        });
        currentContent.nav = navLocs;

        // Breadcrumb
        const rows = document.querySelectorAll('#breadcrumbEditor .ce-breadcrumb-row');
        if (rows.length > 0) {
            const crumbs = [];
            rows.forEach(row => {
                const label = row.querySelector('[data-bc-label]')?.value?.trim();
                const href = row.querySelector('[data-bc-href]')?.value?.trim();
                if (label) {
                    const crumb = { label };
                    if (href) crumb.href = href;
                    crumbs.push(crumb);
                }
            });
            if (crumbs.length > 0) {
                currentContent.breadcrumb = crumbs;
            } else {
                delete currentContent.breadcrumb;
            }
        } else {
            delete currentContent.breadcrumb;
        }

        const visStatus = document.getElementById('pageVisibilityStatus')?.value || 'public';
        const visPassword = document.getElementById('pageVisibilityPassword')?.value || '';
        const visTitle = document.getElementById('pageVisibilityTitle')?.value?.trim() || '';
        const visText = document.getElementById('pageVisibilityText')?.value?.trim() || '';
        if (visStatus === 'private') {
            currentContent.visibility = Object.assign({}, currentContent.visibility || {}, {
                status: 'private',
                title: visTitle,
                text: visText
            });
            if (visPassword) currentContent.visibility.password = visPassword;
        } else {
            currentContent.visibility = { status: 'public', title: visTitle, text: visText };
        }

        // Merge, so SEO fields without a form control (e.g. priority) are kept
        currentContent.seo = Object.assign({}, currentContent.seo || {}, {
            title: document.getElementById('seoTitle')?.value?.trim() || '',
            description: document.getElementById('seoDescription')?.value?.trim() || '',
            answerSummary: document.getElementById('seoAnswerSummary')?.value?.trim() || '',
            canonical: document.getElementById('seoCanonical')?.value?.trim() || '',
            robots: document.getElementById('seoRobots')?.value || 'index, follow',
            ogTitle: document.getElementById('seoOgTitle')?.value?.trim() || '',
            ogDescription: document.getElementById('seoOgDescription')?.value?.trim() || '',
            ogImage: document.getElementById('seoOgImage')?.value?.trim() || '',
            sitemap: document.getElementById('seoSitemap')?.checked !== false
        });
    }

    function getSectionPreview(section, maxLength = 72) {
        const formatPreview = (value) => {
            // Tags out, entities (&nbsp;, &amp;, …) back to characters, then one space between words
            const decoder = document.createElement('textarea');
            decoder.innerHTML = value.replace(/<[^>]*>/g, ' ');
            const clean = decoder.value.replace(/[\s\u00a0]+/g, ' ').trim();
            if (!maxLength || clean.length <= maxLength) return clean;
            return clean.slice(0, maxLength) + '…';
        };
        if (!section || typeof section !== 'object') return '';
        if (window.BlockTypeRegistry?.[section.type]?.siteModule) return formatPreview(section.data?.title || section.data?.hero?.title || section.data?.knowledge?.title || '');
        const preferred = ['title', 'heading', 'headline', 'text', 'content', 'caption', 'src', 'image', 'url'];
        for (const key of preferred) {
            const value = section[key];
            if (typeof value === 'string' && value.trim()) {
                return formatPreview(value);
            }
        }
        for (const value of Object.values(section)) {
            if (typeof value === 'string' && value.trim() && value.length <= 120) {
                return formatPreview(value);
            }
        }
        return '';
    }

    let sectionObserver = null;
    let activeSectionIndex = 0;
    let sectionScrollLockIndex = null;
    let sectionScrollLockTimer = null;
    let sectionDragIndex = null;

    function getSectionTypeLabel(section) {
        const def = window.BlockTypeRegistry?.[section?.type];
        return def?.label || section?.type || 'Section';
    }

    function getSectionHeading(section, index) {
        const typeLabel = getSectionTypeLabel(section);
        const preview = getSectionPreview(section);
        return preview ? `${index + 1}. ${typeLabel} - ${preview}` : `${index + 1}. ${typeLabel}`;
    }

    function getSectionSearchText(section, index) {
        return [
            index + 1,
            section?.type || '',
            getSectionTypeLabel(section),
            getSectionPreview(section, 0),
            section?.id || ''
        ].join(' ').toLowerCase();
    }

    function getSectionIssues(section, index, sections) {
        const issues = [];
        const def = window.BlockTypeRegistry?.[section?.type];
        if (def?.fields) {
            def.fields.forEach(field => {
                if (field.required === false) return;
                const value = section?.[field.key];
                if ((field.type === 'image' || field.type === 'audio') && (!value || !String(value).trim())) {
                    issues.push(t('editor.missing_media'));
                }
            });
        }
        if (section?.type === 'image' && section.src && !String(section.alt || '').trim()) {
            issues.push(t('editor.missing_alt'));
        }
        const level = String(section?.level || section?.titleTag || '').toLowerCase();
        if (level === 'h1') {
            const h1Before = sections.slice(0, index).some(item => String(item?.level || item?.titleTag || '').toLowerCase() === 'h1');
            if (h1Before) issues.push(t('editor.duplicate_h1'));
        }
        return issues;
    }

    function renderSectionInsertControls(index) {
        const wrap = document.createElement('div');
        wrap.className = 'ce-section-insert';
        wrap.dataset.insertIndex = index;
        const label = t('editor.insert_here');
        let html = `<button type="button" class="ce-section-insert__trigger" onclick="toggleSectionInsertMenu(this)" aria-expanded="false" aria-label="${escapeHtml(label)}" title="${escapeHtml(label)}"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg></button>`;
        html += '<div class="ce-section-insert__menu" hidden>';
        // Same grouping and glyphs as the block picker of the visual editor
        const grouped = {};
        for (const [type, def] of Object.entries(window.BlockTypeRegistry || {})) {
            (grouped[def.category || 'other'] ||= []).push([type, def]);
        }
        const order = ['content', 'cards', 'media', 'interactive', 'embed', 'layout'];
        const categories = [...order.filter(c => grouped[c]), ...Object.keys(grouped).filter(c => !order.includes(c))];
        for (const cat of categories) {
            html += `<div class="ce-section-insert__group"><span class="ce-section-insert__group-label">${escapeHtml(t('cat.' + cat) || cat)}</span><div class="ce-section-insert__grid">`;
            for (const [type, def] of grouped[cat]) {
                html += `<button type="button" onclick="addSection('${type}', ${index})"><span class="ce-section-insert__icon">${def.iconSvg || ''}</span><span>${escapeHtml(def.label || type)}</span></button>`;
            }
            html += '</div></div>';
        }
        html += '</div>';
        wrap.innerHTML = html;
        if (window.NbElements) wrap.querySelector('.ce-section-insert__menu').prepend(dashboardElementButtons(null,null,index));
        return wrap;
    }

    function toggleSectionInsertMenu(btn) {
        const menu = btn.parentElement?.querySelector('.ce-section-insert__menu');
        if (!menu) return;
        const open = menu.hidden;
        closeSectionInsertMenus();
        menu.hidden = !open;
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (!open) return;
        // Open upwards when the window has more room above the button than below it
        menu.classList.remove('is-above');
        const rect = btn.getBoundingClientRect();
        if (rect.bottom + menu.offsetHeight + 12 > window.innerHeight && rect.top > window.innerHeight - rect.bottom) menu.classList.add('is-above');
        menu.scrollIntoView({ block: 'nearest' });
    }

    function closeSectionInsertMenus() {
        document.querySelectorAll('.ce-section-insert__menu').forEach(el => { el.hidden = true; });
        document.querySelectorAll('.ce-section-insert__trigger').forEach(el => el.setAttribute('aria-expanded', 'false'));
    }

    if (typeof document !== 'undefined' && document.addEventListener) {
        document.addEventListener('click', e => { if (!e.target.closest?.('.ce-section-insert')) closeSectionInsertMenus(); });
        document.addEventListener('keydown', e => { if (e.key === 'Escape') closeSectionInsertMenus(); });
    }

    function getEditorSectionItems() {
        return document.querySelectorAll('[data-editor-section-kind]');
    }

    function applySectionFilter() {
        const query = (document.getElementById('sectionSearchInput')?.value || '').trim().toLowerCase();
        const type = document.getElementById('sectionTypeFilter')?.value || '';
        let visible = 0;
        getEditorSectionItems().forEach(item => {
            const matchesQuery = !query || (item.dataset.search || '').includes(query);
            const matchesType = !type || item.dataset.type === type;
            const show = matchesQuery && matchesType;
            item.hidden = !show;
            const navItem = document.querySelector(`.ce-section-nav__item[data-editor-section-id="${item.dataset.editorSectionId}"]`);
            if (navItem) {
                navItem.hidden = false;
                navItem.classList.toggle('is-filtered-out', !show);
                navItem.setAttribute('aria-disabled', show ? 'false' : 'true');
            }
            if (show) visible++;
        });
        document.querySelectorAll('.ce-section-insert').forEach(el => { el.hidden = !!query || !!type; });
        const empty = document.getElementById('sectionFilterEmpty');
        if (empty) empty.hidden = visible !== 0;
    }

    function setActiveSection(index) {
        const items = Array.from(getEditorSectionItems());
        if (!items.length) return;
        activeSectionIndex = Math.max(0, Math.min(index, items.length - 1));
        items.forEach(item => {
            const isActive = Number(item.dataset.index) === activeSectionIndex;
            item.classList.toggle('is-active', isActive);
        });
        document.querySelectorAll('.ce-section-nav__item').forEach(item => {
            item.classList.toggle('is-active', Number(item.dataset.sectionIndex) === activeSectionIndex);
        });
    }

    function initSectionObserver() {
        if (sectionObserver) sectionObserver.disconnect();
        const items = getEditorSectionItems();
        if (!items.length) return;
        sectionObserver = new IntersectionObserver(entries => {
            if (sectionScrollLockIndex !== null) {
                setActiveSection(sectionScrollLockIndex);
                return;
            }
            const visible = entries
                .filter(entry => entry.isIntersecting)
                .sort((a, b) => Math.abs(a.boundingClientRect.top - 110) - Math.abs(b.boundingClientRect.top - 110));
            if (visible[0]) setActiveSection(Number(visible[0].target.dataset.index));
        }, { rootMargin: '-110px 0px -55% 0px', threshold: [0, 0.1, 0.35] });
        items.forEach(item => sectionObserver.observe(item));
        setActiveSection(activeSectionIndex);
    }

    function scrollToSection(index) {
        const target = Array.from(getEditorSectionItems()).find(item => Number(item.dataset.index) === index);
        if (!target) return;
        sectionScrollLockIndex = index;
        if (sectionScrollLockTimer) clearTimeout(sectionScrollLockTimer);
        sectionScrollLockTimer = setTimeout(() => {
            sectionScrollLockIndex = null;
            sectionScrollLockTimer = null;
        }, 800);
        setActiveSection(index);
        if (target.classList.contains('section-item') && !target.classList.contains('is-open')) toggleSectionOpen(index, true);
        target.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    // Collapsed sections are remembered per page for this browser session, keyed by section id.
    function collapsedSectionsKey() {
        return 'nibblyCollapsedSections:' + (currentPage || '');
    }

    function sectionStateKey(index) {
        return currentContent?.sections?.[index]?.id || 'index-' + index;
    }

    function setSectionOpen(item, open) {
        item.classList.toggle('is-open', open);
        const btn = item.querySelector('.section-toggle-btn');
        if (btn) {
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            btn.title = open ? t('editor.collapse_section') : t('editor.expand_section');
            btn.setAttribute('aria-label', btn.title);
        }
    }

    function getSectionItems() {
        return Array.from(document.querySelectorAll('#sectionsLegacyContainer .section-item'));
    }

    function saveCollapsedSections() {
        const closed = getSectionItems().filter(item => !item.classList.contains('is-open')).map(item => sectionStateKey(Number(item.dataset.index)));
        try { sessionStorage.setItem(collapsedSectionsKey(), JSON.stringify(closed)); } catch (e) {}
        updateSectionToggleAll();
    }

    function applyCollapsedSections() {
        let closed = [];
        try { closed = JSON.parse(sessionStorage.getItem(collapsedSectionsKey()) || '[]'); } catch (e) {}
        getSectionItems().forEach(item => setSectionOpen(item, !closed.includes(sectionStateKey(Number(item.dataset.index)))));
        updateSectionToggleAll();
    }

    function updateSectionToggleAll() {
        const link = document.getElementById('sectionToggleAll');
        if (!link) return;
        const anyClosed = getSectionItems().some(item => !item.classList.contains('is-open'));
        link.textContent = anyClosed ? t('editor.expand_all') : t('editor.collapse_all');
    }

    function toggleAllSections() {
        const items = getSectionItems();
        const open = items.some(item => !item.classList.contains('is-open'));
        items.forEach(item => setSectionOpen(item, open));
        saveCollapsedSections();
    }

    function toggleSectionOpen(index, open) {
        const item = document.getElementById(`section-${index}`);
        if (!item) return;
        setSectionOpen(item, typeof open === 'boolean' ? open : !item.classList.contains('is-open'));
        saveCollapsedSections();
    }

    function reorderSection(fromIndex, toIndex) {
        if (!currentContent?.sections || fromIndex === toIndex) return;
        if (toIndex < 0 || toIndex >= currentContent.sections.length) return;
        pushUndoSnapshot();
        const targetDisplay = currentContent.sections[toIndex]?.display;
        const [moved] = currentContent.sections.splice(fromIndex, 1);
        if (currentContent.editorLayout === 'native') {
            if (targetDisplay) moved.display = targetDisplay; else delete moved.display;
        }
        currentContent.sections.splice(toIndex, 0, moved);
        renderEditor();
        setActiveSection(toIndex);
        markDirty();
    }

    function getGroupSearchText(key, value) {
        const parts = [key];
        const seen = new WeakSet();
        function walk(node) {
            if (node == null) return;
            if (typeof node === 'string' || typeof node === 'number' || typeof node === 'boolean') {
                parts.push(String(node));
                return;
            }
            if (typeof node !== 'object' || seen.has(node)) return;
            seen.add(node);
            if (Array.isArray(node)) {
                node.slice(0, 20).forEach(walk);
                return;
            }
            Object.entries(node).slice(0, 30).forEach(([childKey, childValue]) => {
                parts.push(childKey);
                walk(childValue);
            });
        }
        walk(value);
        return parts.join(' ').toLowerCase();
    }

    function getGroupPreview(value) {
        if (value === null || typeof value !== 'object') return '';
        for (const key of ['title', 'heading', 'eyebrow', 'intro', 'text']) {
            if (typeof value[key] === 'string' && value[key].trim()) {
                return value[key].trim().slice(0, 160);
            }
        }
        return getObjectPreview(value);
    }

    function createSectionNavLink({index, id, label, preview, type, draggable = false, onClick, onDragStart, onDrop}) {
        const link = document.createElement('a');
        link.href = `#${id}`;
        link.className = 'ce-section-nav__item';
        link.dataset.sectionIndex = index;
        link.dataset.editorSectionId = id;
        link.dataset.type = type || '';
        if (draggable) link.setAttribute('draggable', 'true');
        link.innerHTML = `<span>${index + 1}. ${escapeHtml(label)}</span>${preview ? `<small title="${escapeHtml(preview)}">${escapeHtml(preview)}</small>` : ''}`;
        link.addEventListener('click', (e) => {
            e.preventDefault();
            if (link.classList.contains('is-filtered-out')) return;
            if (typeof onClick === 'function') onClick(e);
            else scrollToSection(index);
        });
        if (draggable) {
            link.addEventListener('dragstart', e => {
                if (typeof onDragStart === 'function') onDragStart(e);
                link.classList.add('is-dragging');
            });
            link.addEventListener('dragend', () => {
                sectionDragIndex = null;
                document.querySelectorAll('.is-dragging, .is-drop-target').forEach(el => el.classList.remove('is-dragging', 'is-drop-target'));
            });
            link.addEventListener('dragover', e => {
                e.preventDefault();
                link.classList.add('is-drop-target');
            });
            link.addEventListener('dragleave', () => link.classList.remove('is-drop-target'));
            link.addEventListener('drop', e => {
                e.preventDefault();
                link.classList.remove('is-drop-target');
                if (typeof onDrop === 'function') onDrop(e);
            });
        }
        return link;
    }

    // Section navigation of the content panel: can be collapsed so the fields get the full width,
    // remembered per browser like the sidebar. One button in the navigation, one beside the heading.
    const SECTION_NAV_KEY = 'nibblySectionNavCollapsed';
    function sectionNavCollapsed() {
        try { return window.localStorage.getItem(SECTION_NAV_KEY) === '1'; } catch (e) { return false; }
    }
    function sectionNavToggleHtml(inNav) {
        const label = escapeHtml(t(inNav ? 'editor.section_nav_collapse' : 'editor.section_nav_expand'));
        return `<button type="button" class="ce-section-nav-toggle ce-section-nav-toggle--${inNav ? 'collapse' : 'expand'}" title="${label}" aria-label="${label}" onclick="toggleSectionNav()"><?php echo nbIcon('collapse'); ?></button>`;
    }
    function toggleSectionNav() {
        const collapsed = !sectionNavCollapsed();
        try { window.localStorage.setItem(SECTION_NAV_KEY, collapsed ? '1' : '0'); } catch (e) {}
        const layout = document.querySelector('#sectionsContainer .ce-content-layout');
        if (!layout) return;
        layout.classList.toggle('ce-content-layout--nav-collapsed', collapsed);
        // the other button replaces the one that had the focus
        layout.querySelector(`.ce-section-nav-toggle--${collapsed ? 'expand' : 'collapse'}`)?.focus();
    }

    function renderContentPanel(panel, customContentKeys = []) {
        panel.innerHTML = '';
        const sections = Array.isArray(currentContent.sections) ? currentContent.sections : [];
        const customGroups = customContentKeys.map(key => ({
            key,
            value: currentContent[key],
            isNavigable: currentContent[key] !== null && typeof currentContent[key] === 'object'
        }));
        const navigableGroups = customGroups.filter(group => group.isNavigable);
        const hasLegacySections = sections.length > 0;
        const itemCount = hasLegacySections ? sections.length : navigableGroups.length;

        const layout = document.createElement('div');
        layout.className = 'ce-content-layout' + (sectionNavCollapsed() ? ' ce-content-layout--nav-collapsed' : '');

        const nav = document.createElement('aside');
        nav.className = 'ce-section-nav';
        nav.innerHTML = `<div class="ce-section-nav__title">${t('editor.sections')}${sectionNavToggleHtml(true)}</div>
            <div class="ce-section-nav__tools">
                <input type="search" id="sectionSearchInput" class="ce-section-nav__search" placeholder="${t('editor.search_sections')}">
                <select id="sectionTypeFilter" class="ce-section-nav__select">
                    <option value="">${t('editor.filter_all_types')}</option>
                </select>
            </div>`;
        const typeFilter = nav.querySelector('#sectionTypeFilter');
        const seenTypes = new Set();
        sections.forEach(section => {
            if (!section?.type || seenTypes.has(section.type)) return;
            seenTypes.add(section.type);
            const option = document.createElement('option');
            option.value = section.type;
            option.textContent = getSectionTypeLabel(section);
            typeFilter.appendChild(option);
        });
        if (!hasLegacySections && navigableGroups.length) {
            const option = document.createElement('option');
            option.value = 'field-group';
            option.textContent = t('editor.field_groups');
            typeFilter.appendChild(option);
        }
        const navList = document.createElement('div');
        navList.className = 'ce-section-nav__list';
        nav.appendChild(navList);
        const navEmpty = document.createElement('p');
        navEmpty.id = 'sectionFilterEmpty';
        navEmpty.className = 'ce-section-nav__empty';
        navEmpty.hidden = true;
        navEmpty.textContent = t('editor.no_section_matches');
        nav.appendChild(navEmpty);

        const editor = document.createElement('div');
        editor.className = 'ce-section-editor';
        const header = document.createElement('div');
        header.className = 'ce-section-editor__header';
        header.innerHTML = `<div class="ce-section-editor__title">${sectionNavToggleHtml(false)}<h3>${t('editor.sections')}</h3></div>
            <div class="ce-section-editor__tools">
                <span>${hasLegacySections ? t('editor.items', {count: itemCount}) : t('editor.field_groups_count', {count: itemCount})}</span>
                ${hasLegacySections ? `<a href="#" class="ce-section-toggle-all" id="sectionToggleAll" onclick="toggleAllSections(); return false;">${t('editor.collapse_all')}</a>` : customGroups.length ? `<a href="#" class="ce-section-toggle-all" id="groupToggleAll" onclick="toggleAllGroups(); return false;">${t(allExpanded ? 'editor.collapse_all' : 'editor.expand_all')}</a>` : ''}
            </div>`;
        editor.appendChild(header);

        const legacyContainer = document.createElement('div');
        legacyContainer.id = 'sectionsLegacyContainer';
        legacyContainer.className = 'ce-section-list';
        editor.appendChild(legacyContainer);

        if (sections.length > 0) {
            legacyContainer.appendChild(renderSectionInsertControls(0));
            sections.forEach((section, index) => {
                const issues = getSectionIssues(section, index, sections);
                addSectionElement(section, index, legacyContainer);
                legacyContainer.appendChild(renderSectionInsertControls(index + 1));
                const typeLabel = getSectionTypeLabel(section);
                const preview = getSectionPreview(section, 240);
                const link = createSectionNavLink({
                    index,
                    id: `section-${index}`,
                    label: typeLabel,
                    preview,
                    type: section.type || '',
                    draggable: true,
                    onDragStart: e => {
                        sectionDragIndex = index;
                        e.dataTransfer.effectAllowed = 'move';
                    },
                    onDrop: () => reorderSection(sectionDragIndex, index)
                });
                if (issues.length) {
                    link.insertAdjacentHTML('beforeend', `<em title="${escapeHtml(issues.join('\n'))}">${issues.length}</em>`);
                }
                navList.appendChild(link);
            });
        } else if (navigableGroups.length > 0) {
            legacyContainer.hidden = true;
            navigableGroups.forEach((group, index) => {
                navList.appendChild(createSectionNavLink({
                    index,
                    id: `custom-section-${group.key}`,
                    label: group.key,
                    preview: getGroupPreview(group.value),
                    type: 'field-group'
                }));
            });
        } else {
            navList.innerHTML = `<p class="ce-section-nav__empty">${t('editor.no_sections')}</p>`;
            legacyContainer.hidden = true;
        }

        if (hasLegacySections || customGroups.length === 0) {
            const addBtns = document.createElement('div');
            addBtns.className = 'add-section-container';
            let addBtnsHtml = '<p>' + t('editor.add_section') + '</p><div class="add-section-buttons">';
            if (window.BlockTypeRegistry) {
                for (const [type, def] of Object.entries(window.BlockTypeRegistry)) {
                    addBtnsHtml += `<button class="btn btn-secondary btn-sm" onclick="addSection('${type}')">${def.iconSvg || '+'} <span>${def.label}</span></button>`;
                }
            }
            addBtnsHtml += '</div>';
            addBtns.innerHTML = addBtnsHtml;
            if (window.NbElements) addBtns.querySelector('.add-section-buttons')?.prepend(dashboardElementButtons(null,null,currentContent.sections.length));
            editor.appendChild(addBtns);
        }

        customGroups.forEach(group => {
            const groupEl = renderJsonGroup(group.key, group.value, group.key);
            if (group.isNavigable) {
                const groupIndex = navigableGroups.findIndex(item => item.key === group.key);
                groupEl.id = `custom-section-${group.key}`;
                groupEl.classList.add('ce-custom-section');
                groupEl.dataset.index = groupIndex;
                groupEl.dataset.type = 'field-group';
                groupEl.dataset.search = getGroupSearchText(group.key, group.value);
                groupEl.dataset.editorSectionId = groupEl.id;
                groupEl.dataset.editorSectionKind = 'field-group';
            }
            editor.appendChild(groupEl);
        });

        layout.appendChild(nav);
        layout.appendChild(editor);
        panel.appendChild(layout);
        nav.querySelector('#sectionSearchInput')?.addEventListener('input', applySectionFilter);
        nav.querySelector('#sectionTypeFilter')?.addEventListener('change', applySectionFilter);
        if (hasLegacySections) applyCollapsedSections();
        initSectionObserver();
    }

    // Render editor — generic JSON-to-form
    function renderEditor() {
        const container = document.getElementById('sectionsContainer');
        container.innerHTML = '';
        sectionCounter = 0;

        const lang = document.getElementById('langSelect').value;
        const page = document.getElementById('pageSelect').value;
        const pageData = findPageGroup(lang, page);
        document.getElementById('editorTitle').textContent = pageData?.languages?.[lang]?.title || pageData?.title || page;
        updateEditorSeoHealth(currentSeoHealth || pageData?.languages?.[lang]?.seoHealth || null);

        if (currentContent.lastModified) {
            document.getElementById('lastModified').textContent =
                t('editor.last_saved', {date: formatDateShort(currentContent.lastModified)});
        } else {
            document.getElementById('lastModified').textContent = t('editor.not_saved_yet');
        }

        // Render meta info (read-only)
        const metaDiv = document.createElement('div');
        metaDiv.className = 'ce-meta';
        metaDiv.innerHTML = `<span class="ce-meta-item"><strong>${t('editor.meta_page')}</strong> ${escapeHtml(currentContent.page || currentPage)}</span>
            <span class="ce-meta-item"><strong>${t('editor.meta_lang')}</strong> ${escapeHtml(currentContent.lang || lang)}</span>`;
        container.appendChild(metaDiv);

        const panels = createEditorShell(container);
        renderPageSettings(panels);
        const customContentKeys = Object.keys(currentContent).filter(key =>
            isEditableTopLevelContentKey(key) && !isIconPlaybackProperty(currentContent, key));
        renderContentPanel(panels.content, customContentKeys);

        initManualTextareaResize(container);
        // The writing view (scripts/page-writing.php) is optional; without it the plain editor stays
        window.NbPageEditor?.enhance(currentContent, { markDirty, pushUndoSnapshot });
        PageDirectory.settings(currentContent);
        mountPageLanguageSwitch();
        if (typeof historyEnsurePresent === 'function') historyEnsurePresent(); else if (typeof historyPresent !== 'undefined' && !historyPresent && typeof historyState === 'function') historyPresent = historyState();
    }

    // Language choice top right in the header. Each language is its own page version: the choice opens it,
    // or creates it (as a copy, optionally translated by AI) when it does not exist yet.
    function mountPageLanguageSwitch() {
        const container = document.getElementById('editorContainer');
        if (typeof container?.querySelector !== 'function') return; // minimal DOM (routing smoke test)
        const languages = Object.keys(pageListCache?.languages || SITE_LANGUAGES);
        if (languages.length < 2 || !currentPage) return placeLanguageSwitch(container, null);
        const lang = document.getElementById('langSelect').value;
        const slug = document.getElementById('pageSelect').value;
        const group = findPageGroup(lang, slug);
        const exists = code => code === lang || !!group?.languages?.[code]?.exists;
        const label = code => SITE_LANGUAGES[code] || code;
        const sw = renderLanguageSwitch({
            name: 'page',
            current: lang,
            languages: languages.map(code => ({ code, label: label(code), exists: exists(code) })),
            onSelect(code) {
                continueWithUnsaved(() => isDirty, saveContent, () => {
                    if (exists(code)) openPageFromList(code, pageVersionSlug(group, code));
                    else chooseVersionCreation(label(code), withAi => createPageVersion(lang, slug, code, group?.targetSlugs?.[code] || slug, withAi));
                });
                return false;
            },
            onTranslate: lang !== DEFAULT_LANG && exists(DEFAULT_LANG) ? button => translatePageFrom(DEFAULT_LANG, pageVersionSlug(group, DEFAULT_LANG), button) : null,
            translateLabel: t('editor.translate_from', { lang: label(DEFAULT_LANG) })
        });
        placeLanguageSwitch(container, sw);
    }

    async function createPageVersion(fromLang, fromSlug, toLang, toSlug, withAi) {
        try {
            const result = await copyPageToLang(fromLang, fromSlug, toLang, toSlug);
            showToast(t('toast.page_created', { title: pageContentKey(toLang, toSlug) }), 'success');
            if (result.data?.pageList) applyPageList(result.data.pageList);
            await openPageFromList(toLang, toSlug);
            if (withAi) await translatePageFrom(fromLang, fromSlug, document.querySelector('#editorContainer .nb-ai-translate'));
        } catch (error) {
            showToast(error.message, 'error');
        }
    }

    // The texts of another language version, translated into this one (title, SEO texts and the sections
    // that line up by position and type). Applied to the editor as a change still to be saved.
    async function translatePageFrom(sourceLang, sourceSlug, button) {
        const targetLang = document.getElementById('langSelect').value;
        let source;
        try {
            const result = await (await fetch('api.php?action=load&page=' + encodeURIComponent(pageContentKey(sourceLang, sourceSlug)))).json();
            if (!result.success) throw new Error(result.message);
            source = result.data;
        } catch (error) { showToast(error.message || t('toast.error'), 'error'); return; }
        const fields = Object.fromEntries(Object.entries(translatableStrings(source)).filter(([path]) => {
            const match = path.match(/^sections\.(\d+)\./);
            return !match || currentContent.sections?.[match[1]]?.type === source.sections?.[match[1]]?.type;
        }));
        const translations = await aiTranslateFields(sourceLang, [targetLang], fields, button, 8000);
        if (!translations?.[targetLang]) return;
        pushUndoSnapshot();
        let applied = 0;
        Object.entries(translations[targetLang]).forEach(([path, value]) => { if (typeof value === 'string' && setPathValue(currentContent, path, value)) applied++; });
        if (!applied) return;
        renderEditor();
        markDirty();
        showToast(t('editor.translate_review'), 'success');
    }

    // Save/restore open state of groups across re-renders
    function getOpenGroupPaths() {
        const open = new Set();
        document.querySelectorAll('.ce-group--open[data-group-path], .ce-array-item[data-group-path]').forEach(el => {
            // For array items, check if their body is visible
            if (el.classList.contains('ce-array-item')) {
                const body = el.querySelector('.ce-array-item-body');
                if (body && body.style.display !== 'none') open.add(el.dataset.groupPath);
            } else {
                open.add(el.dataset.groupPath);
            }
        });
        return open;
    }

    function restoreOpenGroupPaths(openPaths) {
        if (!openPaths || !openPaths.size) return;
        // Restore groups
        document.querySelectorAll('.ce-group[data-group-path]').forEach(el => {
            if (openPaths.has(el.dataset.groupPath)) {
                const header = el.querySelector('.ce-group-header');
                if (header) toggleGroup(header);
            }
        });
        // Restore array items
        document.querySelectorAll('.ce-array-item[data-group-path]').forEach(el => {
            if (openPaths.has(el.dataset.groupPath)) {
                const header = el.querySelector('.ce-array-item-header');
                if (header) toggleArrayItemBody(header);
            }
        });
    }

    function setEditorDisclosureState(header, open) {
        header.querySelector('.ce-chevron')?.classList.toggle('is-open', open);
        const control = header.matches('[role="button"]') ? header : header.querySelector('button.ce-chevron');
        control?.setAttribute('aria-expanded', String(open));
    }

    // Toggle a collapsible group
    function toggleGroup(header) {
        const body = header.nextElementSibling;
        const isOpen = body.style.display !== 'none';
        body.style.display = isOpen ? 'none' : 'block';
        setEditorDisclosureState(header, !isOpen);
        header.parentElement.classList.toggle('ce-group--open', !isOpen);
    }

    // Toggle all groups open/closed
    let allExpanded = false;
    function toggleAllGroups() {
        allExpanded = !allExpanded;
        const label = allExpanded ? t('editor.collapse_all') : t('editor.expand_all');
        document.getElementById('toggleAllBtn').textContent = label;
        const link = document.getElementById('groupToggleAll');
        if (link) link.textContent = label;

        document.querySelectorAll('#sectionsContainer .ce-group-header').forEach(header => {
            const body = header.nextElementSibling;
            if (!body) return;
            body.style.display = allExpanded ? 'block' : 'none';
            setEditorDisclosureState(header, allExpanded);
            header.parentElement.classList.toggle('ce-group--open', allExpanded);
        });

        // Also toggle array item bodies
        document.querySelectorAll('#sectionsContainer .ce-array-item-header').forEach(header => {
            const body = header.nextElementSibling;
            if (!body || !body.classList.contains('ce-array-item-body')) return;
            body.style.display = allExpanded ? 'block' : 'none';
            setEditorDisclosureState(header, allExpanded);
        });
    }

    // Render a top-level or nested group
    function renderJsonGroup(key, value, path) {
        const div = document.createElement('div');
        if (value && value.type === 'content-reference') {
            div.dataset.contentReferencePath = path;
            NbContentReference.mount(div, {value, apiUrl: 'api.php', lang: currentContent.lang, onChange: () => markDirty(),
                onPreview: title => { const preview=div.closest('.ce-array-item')?.querySelector('.ce-preview-text'); if(preview)preview.textContent=title; },
                chooseImage: (callback, src) => NbImageManager.open(callback, src, {types:['image'],type:'image'})});
            return div;
        }
        div.className = 'ce-group';
        const fieldLabels=pageListCache?.contentTypes?.[currentContent?.contentType]?.fieldLabels||{};
        const groupLabel=fieldLabels[path]||key;
        div.dataset.groupPath = path;

        const isArray = isEditorList(value, path);
        const isObject = value !== null && typeof value === 'object' && !isArray;
        let countLabel = '';
        if (isArray) countLabel = `<span class="ce-group-count">${t('editor.items', {count: Object.keys(value).length})}</span>`;
        else if (isObject) countLabel = `<span class="ce-group-count">${t('editor.fields', {count: Object.keys(value).length})}</span>`;

        div.innerHTML = `<div class="ce-group-header" role="button" tabindex="0" aria-expanded="false" onclick="toggleGroup(this)" onkeydown="if(event.key === 'Enter' || event.key === ' ') { event.preventDefault(); toggleGroup(this); }">
            <span class="ce-chevron" aria-hidden="true"></span>
            <span class="ce-group-title">${escapeHtml(groupLabel)}</span>
            ${countLabel}
        </div>
        <div class="ce-group-body" style="display:none;"></div>`;

        const body = div.querySelector('.ce-group-body');

        if (isArray) {
            renderArrayField(body, Object.values(value), path);
        } else if (isObject) {
            renderObjectFields(body, value, path);
        } else {
            // Primitive at top level (rare)
            body.appendChild(renderPrimitiveField(key, value, path));
        }

        return div;
    }

    // Render object fields (key-value pairs)
    function renderObjectFields(container, obj, basePath) {
        for (const [k, v] of Object.entries(obj)) {
            if (isIconPlaybackProperty(obj, k)) continue;
            if (v !== null && typeof v === 'object') {
                // Nested object or array — render as sub-group
                const subGroup = renderJsonGroup(k, v, basePath + '.' + k);
                subGroup.classList.add('ce-group--nested');
                container.appendChild(subGroup);
            } else {
                container.appendChild(renderPrimitiveField(k, v, basePath + '.' + k));
            }
        }
    }

    // Share the site module's item schema with the visual editor.
    function renderModuleField(container, field, data, prefix) {
        const path = prefix + '.' + field.key;
        const value = getNestedValue(data, field.key);
        if (field.type === 'image') {
            container.append(renderPrimitiveField(field.label, value?.src || '', path + '.src'),
                renderPrimitiveField(t('field.alt_text'), value?.alt || '', path + '.alt'));
            return;
        }
        const row = renderPrimitiveField(field.label, value ?? field.default ?? '', path, field.type);
        if (field.type === 'select') {
            const select = document.createElement('select');
            select.className = 'ce-input';
            select.dataset.path = path;
            if (field.number) select.dataset.type = 'number';
            for (const opt of field.options) select.add(new Option(opt.label, opt.value));
            select.value = String(value ?? field.default ?? field.options[0].value);
            if (value === undefined) select.dataset.defaultValue = select.value;
            select.addEventListener('change', () => markDirty());
            row.querySelector('[data-path]').replaceWith(select);
        }
        if (field.documentPicker) {
            const input = row.querySelector('[data-path]');
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'btn btn-secondary btn-sm';
            button.textContent = field.documentPicker;
            button.onclick = () => NbImageManager.open(url => {
                input.value = url;
                input.dispatchEvent(new Event('input', {bubbles: true}));
            }, input.value, {types: ['document'], type: 'document'});
            const line = document.createElement('div');
            line.className = 'ce-image-input-row';
            input.replaceWith(line);
            line.append(input, button);
        }
        if (field.hint) {
            const hint = document.createElement('small');
            hint.textContent = field.hint;
            row.append(hint);
        }
        container.append(row);
    }

    // Render an array field with add/remove/reorder
    function renderArrayField(container, arr, basePath, def) {
        const list = document.createElement('div');
        list.className = 'ce-array-list';
        list.dataset.listPath = basePath;

        arr.forEach((item, index) => {
            const itemEl = renderArrayItem(item, index, basePath, arr.length, def?.itemList);
            list.appendChild(itemEl);
        });

        container.appendChild(list);

        // Add button
        const addBtn = document.createElement('button');
        addBtn.className = 'btn btn-secondary btn-sm ce-array-add';
        addBtn.textContent = t('editor.add_item');
        const defaults = def?.defaults?.data?.[def.itemList.key]?.[0];
        addBtn.onclick = function() { addArrayItem(basePath, defaults); };
        if (def?.itemList?.max!=null && arr.length>=def.itemList.max) addBtn.disabled=true;
        if (def?.itemList?.type && window.NbElements) container.append(dashboardElementButtons(null,Number(basePath.split('.')[1]),arr.length));
        container.appendChild(addBtn);
    }

    // Render a single array item
    function renderArrayItem(item, index, basePath, totalCount, schema) {
        const div = document.createElement('div');
        div.className = 'ce-array-item';
        div.dataset.index = index;
        div.dataset.groupPath = basePath + '.' + index;

        const isObject = item !== null && typeof item === 'object' && !Array.isArray(item);

        // Header with controls
        const header = document.createElement('div');
        header.className = 'ce-array-item-header';

        if (isObject) {
            // Show a preview of the first string value
            const preview = schema ? (item.title || item.description?.replace(/<[^>]*>/g, ' ').trim().slice(0, 72) || item.cover?.alt || schema.label) : getObjectPreview(item);
            header.innerHTML = `<button type="button" class="ce-chevron" aria-expanded="false" aria-label="${escapeHtml(preview || String(index + 1))}" onclick="toggleArrayItemBody(this.closest('.ce-array-item-header'))"></button>
                <span class="ce-array-item-label" onclick="toggleArrayItemBody(this.closest('.ce-array-item-header'))">${index + 1} — <span class="ce-preview-text">${escapeHtml(preview)}</span></span>`;
        } else {
            header.innerHTML = `<span class="ce-array-item-label">${index + 1}</span>`;
        }

        // Action buttons
        const actions = document.createElement('div');
        actions.className = 'ce-array-item-actions';
        actions.innerHTML = `<button type="button" class="btn btn-sm btn-secondary nb-icon-action" title="${t('news.block_up')}" aria-label="${t('news.block_up')}" onclick="moveArrayItem('${basePath}', ${index}, -1)" ${index === 0 ? 'disabled' : ''}>↑</button>
            <button type="button" class="btn btn-sm btn-secondary nb-icon-action" title="${t('news.block_down')}" aria-label="${t('news.block_down')}" onclick="moveArrayItem('${basePath}', ${index}, 1)" ${index === totalCount - 1 ? 'disabled' : ''}>↓</button>
            <button type="button" class="btn btn-sm btn-secondary nb-icon-action nb-icon-action--danger" title="${t('btn.delete')}" aria-label="${t('btn.delete')}" onclick="removeArrayItem('${basePath}', ${index})">${icon('trash', 14)}</button>`;
        if (schema?.min!=null && totalCount<=schema.min) actions.querySelector('.nb-icon-action--danger').disabled=true;
        if (schema?.type && window.NbElements) actions.prepend(dashboardElementButtons(index,Number(basePath.split('.')[1])));
        header.appendChild(actions);
        const handle = document.createElement('button');
        handle.type = 'button';
        handle.className = 'btn btn-sm btn-secondary nb-icon-action ce-array-drag-handle';
        handle.textContent = '⠿';
        handle.title = handle.ariaLabel = t('drag_reorder');
        handle.addEventListener('pointerdown', () => { div.draggable = true; });
        handle.addEventListener('pointerup', () => { div.draggable = false; });
        handle.addEventListener('click', e => e.stopPropagation());
        header.prepend(handle);
        div.addEventListener('dragstart', e => {
            if (e.target !== div) return;
            e.stopPropagation();
            editorListDrag = {path: basePath, index};
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', String(index));
            div.classList.add('is-dragging');
        });
        div.addEventListener('dragover', e => {
            if (!editorListDrag || editorListDrag.path !== basePath) return;
            e.preventDefault(); e.stopPropagation();
            e.dataTransfer.dropEffect = 'move';
            const after = e.clientY > div.getBoundingClientRect().top + div.offsetHeight / 2;
            div.classList.toggle('is-drop-after', after);
            div.classList.toggle('is-drop-before', !after);
        });
        div.addEventListener('dragleave', e => {
            if (!div.contains(e.relatedTarget)) div.classList.remove('is-drop-before', 'is-drop-after');
        });
        div.addEventListener('drop', e => {
            if (!editorListDrag || editorListDrag.path !== basePath) return;
            e.preventDefault(); e.stopPropagation();
            const from = editorListDrag.index;
            let to = index + (e.clientY > div.getBoundingClientRect().top + div.offsetHeight / 2 ? 1 : 0);
            if (from < to) to--;
            editorListDrag = null;
            div.classList.remove('is-drop-before', 'is-drop-after', 'is-dragging');
            div.draggable = false;
            reorderEditorList(basePath, from, to);
        });
        div.addEventListener('dragend', e => {
            if (e.target !== div) return;
            editorListDrag = null; div.draggable = false;
            document.querySelectorAll('.ce-array-item').forEach(el => el.classList.remove('is-dragging', 'is-drop-before', 'is-drop-after'));
        });
        div.appendChild(header);

        if (isObject) {
            // Collapsible body
            const body = document.createElement('div');
            body.className = 'ce-array-item-body';
            body.style.display = 'none';
            if (schema) {
                for (const field of schema.fields) renderModuleField(body, field, item, basePath + '.' + index);
            } else {
                renderObjectFields(body, item, basePath + '.' + index);
            }
            div.appendChild(body);
        } else {
            // Inline primitive
            const input = document.createElement('input');
            input.type = 'text';
            input.className = 'ce-input';
            input.value = item != null ? String(item) : '';
            input.dataset.path = basePath + '.' + index;
            input.addEventListener('input', function() { markDirty(); });
            div.appendChild(input);
        }

        return div;
    }

    // Toggle array item body (object items)
    function toggleArrayItemBody(header) {
        const body = header.nextElementSibling;
        if (!body || !body.classList.contains('ce-array-item-body')) return;
        const isOpen = body.style.display !== 'none';
        body.style.display = isOpen ? 'none' : 'block';
        setEditorDisclosureState(header, !isOpen);
    }

    // Get a preview string from an object (first short string value)
    function getObjectPreview(obj) {
        if (obj.reference?.type === 'content-reference') return obj.reference.titleOverride || obj.reference.label || t('reference.select');
        for (const v of Object.values(obj)) {
            if (typeof v === 'string' && v.length > 0 && v.length <= 80) {
                return v.length > 50 ? v.substring(0, 50) + '…' : v;
            }
        }
        return '';
    }

    // Render a primitive field (string, number, boolean)
    function isContentIconKey(key, value) {
        return /^(icon|iconid|symbol)$/i.test(key) && typeof value === 'string' && /^[\w-]*$/.test(value);
    }

    function isIconPlaybackProperty(obj, key) {
        const owner = key.slice(0, -'Playback'.length);
        return key.endsWith('Playback') && isContentIconKey(owner, obj[owner]);
    }

    function renderContentIconField(label, value, path) {
        let choices = document.getElementById('pageIconChoices');
        if (!choices) {
            choices = document.createElement('datalist');
            choices.id = 'pageIconChoices';
            for (const key of Object.keys(PAGE_EDITOR_ICONS)) choices.append(new Option(key, key));
            document.body.append(choices);
        }
        const field = document.createElement('div');
        field.className = 'ce-icon-placement';
        const keyRow = document.createElement('div');
        keyRow.className = 'ce-icon-placement__key';
        const input = document.createElement('input');
        input.className = 'ce-input';
        input.id = 'page-icon-' + path;
        label.htmlFor = input.id;
        input.dataset.path = path;
        input.setAttribute('list', choices.id);
        input.value = value;
        const preview = document.createElement('button');
        preview.type = 'button';
        preview.className = 'icon-manager-action-btn';
        preview.dataset.nbPreview = '';
        preview.setAttribute('aria-label', t('icons.preview'));
        const controls = document.createElement('div');
        controls.className = 'nb-icon-placement';
        controls.dataset.iconPlaybackPath = path + 'Playback';
        controls.placement = new NibblyIconPlacement(controls, ICON_PLAYBACK_MODES, t, getNestedValue(currentContent, path + 'Playback'));
        const refresh = () => {
            const markup = Object.hasOwn(PAGE_EDITOR_ICONS, input.value) ? PAGE_EDITOR_ICONS[input.value] : '';
            preview.hidden = !markup;
            controls.placement.updatePreview(preview, markup || '<svg></svg>');
        };
        input.addEventListener('input', () => { refresh(); markDirty(); });
        controls.addEventListener('change', () => { refresh(); markDirty(); });
        keyRow.append(input, preview);
        field.append(keyRow, controls);
        refresh();
        return field;
    }

    function renderPrimitiveField(label, value, path, fieldType = '') {
        const row = document.createElement('div');
        row.className = 'ce-field';

        const labelEl = document.createElement('label');
        labelEl.className = 'ce-field-label';
        labelEl.textContent = pageListCache?.contentTypes?.[currentContent?.contentType]?.fieldLabels?.[path] || label;
        row.appendChild(labelEl);

        if (isContentIconKey(path.split('.').pop(), value)) {
            row.appendChild(renderContentIconField(labelEl, value, path));
            return row;
        }

        if (typeof value === 'boolean') {
            const cb = document.createElement('input');
            cb.type = 'checkbox';
            cb.className = 'ce-checkbox';
            cb.checked = value;
            cb.dataset.path = path;
            cb.dataset.type = 'boolean';
            cb.addEventListener('change', function() { markDirty(); });
            row.appendChild(cb);
        } else if (typeof value === 'number') {
            const input = document.createElement('input');
            input.type = 'number';
            input.className = 'ce-input';
            input.value = value;
            input.dataset.path = path;
            input.dataset.type = 'number';
            input.addEventListener('input', function() { markDirty(); });
            row.appendChild(input);
        } else {
            // String
            const strVal = value != null ? String(value) : '';
            const keyParts = path.split('.');
            const fieldName = keyParts[keyParts.length - 1];
            const isImage = /\.(jpg|jpeg|png|webp|svg|gif)(\?.*)?$/i.test(strVal)
                || /^(src|image|logo|icon|avatar|photo|thumbnail|cover|hero|poster|og_image)$/i.test(fieldName);
            const isHtml = fieldType ? fieldType === 'wysiwyg' : htmlFieldPaths.has(path)
                || (/^sections\.\d+\.data\./.test(path) && /<\/?(?:p|h[1-6]|ul|ol|strong|em|a|div|br)\b/i.test(strVal));
            const isLong = strVal.length > 80 || strVal.includes('\n');

            if (isImage && !fieldType) {
                const preview = document.createElement('div');
                preview.className = 'ce-image-preview';
                preview.innerHTML = `<img src="${escapeHtml(strVal.startsWith('/') ? '..' + strVal : strVal)}" alt="preview" onerror="this.style.display='none'">`;
                row.appendChild(preview);

                // Image field: input + browse button in a row
                const inputRow = document.createElement('div');
                inputRow.className = 'ce-image-input-row';
                const input = document.createElement('input');
                input.type = 'text';
                input.className = 'ce-input';
                input.value = strVal;
                input.dataset.path = path;
                input.addEventListener('input', function() {
                    markDirty();
                    // Update preview
                    const img = preview.querySelector('img');
                    if (img) {
                        const v = input.value;
                        img.src = v.startsWith('/') ? '..' + v : v;
                        img.style.display = '';
                    }
                });
                inputRow.appendChild(input);

                const browseBtn = document.createElement('button');
                browseBtn.type = 'button';
                browseBtn.className = 'btn btn-secondary btn-sm';
                browseBtn.textContent = t('btn.browse');
                browseBtn.addEventListener('click', function() {
                    browseImageForField(input, preview);
                });
                inputRow.appendChild(browseBtn);
                row.appendChild(inputRow);
            } else if (isHtml) {
                // same markup as a wysiwyg field of a block: scripts/page-writing.php adds toolbar and code view
                row.classList.add('html-editor');
                const ta = document.createElement('textarea');
                ta.className = 'ce-textarea section-field';
                ta.value = strVal;
                ta.dataset.path = path;
                ta.addEventListener('input', function() { markDirty(); });
                row.appendChild(ta);
            } else if (!fieldType && isLong) {
                const ta = document.createElement('textarea');
                ta.className = 'ce-textarea';
                ta.value = strVal;
                ta.dataset.path = path;
                ta.addEventListener('input', function() { markDirty(); });
                row.appendChild(ta);
            } else {
                const input = document.createElement('input');
                input.type = 'text';
                input.className = 'ce-input';
                input.value = strVal;
                input.dataset.path = path;
                input.addEventListener('input', function() { markDirty(); });
                row.appendChild(input);
            }
        }

        return row;
    }

    function initManualTextareaResize(container) {
        container.querySelectorAll('.ce-form-tile--resizable').forEach(tile => {
            const textarea = tile.querySelector('textarea.ce-textarea--manual-resize');
            const handle = tile.querySelector('.ce-textarea-resize-handle');
            if (!textarea || !handle || handle.dataset.resizeReady === '1') return;
            handle.dataset.resizeReady = '1';
            handle.addEventListener('pointerdown', function(e) {
                e.preventDefault();
                e.stopPropagation();
                const startY = e.clientY;
                const startHeight = textarea.getBoundingClientRect().height;
                const minHeight = 72;
                const maxHeight = Math.max(260, Math.round(window.innerHeight * 0.55));

                function move(ev) {
                    const nextHeight = Math.max(minHeight, Math.min(maxHeight, startHeight + ev.clientY - startY));
                    textarea.style.height = nextHeight + 'px';
                }

                function stop() {
                    document.removeEventListener('pointermove', move);
                    document.removeEventListener('pointerup', stop);
                    document.body.classList.remove('ce-resizing-textarea');
                }

                document.body.classList.add('ce-resizing-textarea');
                document.addEventListener('pointermove', move);
                document.addEventListener('pointerup', stop);
            });
        });
    }
