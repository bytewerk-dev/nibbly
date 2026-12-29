<?php if (!defined('NIBBLY_DASHBOARD')) { http_response_code(404); exit; } ?>
    // ============================================================
    // SETTINGS MANAGEMENT
    // ============================================================

    // Costs are kept with four decimals of a cent; they are rounded here, when shown. Amounts under one cent keep their decimals.
    function formatAiCents(cents) {
        var euro = (parseFloat(cents) || 0) / 100;
        return (euro > 0 && euro < 0.01 ? euro.toFixed(4) : euro.toFixed(2)) + ' EUR';
    }

    function updateAiUsage(usage) {
        var el = document.getElementById('aiUsageSummary');
        if (!AI_FEATURES_ENABLED || !aiServiceIsUsable(currentAiSettings || {})) {
            if (el) el.hidden = true;
            renderAiUsagePanel(null);
            return;
        }
        renderAiLimitWarnings(usage ? usage.warnings : []);
        if (!el || !usage) return;
        el.hidden = false;
        var today = usage.today || {};
        var month = usage.month || {};
        el.textContent = t('ai.usage_summary', {
            today: today.requests || 0,
            cost: formatAiCents(month.estimatedCostCents || 0)
        });
        renderAiUsagePanel(usage);
    }

    // ---- Limit warnings ---------------------------------------------------------------------------------------------
    var AI_LIMIT_FIELDS = { month: 'aiMonthlyBudget', requests: 'aiDailyRequests', text: 'aiDailyTextRequests', images: 'aiDailyImageRequests' };
    var aiLimitWarnings = [];

    function aiLimitValue(kind, value) {
        return kind === 'month' ? formatAiCents(value) : String(value);
    }

    function aiLimitDismissKey(warning) {
        return 'nb.aiLimitDismissed:' + warning.kind + ':' + warning.level + ':' + new Date().toISOString().slice(0, warning.kind === 'month' ? 7 : 10);
    }

    function aiLimitDismissed(warning) {
        if (warning.level === 'reached') return false;
        try { return window.sessionStorage.getItem(aiLimitDismissKey(warning)) === '1'; } catch (error) { return false; }
    }

    function renderAiLimitWarnings(warnings) {
        aiLimitWarnings = Array.isArray(warnings) ? warnings : [];
        document.querySelectorAll('[data-ai-limit-banner]').forEach(function(box) {
            var shown = aiLimitWarnings.filter(function(warning) { return !aiLimitDismissed(warning); });
            box.replaceChildren();
            box.hidden = !shown.length || !AI_FEATURES_ENABLED;
            if (box.hidden) return;
            var isAdmin = USER_ROLE === 'admin';
            var inner = document.createElement('div');
            inner.className = 'info-banner__inner';
            shown.forEach(function(warning) {
                var line = document.createElement('p');
                line.className = 'ai-limit-banner__line ai-limit-banner__line--' + warning.level;
                var params = { kind: t('ai.limit_kind_' + warning.kind), used: aiLimitValue(warning.kind, warning.used), limit: aiLimitValue(warning.kind, warning.limit), percent: warning.percent };
                line.textContent = t(warning.level === 'reached' ? 'ai.limit_reached' : 'ai.limit_warning', params);
                if (warning.level !== 'reached') {
                    var dismiss = document.createElement('button');
                    dismiss.type = 'button';
                    dismiss.className = 'btn btn-link btn-sm';
                    dismiss.textContent = t('ai.limit_dismiss');
                    dismiss.addEventListener('click', function() {
                        try { window.sessionStorage.setItem(aiLimitDismissKey(warning), '1'); } catch (error) { /* only this view */ }
                        renderAiLimitWarnings(aiLimitWarnings);
                    });
                    line.append(' ', dismiss);
                }
                inner.appendChild(line);
            });
            var actions = document.createElement('div');
            actions.className = 'ai-limit-banner__actions';
            if (!isAdmin) {
                var note = document.createElement('span');
                note.textContent = t('ai.limit_ask_admin');
                actions.appendChild(note);
            } else if (box.getAttribute('data-ai-limit-banner') === 'settings') {
                var raise = document.createElement('button');
                raise.type = 'button';
                raise.className = 'btn btn-secondary btn-sm';
                raise.textContent = t('ai.limit_raise');
                raise.addEventListener('click', function() {
                    aiLimitWarnings.forEach(function(warning) {
                        var field = document.getElementById(AI_LIMIT_FIELDS[warning.kind]);
                        if (!field) return;
                        // Fields are in cents (month) or counts; raise by half, at least by one.
                        var current = parseInt(field.value || '0', 10) || 0;
                        field.value = Math.max(current + 1, Math.ceil(current * 1.5));
                    });
                    showToast(t('ai.limit_raised'), 'info');
                });
                actions.appendChild(raise);
            } else {
                var adjust = document.createElement('button');
                adjust.type = 'button';
                adjust.className = 'btn btn-secondary btn-sm';
                adjust.textContent = t('ai.limit_adjust');
                adjust.addEventListener('click', function() { switchTab('settings', { settingsTab: 'ai' }); });
                actions.appendChild(adjust);
            }
            inner.appendChild(actions);
            box.appendChild(inner);
        });
    }

    function aiUsageStatTile(value, label, sub) {
        var tile = document.createElement('div');
        tile.className = 'ai-usage-stat';
        var valueEl = document.createElement('span');
        valueEl.className = 'ai-usage-stat__value';
        valueEl.textContent = value;
        var labelEl = document.createElement('span');
        labelEl.className = 'ai-usage-stat__label';
        labelEl.textContent = label;
        tile.appendChild(valueEl);
        tile.appendChild(labelEl);
        if (sub) {
            var subEl = document.createElement('span');
            subEl.className = 'ai-usage-stat__sub';
            subEl.textContent = sub;
            tile.appendChild(subEl);
        }
        return tile;
    }

    function renderAiUsagePanel(usage) {
        var panel = document.getElementById('aiUsagePanel');
        var body = document.getElementById('aiUsagePanelBody');
        if (!panel || !body) return;
        if (!usage) {
            panel.hidden = true;
            return;
        }
        panel.hidden = false;
        var today = usage.today || {};
        var month = usage.month || {};
        var budgetCents = parseInt((currentAiSettings && currentAiSettings.limits && currentAiSettings.limits.monthlyBudgetCents) || 0, 10);

        body.innerHTML = '';
        var grid = document.createElement('div');
        grid.className = 'ai-usage-grid';
        grid.appendChild(aiUsageStatTile(
            String(today.requests || 0),
            t('ai.usage_requests_today'),
            t('ai.usage_text_image_split', { text: today.textRequests || 0, images: today.imageRequests || 0 })
        ));
        grid.appendChild(aiUsageStatTile(
            formatAiCents(month.estimatedCostCents || 0),
            t('ai.usage_cost_month'),
            t('ai.usage_requests_month', { requests: month.requests || 0 })
        ));
        grid.appendChild(aiUsageStatTile(
            ((month.inputTokens || 0) + (month.outputTokens || 0)).toLocaleString(),
            t('ai.usage_tokens_month'),
            t('ai.usage_tokens_split', {
                input: (month.inputTokens || 0).toLocaleString(),
                output: (month.outputTokens || 0).toLocaleString()
            })
        ));
        const reservations = usage.reservations || {};
        if (month.unpricedImageRequests > 0) {
            var unpricedImages = document.createElement('p');
            unpricedImages.className = 'form-hint ai-unpriced-note';
            unpricedImages.textContent = t('ai.usage_unpriced_images', { count: month.unpricedImageRequests });
            body.appendChild(unpricedImages);
        }
        if (month.unpricedRequests > 0) {
            var unpriced = document.createElement('p');
            unpriced.className = 'form-hint ai-unpriced-note';
            unpriced.textContent = t('ai.usage_unpriced', { count: month.unpricedRequests });
            body.appendChild(unpriced);
        }
        grid.appendChild(aiUsageStatTile(formatAiCents(reservations.reservedCents || 0), t('ai.reserved'), t('ai.pending_requests', { count: reservations.pendingRequests || 0 })));
        body.appendChild(grid);
        const budgetHint = document.createElement('p');
        budgetHint.className = 'form-hint'; budgetHint.textContent = t('ai.budget_explanation');
        body.appendChild(budgetHint);

        if (budgetCents > 0) {
            var spent = (month.estimatedCostCents || 0) + (reservations.reservedCents || 0);
            var ratio = spent / budgetCents;
            var budget = document.createElement('div');
            budget.className = 'ai-usage-budget';
            var header = document.createElement('div');
            header.className = 'ai-usage-budget__header';
            var label = document.createElement('span');
            label.className = 'ai-usage-budget__label';
            label.textContent = t('ai.usage_budget');
            var value = document.createElement('span');
            value.className = 'ai-usage-budget__value';
            value.textContent = t('ai.usage_budget_value', {
                spent: formatAiCents(spent),
                budget: formatAiCents(budgetCents),
                percent: Math.min(999, Math.round(ratio * 100))
            });
            header.appendChild(label);
            header.appendChild(value);
            var bar = document.createElement('div');
            bar.className = 'ai-usage-budget__bar';
            var fill = document.createElement('div');
            fill.className = 'ai-usage-budget__fill'
                + (ratio >= 1 ? ' ai-usage-budget__fill--over' : (ratio >= 0.8 ? ' ai-usage-budget__fill--warn' : ''));
            fill.style.width = Math.min(100, Math.max(ratio > 0 ? 2 : 0, Math.round(ratio * 100))) + '%';
            bar.appendChild(fill);
            budget.appendChild(header);
            budget.appendChild(bar);
            body.appendChild(budget);
        }
    }

    function switchAiToolTab(tool) {
        var requestedTool = ['image', 'text', 'audit'].indexOf(tool) !== -1 ? tool : 'text';
        var availableTabs = Array.from(document.querySelectorAll('.ai-tool-tab')).filter(function(tab) {
            return !tab.hidden;
        });
        if (!availableTabs.length) return;
        var activeTool = availableTabs.some(function(tab) {
            return tab.dataset.aiToolTab === requestedTool;
        }) ? requestedTool : availableTabs[0].dataset.aiToolTab;
        document.querySelectorAll('.ai-tool-tab').forEach(function(tab) {
            var isActive = tab.dataset.aiToolTab === activeTool;
            tab.classList.toggle('active', isActive);
            tab.setAttribute('aria-selected', isActive ? 'true' : 'false');
        });
        document.querySelectorAll('.ai-tool-panel').forEach(function(panel) {
            panel.hidden = panel.dataset.aiToolPanel !== activeTool;
            panel.classList.toggle('active', panel.dataset.aiToolPanel === activeTool);
        });
        if (activeTool === 'image' && aiImageServiceId() === 'drawthings') aiDiscoverLocal();
        // Opening the image tool under OpenRouter loads live image prices so
        // the estimated per-image cost can be shown.
        if (activeTool === 'image' && aiSavedProviderKey() === 'openrouter') {
            loadAiModelCatalog('openrouter');
        }
    }

    function openAiImageGenerator(promptText, aspectRatio) {
        if (!dashboardAiImageUsable) {
            showToast(t('ai.image_generator_disabled'), 'warning');
            return;
        }
        switchTab('home');
        switchAiToolTab('image');
        var prompt = document.getElementById('aiImagePrompt');
        if (prompt && promptText) {
            prompt.value = promptText;
            updateAiFilenameButton();
            aiStyles.readPrompt(true);
        }
        if (aspectRatio) {
            setAiImageRatio(aspectRatio);
        }
        if (prompt) {
            prompt.focus();
        }
    }

    function setAiImageRatio(aspectRatio) {
        var ratioInput = document.getElementById('aiImageRatio');
        if (ratioInput) ratioInput.value = aspectRatio || 'auto';
        if (typeof updateAiImageRatioIcon === 'function') {
            updateAiImageRatioIcon();
        }
    }

    function getNewsImagePrompt() {
        var title = document.getElementById('newsTitle')?.value.trim() || '';
        var excerpt = document.getElementById('newsExcerpt')?.value.trim() || '';
        var content = document.querySelector('#newsContentField .nb-page-rich-editor')?.innerText.trim() || '';
        var language = document.getElementById('newsLang')?.value.trim() || '';
        var parts = [title, excerpt, content].filter(Boolean).join('\n\n').slice(0, 900);
        return [
            'Create a 16:9 editorial cover image for a website news post.',
            title ? 'Article title: ' + title : '',
            language ? 'Content language: ' + language : '',
            parts ? 'Context:\n' + parts : '',
            'Use the article context to choose a fitting subject, mood, and setting.',
            'No text, no logo, no UI, no watermark. Natural composition with a clear subject and enough negative space for cropping.'
        ].filter(Boolean).join('\n\n');
    }

    function getSeoOgImagePrompt() {
        var title = document.getElementById('seoOgTitle')?.value.trim()
            || document.getElementById('seoTitle')?.value.trim()
            || currentContent?.title
            || currentPage
            || '';
        var description = document.getElementById('seoOgDescription')?.value.trim()
            || document.getElementById('seoDescription')?.value.trim()
            || currentContent?.description
            || '';
        var pageText = extractContentText(currentContent || {}).slice(0, 700);
        return [
            'Create a 16:9 landscape Open Graph/social sharing image for this page. It should work well when cropped to a 1200x630 preview.',
            title ? 'Page title: ' + title : '',
            description ? 'Description: ' + description : '',
            pageText ? 'Page context: ' + pageText : '',
            'No embedded text, no logos unless explicitly part of the brand, no UI mockup. Clean social-sharing composition with a strong visual focal point.'
        ].filter(Boolean).join('\n\n');
    }

    function dashboardAnalyticsRangeLabel(period, count) {
        if (period === 'months') return t('dashboard_home.range_label_months', {count: count || 12});
        if (period === 'years') return t('dashboard_home.range_label_years');
        return t('dashboard_home.range_label_days', {count: count || 30});
    }

    function updateDashboardAnalyticsRangeUi(period, count) {
        var label = dashboardAnalyticsRangeLabel(period, count);
        var labelMap = {
            dashboardViewsPeriodLabel: t('dashboard_home.views_period', {period: label}),
            dashboardVisitorsPeriodLabel: t('dashboard_home.visitors_period', {period: label}),
            dashboardVisitsPeriodLabel: t('dashboard_home.visits_period', {period: label}),
            dashboardChartRangeLabel: t('dashboard_home.views_period', {period: label})
        };
        Object.keys(labelMap).forEach(function(id) {
            var el = document.getElementById(id);
            if (el) el.textContent = labelMap[id];
        });
        document.querySelectorAll('.dashboard-range-tab').forEach(function(tab) {
            var active = tab.dataset.analyticsPeriod === period && parseInt(tab.dataset.analyticsCount || '0', 10) === count;
            tab.classList.toggle('active', active);
        });
    }

    function setDashboardAnalyticsRange(period, count) {
        currentDashboardAnalyticsRange = {
            period: ['days', 'months', 'years'].includes(period) ? period : 'days',
            count: parseInt(count || '0', 10)
        };
        updateDashboardAnalyticsRangeUi(currentDashboardAnalyticsRange.period, currentDashboardAnalyticsRange.count);
        loadDashboardOverview();
    }

    function formatDashboardDate(value) {
        if (!value) return '—';
        var date = typeof value === 'number' ? new Date(value * 1000) : new Date(value);
        if (isNaN(date.getTime())) return '—';
        return nbFormatDate(date, 'datetime');
    }

    async function openDashboardRecentEdit(item) {
        if (!item) return;
        if (item.type === 'news') {
            switchTab('news');
            if (!newsLoaded) {
                newsLoaded = true;
                await loadNews();
            }
            editPost(item.id);
            return;
        }
        if (item.type === 'page' && item.id) {
            window.location.href = '#page/' + item.id;
            applyDashboardRoute(true);
        }
    }

    function renderDashboardStatus(status) {
        var target = document.getElementById('dashboardStatusStrip');
        if (!target || !status) return;

        var recent = (status.recentEdits || [])[0] || null;
        window.dashboardRecentStatusItems = status.recentEdits || [];
        var backup = status.backup || {};
        var users = status.users || {};
        var currentUser = users.current || {};
        var chips = [];

        function chipLabel(iconName, textKey) {
            return '<span class="dashboard-status-chip__label">' + icon(iconName, 13, '1.8') + escapeHtml(t(textKey)) + '</span>';
        }

        if (isDashboardModuleEnabled('mails')) {
            var unreadCount = status.messages?.unread || 0;
            chips.push('<button type="button" class="dashboard-status-chip' + (unreadCount > 0 ? ' dashboard-status-chip--accent' : '') + '" onclick="switchTab(&quot;mails&quot;)">' + chipLabel('mail', 'dashboard_home.unread_messages') + '<strong class="dashboard-status-chip__value">' + unreadCount + '</strong></button>');
        }

        var backupText = backup.newest ? formatDashboardDate(backup.newest) : t('dashboard_home.no_backup');
        if (VALID_DASHBOARD_TABS.indexOf('backup') !== -1) {
            chips.push('<button type="button" class="dashboard-status-chip" onclick="switchTab(&quot;backup&quot;)">' + chipLabel('archive', 'dashboard_home.backup_status') + '<strong class="dashboard-status-chip__value">' + escapeHtml(backupText) + '</strong></button>');

            chips.push('<button type="button" class="dashboard-status-chip" onclick="switchTab(&quot;backup&quot;)">' + chipLabel('clock', 'dashboard_home.auto_backup') + '<strong class="dashboard-status-chip__value">' + escapeHtml(backup.enabled ? t('dashboard_home.active') : t('dashboard_home.inactive')) + '</strong></button>');
        }

        if (recent) {
            var recentTitle = recent.title || recent.id || '';
            chips.push('<button type="button" class="dashboard-status-chip dashboard-status-chip--wide" title="' + escapeHtml(recentTitle) + '" onclick="openDashboardRecentEdit(window.dashboardRecentStatusItems[0])">' + chipLabel('edit', 'dashboard_home.recent_edit') + '<strong class="dashboard-status-chip__value">' + escapeHtml(recentTitle) + '</strong></button>');
        }

        if (currentUser.username) {
            chips.push('<button type="button" class="dashboard-status-chip" onclick="switchTab(&quot;settings&quot;, {settingsTab: &quot;users&quot;});">' + chipLabel('user', 'dashboard_home.current_user') + '<strong class="dashboard-status-chip__value">' + escapeHtml(currentUser.username) + '</strong></button>');
        }

        target.innerHTML = chips.join('');
        // Optional modules/user information may be absent. Size the grid from
        // the rendered tiles so the border background never becomes an empty tile.
        const units = target.children.length + target.querySelectorAll('.dashboard-status-chip--wide').length;
        target.style.setProperty('--dashboard-status-units', String(Math.max(1, units)));
    }

    async function loadDashboardOverview() {
        try {
            updateDashboardAnalyticsRangeUi(currentDashboardAnalyticsRange.period, currentDashboardAnalyticsRange.count);
            var params = new URLSearchParams({
                action: 'dashboard-overview',
                analytics_period: currentDashboardAnalyticsRange.period,
                analytics_count: String(currentDashboardAnalyticsRange.count),
                _: String(Date.now())
            });
            var response = await fetch('api.php?' + params.toString());
            var result = await response.json();
            if (!result.success) throw new Error(result.message || 'Could not load dashboard overview');
            var data = result.data || {};
            var analytics = data.analytics || {};

            var viewsToday = document.getElementById('dashboardViewsToday');
            var viewsPeriod = document.getElementById('dashboardViewsPeriod');
            var visitorsPeriod = document.getElementById('dashboardVisitorsPeriod');
            var visitsPeriod = document.getElementById('dashboardVisitsPeriod');
            var botCount = document.getElementById('dashboardBotCount');
            if (viewsToday) viewsToday.textContent = analytics.todayViews || 0;
            if (viewsPeriod) viewsPeriod.textContent = analytics.periodViews || 0;
            if (visitorsPeriod) visitorsPeriod.textContent = analytics.periodVisitors || 0;
            if (visitsPeriod) visitsPeriod.textContent = analytics.periodVisits || 0;
            if (botCount) botCount.textContent = analytics.botRequests || 0;
            renderDashboardStatus(data.status || {});

            renderDashboardTopPages(analytics.topPages || []);
            renderDashboardBreakdown('dashboardReferrers', analytics.referrers || []);
            renderDashboardBreakdown('dashboardDevices', analytics.devices || []);
            renderDashboardBreakdown('dashboardBrowsers', analytics.browsers || []);
            renderDashboardBreakdown('dashboardOs', analytics.os || []);
            const chart = document.getElementById('dashboardTrafficChart');
            let state = document.getElementById('dashboardAnalyticsState');
            if (!state && chart) { state = document.createElement('p'); state.id = 'dashboardAnalyticsState'; state.className = 'dashboard-empty'; state.setAttribute('role', 'status'); chart.before(state); }
            if (state) { state.hidden = analytics.state === 'ready'; state.textContent = t('analytics.' + (analytics.state || 'empty')); }
            if (chart) chart.hidden = analytics.state !== 'ready';
            renderDashboardTrafficChart(analytics.series || []);
            renderDashboardHourlyChart(analytics.hourlyToday || []);

            if (AI_FEATURES_ENABLED) {
                aiRuntimeSettings = (data.ai && data.ai.settings) || {};
                if (currentTab === 'settings' && aiById('settingsPanel-ai')?.classList.contains('active')) return;
                currentAiSettings = aiRuntimeSettings;
                populateAiSettings(currentAiSettings);
                updateAiUsage(data.ai ? data.ai.usage : null);
                updateDashboardAiPanel(currentAiSettings);
            } else {
                updateDashboardAiPanel({});
            }
        } catch (error) {
            var target = document.getElementById('dashboardTopPages');
            if (target) target.textContent = error.message;
        }
    }

    function renderDashboardTopPages(pages) {
        var target = document.getElementById('dashboardTopPages');
        if (!target) return;
        if (!pages.length) {
            target.innerHTML = '<p class="dashboard-empty">' + t('dashboard_home.no_views') + '</p>';
            return;
        }
        target.innerHTML = pages.map(function(page) {
            var visitors = page.visitors || 0;
            var visits = page.visits || 0;
            return '<div class="dashboard-top-page">' +
                '<span><strong>' + escapeHtml(page.title || page.key || '') + '</strong><small>' + t('dashboard_home.views_detail', { views: page.views || 0, visitors: visitors, visits: visits }) + '</small></span>' +
                '<strong>' + (page.views || 0) + '</strong>' +
                '</div>';
        }).join('');
    }

    // Drawn at the panel's real width, so text, line and points keep their size instead of scaling with the SVG
    var dashboardTrafficSeries = [];
    var dashboardTrafficObserver = null;
    function renderDashboardTrafficChart(series) {
        var target = document.getElementById('dashboardTrafficChart');
        if (!target) return;
        dashboardTrafficSeries = series;
        if (!dashboardTrafficObserver && typeof ResizeObserver === 'function') {
            var lastWidth = 0;
            dashboardTrafficObserver = new ResizeObserver(function() {
                var widthNow = Math.round(target.clientWidth);
                if (widthNow && widthNow !== lastWidth) { lastWidth = widthNow; renderDashboardTrafficChart(dashboardTrafficSeries); }
            });
            dashboardTrafficObserver.observe(target);
        }
        if (!series.length) {
            target.innerHTML = '<p class="dashboard-empty">' + t('dashboard_home.no_views') + '</p>';
            return;
        }

        var width = Math.max(280, Math.round(target.clientWidth || 720));
        var height = 220;
        var pad = { top: 16, right: 18, bottom: 34, left: 42 };
        var chartWidth = width - pad.left - pad.right;
        var chartHeight = height - pad.top - pad.bottom;
        var values = series.map(function(item) { return Math.max(0, parseInt(item.views || 0, 10)); });
        var maxValue = Math.max.apply(null, values.concat([1]));
        // Four integer intervals keep low traffic from repeating rounded ticks.
        var yMax = Math.max(4, Math.ceil(maxValue * 1.2 / 4) * 4);
        var stepX = series.length > 1 ? chartWidth / (series.length - 1) : chartWidth;

        function x(index) {
            return pad.left + index * stepX;
        }
        function y(value) {
            return pad.top + chartHeight - (value / yMax) * chartHeight;
        }
        function point(index, value) {
            return x(index).toFixed(2) + ',' + y(value).toFixed(2);
        }

        var line = values.map(function(value, index) {
            return (index === 0 ? 'M ' : 'L ') + point(index, value);
        }).join(' ');
        var area = line + ' L ' + x(values.length - 1).toFixed(2) + ',' + (pad.top + chartHeight).toFixed(2) +
            ' L ' + pad.left + ',' + (pad.top + chartHeight).toFixed(2) + ' Z';
        var grid = [0, 0.25, 0.5, 0.75, 1].map(function(factor) {
            var yy = pad.top + chartHeight - chartHeight * factor;
            var label = Math.round(yMax * factor);
            return '<g><line x1="' + pad.left + '" y1="' + yy.toFixed(2) + '" x2="' + (width - pad.right) + '" y2="' + yy.toFixed(2) + '"></line>' +
                '<text x="' + (pad.left - 8) + '" y="' + (yy + 4).toFixed(2) + '" text-anchor="end">' + label + '</text></g>';
        }).join('');
        var labelIndexes = [0, Math.floor((series.length - 1) / 2), series.length - 1].filter(function(value, index, arr) {
            return arr.indexOf(value) === index;
        });
        var xLabels = labelIndexes.map(function(index) {
            var label = series[index].label || '';
            // A bare ISO date ("2026-09-26") is shown in the admin language's short format
            if (!label || /^\d{4}-\d{2}-\d{2}$/.test(label)) {
                if (label && !series[index].date) series[index].date = label;
                var date = new Date((series[index].date || '') + 'T00:00:00');
                label = isNaN(date.getTime()) ? (series[index].date || '') : nbFormatDate(date, 'short');
            }
            return '<text x="' + x(index).toFixed(2) + '" y="' + (height - 8) + '" text-anchor="middle">' + escapeHtml(label) + '</text>';
        }).join('');
        var points = values.map(function(value, index) {
            var date = new Date((series[index].date || '') + 'T00:00:00');
            var label = series[index].label || (isNaN(date.getTime()) ? (series[index].date || '') : nbFormatDate(date, 'date'));
            return '<circle cx="' + x(index).toFixed(2) + '" cy="' + y(value).toFixed(2) + '" r="3"><title>' +
                escapeHtml(label + ': ' + value + ' ' + t('dashboard_home.views_label')) + '</title></circle>';
        }).join('');

        target.innerHTML = '<svg class="dashboard-traffic-svg" viewBox="0 0 ' + width + ' ' + height + '" role="img" aria-label="' + escapeHtml(t('dashboard_home.traffic_curve')) + '">' +
            '<g class="dashboard-chart-grid">' + grid + '</g>' +
            '<path class="dashboard-chart-area" d="' + area + '"></path>' +
            '<path class="dashboard-chart-line" d="' + line + '"></path>' +
            '<g class="dashboard-chart-points">' + points + '</g>' +
            '<g class="dashboard-chart-xlabels">' + xLabels + '</g>' +
            '</svg>';
    }

    function renderDashboardHourlyChart(hours) {
        var target = document.getElementById('dashboardHourlyChart');
        if (!target) return;
        if (!hours.length) {
            target.innerHTML = '<p class="dashboard-empty">' + t('dashboard_home.no_views') + '</p>';
            return;
        }
        var maxValue = Math.max.apply(null, hours.map(function(item) { return Math.max(0, parseInt(item.views || 0, 10)); }).concat([1]));
        target.innerHTML = hours.map(function(item, index) {
            var views = Math.max(0, parseInt(item.views || 0, 10));
            var height = Math.max(3, Math.round((views / maxValue) * 100));
            var label = item.label || String(index).padStart(2, '0') + ':00';
            var showLabel = index % 3 === 0;
            return '<div class="dashboard-hour-bar" title="' + escapeHtml(label + ': ' + views + ' ' + t('dashboard_home.views_label')) + '">' +
                '<span class="dashboard-hour-bar__track"><span class="dashboard-hour-bar__fill" style="height:' + height + '%"></span></span>' +
                '<span class="dashboard-hour-bar__label">' + (showLabel ? escapeHtml(String(index).padStart(2, '0')) : '') + '</span>' +
                '</div>';
        }).join('');
    }

    function renderDashboardBreakdown(targetId, items) {
        var target = document.getElementById(targetId);
        if (!target) return;
        if (!items.length) {
            target.innerHTML = '<p class="dashboard-empty">' + t('dashboard_home.no_data') + '</p>';
            return;
        }
        target.innerHTML = items.slice(0, 8).map(function(item) {
            return '<div class="dashboard-breakdown-row">' +
                '<span>' + escapeHtml(item.label || item.key || '') + '</span>' +
                '<strong>' + (item.views || item.count || 0) + '</strong>' +
                '</div>';
        }).join('');
    }

    function updateDashboardAiStatus(settings) {
        var target = document.getElementById('dashboardAiStatus');
        if (!target) return;
        if (!AI_FEATURES_ENABLED) {
            target.textContent = t('ai.module_disabled_status');
            return;
        }
        var configured = aiProviderIsConfigured(settings);
        if (!settings.enabled) {
            target.textContent = t('ai.disabled_status');
        } else if (!configured) {
            target.textContent = t('ai.not_configured_text');
        } else {
            target.textContent = t('ai.configured_status');
        }
    }

    function aiFeatureEnabled(settings, feature) {
        settings = settings || currentAiSettings || {};
        var features = settings.features || {};
        if (Object.prototype.hasOwnProperty.call(features, feature)) {
            return !!features[feature];
        }
        return !!AI_FEATURE_DEFAULTS[feature];
    }

    function aiServiceIsUsable(settings) {
        settings = settings || currentAiSettings || {};
        return AI_FEATURES_ENABLED && !!settings.enabled && aiProviderIsConfigured(settings);
    }

    function aiUnavailableNoticeDismissed() {
        try {
            return localStorage.getItem(AI_NOTICE_DISMISSED_KEY) === '1';
        } catch (e) {
            return false;
        }
    }

    function dismissAiUnavailableNotice() {
        try {
            localStorage.setItem(AI_NOTICE_DISMISSED_KEY, '1');
        } catch (e) {}
        var section = document.getElementById('dashboardAiSection');
        var usable = aiServiceIsUsable(currentAiSettings || {});
        if (section && !usable) section.hidden = true;
    }

    function updateDashboardAiPanel(settings) {
        settings = settings || currentAiSettings || {};
        var section = document.getElementById('dashboardAiSection');
        if (!section) return;

        var configured = AI_FEATURES_ENABLED && aiProviderIsConfigured(settings);
        var serviceEnabled = AI_FEATURES_ENABLED && !!settings.enabled;
        var usable = configured && serviceEnabled;
        var unavailableDismissed = aiUnavailableNoticeDismissed();
        var banner = document.getElementById('aiUnavailableBanner');
        var bannerText = document.getElementById('aiUnavailableText');
        var tools = document.getElementById('dashboardAiTools');
        var usage = document.getElementById('aiUsageSummary');
        var agentOnly = settings.agent?.enabled && settings.agent.classicMode === false;
        var assistantEnabled = usable && aiFeatureEnabled(settings, 'backendAssistant') &&
            (!agentOnly || (window.NB_AI_AGENT?.available && settings.assistantSurfaces?.dashboard !== false));
        var textEnabled = usable && aiFeatureEnabled(settings, 'seoTextGeneration');
        // The tab stays while the feature is on, so a missing key of the image service is explained instead of the tab vanishing.
        var imageEnabled = usable && aiFeatureEnabled(settings, 'imageGeneration');
        var imageReady = imageEnabled && aiImageServiceUsable(settings);
        var imageJobsPanel = document.getElementById('aiImageJobsPanel');

        dashboardAiImageUsable = imageReady;
        dashboardAiTextUsable = usable && aiFeatureEnabled(settings, 'seoTextGeneration');
        if (typeof syncAiImageHints === 'function') syncAiImageHints();
        if (window.NbImageManager && typeof NbImageManager.refresh === 'function') {
            NbImageManager.refresh();
        }
        section.hidden = !AI_FEATURES_ENABLED || (!usable && unavailableDismissed);
        updateDashboardAiStatus(settings);

        if (usage && !usable) usage.hidden = true;

        if (banner) {
            banner.hidden = usable;
        }
        // Title and text name the same state: module off, no provider, or provider set but AI switched off
        var bannerTitle = document.getElementById('aiUnavailableTitle');
        var bannerState = !AI_FEATURES_ENABLED ? 'module' : (!configured ? 'missing' : 'disabled');
        if (bannerTitle) {
            bannerTitle.textContent = t({ module: 'ai.module_disabled_title', missing: 'ai.not_configured_title', disabled: 'ai.disabled_title' }[bannerState]);
        }
        if (bannerText) {
            if (bannerState === 'module') {
                bannerText.textContent = t('ai.module_disabled_status');
            } else if (bannerState === 'missing') {
                bannerText.textContent = t('ai.not_configured_text');
            } else {
                bannerText.textContent = t('ai.disabled_status');
            }
        }

        if (tools) tools.hidden = !usable || (!assistantEnabled && !textEnabled && !imageEnabled);
        if (imageJobsPanel) imageJobsPanel.hidden = !imageReady;

        var assistantCard = document.getElementById('aiAssistantCard');
        if (assistantCard) assistantCard.hidden = !assistantEnabled;
        syncAssistantEmbed();

        var toolsCard = document.getElementById('aiToolsCard');
        if (toolsCard) toolsCard.hidden = !textEnabled && !imageEnabled;

        document.querySelectorAll('.ai-tool-tab, .ai-tool-panel').forEach(function(el) {
            var feature = el.dataset.aiFeature;
            var visible = feature === 'imageGeneration' ? imageEnabled : (feature === 'seoTextGeneration' ? textEnabled : true);
            el.hidden = !visible;
            if (!visible) {
                el.classList.remove('active');
                if (el.classList.contains('ai-tool-tab')) el.setAttribute('aria-selected', 'false');
            }
        });

        if (textEnabled || imageEnabled) {
            var currentActive = document.querySelector('.ai-tool-tab.active:not([hidden])');
            switchAiToolTab(currentActive ? currentActive.dataset.aiToolTab : (imageEnabled ? 'image' : 'text'));
        }
    }

    document.getElementById('aiUnavailableDismiss')?.addEventListener('click', dismissAiUnavailableNotice);

    // The assistant card holds the chat (Agent | Classic) on the home tab; on every other tab the chat floats as the bubble.
    // Without the chat script the card shows the classic chat form, labelled as such.
    function syncAssistantEmbed() {
        var card = document.getElementById('aiAssistantCard');
        var host = document.getElementById('aiAssistantEmbed');
        if (!card || !host) return;
        var classic = [document.getElementById('aiChatLog'), document.getElementById('aiChatForm')];
        var badge = document.getElementById('aiAssistantBadge');
        var homeTab = document.getElementById('homeTab');
        var onHome = !homeTab || homeTab.style.display !== 'none';
        var copilot = window.NibblyAiCopilot;
        var embedded = false;
        if (copilot && typeof copilot.embed === 'function' && window.NB_AI_COPILOT_AVAILABLE !== false) {
            embedded = onHome && !card.hidden ? copilot.embed(host) : (copilot.embed(null), false);
        }
        host.hidden = !embedded;
        classic.forEach(function(el) { if (el) el.hidden = embedded; });
        if (badge) {
            // Say which chat this is: the classic one (also the fallback form), or the agent alone when the classic mode is off.
            // With both available the mode switch inside the chat says it.
            var agentOnly = embedded && window.NB_AI_AGENT && window.NB_AI_AGENT.available === true && window.NB_AI_AGENT.classic === false;
            var both = embedded && window.NB_AI_AGENT && window.NB_AI_AGENT.available === true && !agentOnly;
            badge.textContent = t(agentOnly ? 'agent.mode_agent' : 'agent.mode_classic');
            badge.hidden = both;
        }
    }
    window.addEventListener('nibbly:copilot-ready', syncAssistantEmbed);

    // Editing another connection must not redirect normal dashboard requests.
    var aiRuntimeSettings = null;
    var aiSettingsRequest = 0;
    var aiDetectedServers = [];
    var aiDiscoveryRequest = 0;

    function aiEditingInactive(settings) {
        return !!settings?.localProfile !== !!settings?.activeLocalProfile;
    }

    function aiTargetConnection(data) {
        if (!aiById('aiConnections') || !currentAiSettings) return;
        data.append('editProfile', currentAiSettings.localProfile ? 'local' : 'site');
        data.append('activeProfile', currentAiSettings.activeLocalProfile ? 'local' : 'site');
    }

    function aiResetConnectionLists() {
        aiLiveModels = {};
        aiDetectedServers = [];
        aiDiscoveryRequest++;
        if (aiById('aiDrawThingsStatus')) aiById('aiDrawThingsStatus').textContent = '';
        aiModelCatalogs = {};
        aiCatalogLoading = {};
        aiLiveImageModels = {};
        aiLiveImageLoading = {};
    }

    function aiRestoreRuntime() {
        aiSettingsRequest++;
        if (aiById('aiConnections')) {
            aiById('aiSettingsForm').inert = false;
            aiById('aiSettingsForm').removeAttribute('aria-busy');
            aiById('aiConnections').inert = false;
        }
        if (!aiRuntimeSettings || !aiEditingInactive(currentAiSettings)) return;
        aiResetConnectionLists();
        currentAiSettings = aiRuntimeSettings;
        populateAiSettings(currentAiSettings);
    }

    function aiRenderConnection(settings) {
        if (!aiById('aiConnections')) return;
        var local = !!settings.localProfile;
        var type = local ? 'local' : 'site';
        document.querySelector('input[name="aiEditProfile"][value="' + type + '"]').checked = true;
        aiById('aiProfileHint').textContent = t(settings.activeLocalProfile ? 'ai.using_local' : 'ai.using_site');
        var activate = aiById('aiSwitchProfile');
        activate.hidden = !aiEditingInactive(settings);
        activate.dataset.profile = type;
        activate.disabled = !settings.enabled || !settings.providerConfigured || !settings.chatModel;
        var localServer = local && settings.provider === 'openai-compatible';
        aiById('aiLocalServerGroup').hidden = !localServer;
        aiById('aiProviderGroup').hidden = localServer;
        aiById('aiAllowLocalGroup').hidden = localServer && settings.allowLocalProvider;
        aiById('aiLocalServer').value = aiDetectedServer()?.baseUrl || '';
        aiById('aiBaseUrl').required = localServer;
        aiById('aiBaseUrl').placeholder = localServer ? 'http://127.0.0.1:1234/v1' : 'https://api.openai.com/v1';
    }

    aiById('aiConnections')?.addEventListener('change', function(event) {
        if (event.target.name !== 'aiEditProfile') return;
        if (aiById('aiSettingsForm').dataset.edited && !window.confirm(t('ai.profile_discard'))) {
            aiRenderConnection(currentAiSettings);
            return;
        }
        loadAiSettings(event.target.value);
    });

    aiById('aiSwitchProfile')?.addEventListener('click', async function() {
        this.disabled = true;
        try {
            var data = new FormData();
            data.append('action', 'ai-switch-profile');
            data.append('profile', this.dataset.profile);
            data.append('csrf_token', CSRF_TOKEN);
            var response = await fetch('api.php', { method: 'POST', body: data });
            if (!(await response.json()).success) throw new Error();
            window.location.reload();
        } catch (error) {
            this.disabled = false;
            showToast(t('ai.profile_failed'), 'error');
        }
    });
    ['input', 'change'].forEach(function(type) {
        aiById('aiSettingsForm')?.addEventListener(type, function(event) {
            if (event.target.id === 'aiImportantVendorsOnly') return;
            this.dataset.edited = '1';
            if (aiById('aiSwitchProfile')) aiById('aiSwitchProfile').disabled = true;
        });
    });

    function aiDetectedServer() {
        if (!currentAiSettings?.localProfile || aiCurrentProvider() !== 'openai-compatible') return null;
        return aiDetectedServers.find(function(server) { return server.baseUrl === aiById('aiBaseUrl').value.trim().replace(/\/+$/, ''); });
    }

    function aiChooseServer(url) {
        var input = aiById('aiBaseUrl');
        if (!url) { input.focus(); input.select(); return; }
        if (input.value !== url) {
            input.value = url;
            aiById('aiApiKey').value = '';
            aiById('aiChatModel').value = aiById('aiTextModel').value = '';
            aiById('aiAllowLocalProvider').checked = true;
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }

    async function aiDiscoverLocal() {
        var button = aiById('aiDiscoverLocal');
        if (!button || !currentAiSettings?.localProfile) return;
        var imageStatus = aiById('aiDrawThingsStatus');
        var imageButton = aiById('aiDiscoverDrawThings');
        if (imageButton) imageButton.disabled = true;
        if (imageStatus) imageStatus.textContent = t('ai.searching_local');
        var select = aiById('aiLocalServer');
        var status = aiById('aiDiscoveryStatus');
        var request = ++aiDiscoveryRequest;
        button.disabled = true;
        status.textContent = t('ai.searching_local');
        var data = new FormData();
        data.append('action', 'ai-discover-local');
        data.append('csrf_token', CSRF_TOKEN);
        try {
            var response = await fetch('api.php', { method: 'POST', body: data, cache: 'no-store' });
            var result = await response.json();
            if (request !== aiDiscoveryRequest) return;
            if (!result.success) throw new Error();
            aiDetectedServers = result.data.servers;
            aiMask?.setGrpc(result.data.drawThingsBaseUrl?.startsWith('grpcs://') === true, result.data.drawThingsModels);
            if (imageStatus) imageStatus.textContent = result.data.drawThingsBaseUrl
                ? t('ai.drawthings_online', { url: result.data.drawThingsBaseUrl }) : t('ai.drawthings_offline');
            select.replaceChildren(new Option(t('ai.manual_url'), ''));
            aiDetectedServers.forEach(function(server) {
                select.add(new Option(server.name, server.baseUrl));
            });
            // A single match fills a fresh form only. Never change a saved or manually edited URL.
            if (!aiById('aiLocalServerGroup').hidden && aiDetectedServers.length === 1 && currentAiSettings.newLocalConnection && !aiById('aiBaseUrl').value && !aiById('aiSettingsForm').dataset.edited) {
                aiById('aiBaseUrl').value = aiDetectedServers[0].baseUrl;
                updateAiAvailability(currentAiSettings);
            }
            select.value = aiDetectedServer()?.baseUrl || '';
            status.textContent = aiDetectedServers.length ? t('ai.found_local', { count: aiDetectedServers.length }) : t('ai.no_local');
            updateAiModelPlaceholders(aiCurrentProvider());
        } catch (error) {
            if (request === aiDiscoveryRequest) status.textContent = t('ai.no_local');
            if (request === aiDiscoveryRequest && imageStatus) imageStatus.textContent = t('ai.drawthings_offline');
        } finally {
            if (request === aiDiscoveryRequest) button.disabled = false;
            if (request === aiDiscoveryRequest && imageButton) imageButton.disabled = false;
        }
    }
    aiById('aiDiscoverLocal')?.addEventListener('click', aiDiscoverLocal);
    aiById('aiDiscoverDrawThings')?.addEventListener('click', aiDiscoverLocal);
    aiById('aiLocalServer')?.addEventListener('change', function() { aiChooseServer(this.value); });

    function aiIsLocalProviderUrl(baseUrl) {
        try {
            var host = new URL(baseUrl || '').hostname.toLowerCase();
            return host === 'localhost' || host.endsWith('.localhost') || host === '[::1]'
                || /^(?:(?:127|10)\.\d+|192\.168|172\.(?:1[6-9]|2\d|3[0-1]))\.\d+\.\d+$/.test(host);
        } catch (e) {
            return false;
        }
    }

    function aiProviderIsConfigured(settings) {
        settings = settings || currentAiSettings || {};
        var provider = document.getElementById('aiProvider')?.value || settings.provider || 'openai-compatible';
        var credentials = aiProviderCredentials(settings, provider);
        var activeProvider = settings.provider || 'openai-compatible';
        var hasKey = !!document.getElementById('aiApiKey')?.value.trim()
            || (provider === activeProvider ? !!settings.hasApiKey : false)
            || !!credentials.hasApiKey;
        var baseUrl = document.getElementById('aiBaseUrl')?.value || credentials.baseUrl || settings.baseUrl || '';
        var allowLocal = document.getElementById('aiAllowLocalProvider')?.checked ?? settings.allowLocalProvider;
        var savedLocal = currentAiSettings?.providerConfigured && !currentAiSettings.hasApiKey && baseUrl === currentAiSettings.baseUrl;
        return hasKey || (allowLocal && (savedLocal || aiIsLocalProviderUrl(baseUrl)));
    }

    function aiProviderCredentials(settings, provider) {
        settings = settings || currentAiSettings || {};
        provider = provider || settings.provider || document.getElementById('aiProvider')?.value || 'openai-compatible';
        var defaults = {
            'openai-compatible': { baseUrl: 'https://api.openai.com/v1', organization: '', hasApiKey: false },
            openrouter: { baseUrl: 'https://openrouter.ai/api/v1', organization: '', hasApiKey: false },
            anthropic: { baseUrl: 'https://api.anthropic.com/v1', organization: '', hasApiKey: false },
            kie: { baseUrl: 'https://api.kie.ai', organization: '', hasApiKey: false }
        };
        var credentials = settings.providerCredentials && settings.providerCredentials[provider]
            ? settings.providerCredentials[provider]
            : {};
        return Object.assign({}, defaults[provider] || defaults['openai-compatible'], credentials);
    }

    function aiUsesOpenRouter(settings) {
        settings = settings || currentAiSettings || {};
        var provider = String(document.getElementById('aiProvider')?.value || settings.provider || '').trim();
        var credentials = aiProviderCredentials(settings, provider);
        var baseUrl = String(document.getElementById('aiBaseUrl')?.value || credentials.baseUrl || settings.baseUrl || '').trim();
        return provider === 'openrouter' || baseUrl.indexOf('openrouter.ai') !== -1;
    }

    function aiUsesAnthropic(settings) {
        settings = settings || currentAiSettings || {};
        var provider = String(document.getElementById('aiProvider')?.value || settings.provider || '').trim();
        var credentials = aiProviderCredentials(settings, provider);
        var baseUrl = String(document.getElementById('aiBaseUrl')?.value || credentials.baseUrl || settings.baseUrl || '').trim();
        return provider === 'anthropic' || baseUrl.indexOf('api.anthropic.com') !== -1;
    }

    function aiUsesKie(settings) {
        settings = settings || currentAiSettings || {};
        var provider = String(document.getElementById('aiProvider')?.value || settings.provider || '').trim();
        var credentials = aiProviderCredentials(settings, provider);
        var baseUrl = String(document.getElementById('aiBaseUrl')?.value || credentials.baseUrl || settings.baseUrl || '').trim();
        return provider === 'kie' || baseUrl.indexOf('api.kie.ai') !== -1;
    }

    var AI_TEXT_MODEL_PRESETS = Object.fromEntries(Object.entries(window.NB_AI_CATALOG).map(([key, provider]) => [key, provider.text]));

    var aiModelCatalogs = {};
    var aiCatalogLoading = {};

    function aiHasModelCatalog(provider) {
        return provider === 'openrouter' || provider === 'kie';
    }

    function aiCatalogStatus(provider) {
        if (aiCurrentProvider() !== provider) return;
        var hint = aiById('aiModelsHint');
        var button = aiById('aiRefreshModelsBtn');
        var loading = !!aiCatalogLoading[provider];
        if (button) {
            button.disabled = loading;
            if (loading) button.setAttribute('aria-busy', 'true');
            else button.removeAttribute('aria-busy');
        }
        if (!hint) return;
        if (loading) { hint.textContent = t('ai.models_loading'); return; }
        var data = aiModelCatalogs[provider];
        if (!data) { hint.textContent = ''; return; }
        var statusKey = 'ai.' + provider + '_models_' + (data.cached ? 'cached' : 'updated');
        hint.textContent = t(statusKey, { count: data.textModels.length, visible: provider === 'kie' ? aiModelSuggestions().length : data.textModels.length,
            date: new Date(data.fetchedAt * 1000).toLocaleString(document.documentElement.lang || undefined) });
        if (data.refreshError) hint.textContent += '\n' + t('ai.models_failed');
    }

    function loadAiModelCatalog(provider, force) {
        if (!aiHasModelCatalog(provider)) return;
        var catalogs = aiModelCatalogs;
        if (aiCatalogLoading[provider] || (aiModelCatalogs[provider] && !force)) { aiCatalogStatus(provider); return; }
        var failureMessage = '';
        aiCatalogLoading[provider] = true;
        aiCatalogStatus(provider);
        var formData = new FormData();
        formData.append('action', 'ai-' + provider + '-models');
        aiTargetConnection(formData);
        formData.append('csrf_token', CSRF_TOKEN);
        if (force) formData.append('refresh', '1');
        return fetch('api.php', { method: 'POST', body: formData, cache: 'no-store' })
            .then(function(response) { return response.json(); })
            .then(function(result) {
                if (!result.success || !Array.isArray(result.data?.textModels) ||
                    (provider === 'openrouter' && !Array.isArray(result.data?.imageModels))) {
                    throw new Error(result.message || t('ai.openrouter_models_invalid'));
                }
                if (catalogs !== aiModelCatalogs) return;
                aiModelCatalogs[provider] = result.data;
                if (provider === 'openrouter') applyOpenRouterModels();
                else if (aiCurrentProvider() === provider) aiModelComboboxes.forEach(function(box) { box.refresh(); });
            })
            .catch(function(error) {
                failureMessage = t(provider === 'openrouter' ? 'ai.openrouter_models_failed' : 'ai.models_failed');
            })
            .finally(function() {
                if (catalogs !== aiModelCatalogs) return;
                delete aiCatalogLoading[provider];
                if (aiCurrentProvider() !== provider) return;
                aiCatalogStatus(provider);
                if (failureMessage) aiById('aiModelsHint').textContent = failureMessage;
            });
    }

    function applyOpenRouterModels() {
        var data = aiModelCatalogs.openrouter;
        if (!data) return;
        if (Array.isArray(data.imageModels) && data.imageModels.length) {
            // Also filter older cached catalogs before populating either image picker.
            AI_IMAGE_MODEL_OPTIONS.openrouter = data.imageModels.filter(function(model) {
                return !/^openrouter\/auto(?:$|[-:])/i.test(model.id);
            }).map(function(model) {
                return { value: model.id, label: model.name || model.id };
            });
        }
        var provider = document.getElementById('aiProvider')?.value || (currentAiSettings && currentAiSettings.provider) || '';
        if (provider === 'openrouter') {
            updateAiModelPlaceholders('openrouter');
        }
        if (provider === 'openrouter' || aiImageServiceId() === 'openrouter') {
            updateAiImageModelControl(currentAiSettings || {});
            if (aiImageServiceId() === 'openrouter') aiRenderImageService(false);
        }
        // Refresh the size/cost note now that live image prices are available.
        if (typeof updateAiImageRatioIcon === 'function') updateAiImageRatioIcon();
    }

    var AI_CAPS = window.NB_AI_CAPS || { models: [], levels: ['low', 'medium', 'high'] };
    var AI_MASK = '••••••••';

    function aiById(id) { return document.getElementById(id); }

    function aiHostOf(baseUrl) {
        try { return new URL(baseUrl || '').hostname.toLowerCase(); } catch (e) { return ''; }
    }

    function aiCurrentProvider() {
        return aiById('aiProvider')?.value || (currentAiSettings && currentAiSettings.provider) || 'openai-compatible';
    }

    function aiCurrentBaseUrl() {
        return aiById('aiBaseUrl')?.value || aiProviderCredentials(currentAiSettings || {}, aiCurrentProvider()).baseUrl || '';
    }

    // What the registry (includes/ai/model-capabilities.json) knows about a model on its provider; null when unknown.
    function aiModelCaps(provider, baseUrl, model) {
        var host = aiHostOf(baseUrl);
        model = String(model || '').trim().toLowerCase();
        return AI_CAPS.models.find(function(entry) {
            return entry.provider === provider && entry.host.toLowerCase() === host && entry.model.toLowerCase() === model;
        }) || null;
    }

    // The preset models of a provider; a custom OpenAI-compatible endpoint has its own model ids, so it gets none.
    function aiProviderModelDefaults(provider, baseUrl) {
        var preset = AI_TEXT_MODEL_PRESETS[provider] || AI_TEXT_MODEL_PRESETS['openai-compatible'];
        if (provider === 'openai-compatible' && baseUrl && aiHostOf(baseUrl) !== 'api.openai.com') return { chat: '', text: '' };
        return { chat: preset.chat, text: preset.text };
    }

    // ---- Reasoning effort (per purpose) -------------------------------------------------------------------------
    var aiReasoning = { chat: 'recommended', text: 'recommended' };
    var aiLegacy = { provider: '', chat: '', text: '' }; // saved before the setting existed: nothing is sent while the model stays the same
    var aiProviderDrafts = {};                           // unsaved model choices per provider while the page stays open
    var aiLastProvider = '';

    function aiPurposeModelInput(purpose) { return aiById(purpose === 'chat' ? 'aiChatModel' : 'aiTextModel'); }

    function aiEffortLevelLabel(level) { return t('ai.reasoning_' + level); }

    function aiRenderEffort(purpose) {
        var P = purpose === 'chat' ? 'Chat' : 'Text';
        var select = aiById('ai' + P + 'Effort');
        var hint = aiById('ai' + P + 'EffortHint');
        var model = String(aiPurposeModelInput(purpose)?.value || '').trim();
        if (!select || !hint) return;
        var label = select.closest('.form-group').querySelector('label');
        var caps = aiModelCaps(aiCurrentProvider(), aiCurrentBaseUrl(), model);
        var value = aiReasoning[purpose] || 'recommended';
        var legacyHolds = value === 'legacy' && aiLegacy.provider === aiCurrentProvider() && aiLegacy[purpose] === model.toLowerCase();
        var note = '';
        if (!caps) {
            // Unknown model or endpoint: no parameter is sent, so there is nothing to choose.
            if (!legacyHolds) aiReasoning[purpose] = 'recommended';
            select.innerHTML = '';
            (select.closest('.nb-select') || select).hidden = true;
            if (label) label.hidden = true;
            hint.textContent = model ? t('ai.reasoning_unknown') : '';
            return;
        }
        if (value === 'legacy' && !legacyHolds) value = 'recommended';
        if (value !== 'legacy' && value !== 'recommended' && caps.levels.indexOf(value) === -1) {
            value = 'recommended';
            note = t('ai.reasoning_reset');
        }
        (select.closest('.nb-select') || select).hidden = false;
        if (label) label.hidden = false;
        select.innerHTML = '';
        var options = [['recommended', t('ai.reasoning_recommended_with', { level: aiEffortLevelLabel((caps.recommended && caps.recommended[purpose]) || 'medium') })]];
        caps.levels.forEach(function(level) { options.push([level, aiEffortLevelLabel(level)]); });
        if (legacyHolds) options.push(['legacy', t('ai.reasoning_legacy')]);
        options.forEach(function(option) {
            var el = document.createElement('option');
            el.value = option[0];
            el.textContent = option[1];
            select.appendChild(el);
        });
        select.value = value;
        aiReasoning[purpose] = value;
        hint.textContent = note;
    }

    ['chat', 'text'].forEach(function(purpose) {
        var P = purpose === 'chat' ? 'Chat' : 'Text';
        aiById('ai' + P + 'Effort')?.addEventListener('change', function() { aiReasoning[purpose] = this.value; });
        ['input', 'change'].forEach(function(type) {
            aiPurposeModelInput(purpose)?.addEventListener(type, function() {
                aiRenderEffort(purpose);
                aiRenderPricing();
            });
        });
    });

    function aiStashProviderModels(provider) {
        if (!provider) return;
        aiProviderDrafts[provider] = {
            chatModel: String(aiById('aiChatModel')?.value || '').trim(),
            textModel: String(aiById('aiTextModel')?.value || '').trim(),
            reasoning: Object.assign({}, aiReasoning)
        };
    }

    // Show the models and reasoning levels a provider had: unsaved choices of this page first, then what is saved, then its presets.
    function aiApplyProviderModels(provider, baseUrl) {
        var settings = currentAiSettings || {};
        var saved = provider === settings.provider
            ? { chatModel: settings.chatModel, textModel: settings.textModel, reasoning: settings.reasoning }
            : (settings.providerModels && settings.providerModels[provider]) || null;
        var source = aiProviderDrafts[provider] || saved;
        var defaults = aiProviderModelDefaults(provider, baseUrl);
        var chatInput = aiById('aiChatModel');
        var textInput = aiById('aiTextModel');
        if (chatInput) chatInput.value = source ? (source.chatModel || '') : defaults.chat;
        if (textInput) textInput.value = source ? (source.textModel || source.chatModel || '') : defaults.text;
        var reasoning = (source && source.reasoning) || {};
        aiReasoning = { chat: reasoning.chat || 'recommended', text: reasoning.text || 'recommended' };
        if (provider === settings.provider && !aiProviderDrafts[provider]) {
            aiLegacy = { provider: provider, chat: aiReasoning.chat === 'legacy' ? String(chatInput?.value || '').trim().toLowerCase() : '', text: aiReasoning.text === 'legacy' ? String(textInput?.value || '').trim().toLowerCase() : '' };
        }
        [chatInput, textInput].forEach(function(input) { if (input) updateClearButton(input); });
    }

    // ---- Prices per model ---------------------------------------------------------------------------------------
    var aiPriceChanges = {}; // "provider|model" -> {input, output, currency} (set) or null (remove); only what was touched in this form

    function aiPriceKey(provider, model) { return provider + '|' + String(model || '').trim().toLowerCase(); }

    function aiFormatNumber(value) {
        var n = parseFloat(value);
        if (!Number.isFinite(n)) return '';
        return String(parseFloat(n.toFixed(6)));
    }

    function aiSavedOverride(key) {
        var models = currentAiSettings && currentAiSettings.pricing && currentAiSettings.pricing.models;
        return (models && !Array.isArray(models) && models[key]) || null;
    }

    function aiStoredOverride(key) {
        return Object.prototype.hasOwnProperty.call(aiPriceChanges, key) ? aiPriceChanges[key] : aiSavedOverride(key);
    }

    function aiCatalogPrice(provider, baseUrl, model) {
        var host = aiHostOf(baseUrl);
        model = String(model || '').trim().toLowerCase();
        var info = (currentAiSettings && currentAiSettings.pricingInfo) || { models: [] };
        return (info.models || []).find(function(entry) {
            return entry.provider === provider && entry.host.toLowerCase() === host && entry.model.toLowerCase() === model;
        }) || null;
    }

    function aiPriceStatus(purpose) {
        var P = purpose;
        var provider = aiCurrentProvider();
        var model = String(aiPurposeModelInput(purpose)?.value || '').trim();
        var status = aiById('aiPriceRow_' + P)?.querySelector('[data-price-status]');
        if (!status) return true;
        var override = aiStoredOverride(aiPriceKey(provider, model));
        var catalog = aiCatalogPrice(provider, aiCurrentBaseUrl(), model);
        var known = true;
        status.classList.remove('ai-price-status--unknown');
        if (override && override.input !== '' && override.output !== '') {
            status.textContent = t(override.migrated ? 'ai.price_status_migrated' : 'ai.price_status_override', {
                input: aiFormatNumber(override.input), output: aiFormatNumber(override.output), currency: override.currency || 'USD'
            });
        } else if (catalog) {
            var text = t('ai.price_status_catalog', { input: aiFormatNumber(catalog.input), output: aiFormatNumber(catalog.output), date: catalog.updatedAt || '' });
            (catalog.tiers || []).forEach(function(tier) {
                text += ' ' + (tier.input !== undefined
                    ? t('ai.price_tier_absolute', { tokens: Number(tier.aboveInputTokens).toLocaleString(), input: aiFormatNumber(tier.input), output: aiFormatNumber(tier.output) })
                    : t('ai.price_tier_multiplier', { tokens: Number(tier.aboveInputTokens).toLocaleString(), input: aiFormatNumber(tier.inputMultiplier || 1), output: aiFormatNumber(tier.outputMultiplier || 1) }));
            });
            status.textContent = text;
        } else {
            known = false;
            status.textContent = t('ai.price_unknown');
            status.classList.add('ai-price-status--unknown');
        }
        return known;
    }

    function aiRenderPricing() {
        if (!aiById('aiPricingSection')) return;
        var provider = aiCurrentProvider();
        var baseUrl = aiCurrentBaseUrl();
        var chatModel = String(aiById('aiChatModel')?.value || '').trim();
        var textModel = String(aiById('aiTextModel')?.value || '').trim();
        var shared = chatModel.toLowerCase() === textModel.toLowerCase();
        var anyUnknown = false;
        ['chat', 'text'].forEach(function(purpose) {
            var row = aiById('aiPriceRow_' + purpose);
            var model = purpose === 'chat' ? chatModel : textModel;
            if (!row) return;
            if (!model || (purpose === 'text' && shared)) { row.hidden = true; return; }
            row.hidden = false;
            var titleKey = purpose === 'chat' ? (shared ? 'ai.model_group_both' : 'ai.model_group_chat') : 'ai.model_group_text';
            row.querySelector('[data-price-title]').textContent = t(titleKey) + ' · ' + model;
            var key = aiPriceKey(provider, model);
            var override = aiStoredOverride(key);
            var catalog = aiCatalogPrice(provider, baseUrl, model);
            var inputEl = aiById('aiPriceIn_' + purpose);
            var outputEl = aiById('aiPriceOut_' + purpose);
            var currencyEl = aiById('aiPriceCur_' + purpose);
            var removeEl = aiById('aiPriceRemove_' + purpose);
            inputEl.value = override ? aiFormatNumber(override.input) : '';
            outputEl.value = override ? aiFormatNumber(override.output) : '';
            inputEl.placeholder = catalog ? aiFormatNumber(catalog.input) : '';
            outputEl.placeholder = catalog ? aiFormatNumber(catalog.output) : '';
            currencyEl.value = override ? (override.currency || 'USD') : 'USD';
            removeEl.hidden = !override;
            if (!aiPriceStatus(purpose)) anyUnknown = true;
        });
        if (aiRenderImagePrice()) anyUnknown = true;
        var notice = aiById('aiUnpricedNotice');
        if (notice) notice.hidden = !anyUnknown;
        var fx = ((currentAiSettings && currentAiSettings.pricingInfo) || {}).fx;
        var fxInput = aiById('aiFxRate');
        if (fx && fxInput) {
            fxInput.placeholder = aiFormatNumber((currentAiSettings.pricingInfo.catalogFx || fx).usdPerEur);
            aiById('aiFxHint').textContent = t('ai.fx_hint', { rate: aiFormatNumber(fx.usdPerEur), date: fx.asOf || '', source: fx.source === 'settings' ? t('ai.fx_own') : fx.source });
        }
    }

    ['chat', 'text'].forEach(function(purpose) {
        ['aiPriceIn_', 'aiPriceOut_', 'aiPriceCur_'].forEach(function(prefix) {
            aiById(prefix + purpose)?.addEventListener('input', function() {
                var key = aiPriceKey(aiCurrentProvider(), aiPurposeModelInput(purpose)?.value);
                var input = aiById('aiPriceIn_' + purpose).value.trim();
                var output = aiById('aiPriceOut_' + purpose).value.trim();
                if (input === '' && output === '') {
                    if (aiSavedOverride(key)) aiPriceChanges[key] = null; else delete aiPriceChanges[key];
                } else {
                    aiPriceChanges[key] = { input: input, output: output, currency: aiById('aiPriceCur_' + purpose).value };
                }
                aiById('aiPriceRemove_' + purpose).hidden = !(input !== '' || output !== '');
                aiPriceStatus(purpose);
            });
        });
        aiById('aiPriceRemove_' + purpose)?.addEventListener('click', function() {
            aiPriceChanges[aiPriceKey(aiCurrentProvider(), aiPurposeModelInput(purpose)?.value)] = null;
            aiRenderPricing();
        });
    });

    // Only complete entries (input and output) are sent; incomplete ones leave the stored price as it is.
    function aiCollectPriceChanges() {
        var out = {};
        Object.keys(aiPriceChanges).forEach(function(key) {
            var entry = aiPriceChanges[key];
            if (entry === null) { out[key] = null; return; }
            if (entry.input !== '' && entry.output !== '') out[key] = { input: parseFloat(entry.input), output: parseFloat(entry.output), currency: entry.currency };
        });
        return out;
    }

    function maybeAutofillOpenRouterPricing(event) {
        var provider = aiCurrentProvider();
        if (provider !== 'openrouter' || !aiModelCatalogs.openrouter) return;
        var model = String(event && event.target ? event.target.value : '').trim();
        var match = (aiModelCatalogs.openrouter.textModels || []).find(function(entry) { return entry.id === model; });
        if (!match || (!match.promptCentsPerMillion && !match.completionCentsPerMillion)) return;
        var key = aiPriceKey(provider, model);
        if (aiStoredOverride(key)) return;
        // OpenRouter lists USD per token; the cents per million it gives are USD per million times 100.
        aiPriceChanges[key] = { input: String(match.promptCentsPerMillion / 100), output: String(match.completionCentsPerMillion / 100), currency: 'USD' };
        aiRenderPricing();
        if (typeof showToast === 'function') showToast(t('ai.pricing_autofilled'), 'info');
    }

    // ---- Stored keys: never shown, only whether one exists --------------------------------------------------------
    function aiSetSecretField(inputId, removeId, hintId, hasKey) {
        var input = aiById(inputId);
        if (input) {
            input.value = '';
            input.placeholder = hasKey ? AI_MASK : '';
        }
        var hint = aiById(hintId);
        if (hint) hint.textContent = hasKey ? t('ai.api_key_saved') : t('ai.api_key_missing');
        var remove = aiById(removeId);
        if (remove) remove.hidden = !hasKey;
    }

    // A mask (or anything made only of bullets) is never a key.
    function aiTypedSecret(id) {
        var value = String(aiById(id)?.value || '').trim();
        return /^[•●·*\s]*$/.test(value) ? '' : value;
    }

    function updateAiModelPlaceholders(provider) {
        var refreshButton = aiById('aiRefreshModelsBtn');
        var catalog = aiHasModelCatalog(provider);
        var canRefresh = catalog || aiCanListSavedModels(provider) || !!aiDetectedServer();
        if (refreshButton) refreshButton.hidden = !canRefresh;
        var modelToolbar = aiById('aiModelToolbar');
        if (modelToolbar) {
            modelToolbar.hidden = !canRefresh;
            aiById('aiImportantVendorsOnly').closest('label').hidden = !catalog;
        }
        var preset = currentAiSettings?.newLocalConnection ? { chat: '', text: '' }
            : aiProviderModelDefaults(provider, aiById('aiBaseUrl')?.value || '');
        var chatInput = aiById('aiChatModel');
        var textInput = aiById('aiTextModel');
        if (chatInput) { chatInput.placeholder = preset.chat; updateClearButton(chatInput); }
        if (textInput) { textInput.placeholder = preset.text; updateClearButton(textInput); }
        aiModelComboboxes.forEach(function(combobox) { combobox.refresh(); });
        aiRenderEffort('chat');
        aiRenderEffort('text');
        aiRenderPricing();
        if (aiHasModelCatalog(provider)) {
            loadAiModelCatalog(provider);
        } else {
            loadProviderModels(false);
        }
    }

    var AI_IMPORTANT_VENDORS = ['anthropic', 'openai', 'google', 'mistralai'];
    function aiModelVendor(model) {
        if (aiCurrentProvider() === 'kie') {
            var family = String(model).split('-')[0];
            return ({ claude: 'anthropic', gpt: 'openai', gemini: 'google', kimi: 'moonshot', grok: 'x-ai' })[family] || family;
        }
        return String(model).split('/')[0].toLowerCase();
    }
    function aiIsInteractiveModel(model) { return !/:batch(?:$|:)/i.test(String(model)); }
    function aiModelVendorLabel(vendor) {
        return ({ anthropic: 'Anthropic', openai: 'OpenAI', google: 'Google', mistralai: 'Mistral',
            'meta-llama': 'Meta', 'x-ai': 'xAI', deepseek: 'DeepSeek', moonshot: 'Moonshot AI', qwen: 'Qwen' })[vendor] || vendor;
    }
    function aiGroupModelSuggestions(models) {
        // Preserve the catalog's newest-first order within each vendor.
        var groups = new Map();
        models.forEach(function(model) {
            var vendor = aiModelVendor(model);
            if (!groups.has(vendor)) groups.set(vendor, []);
            groups.get(vendor).push(model);
        });
        return Array.from(groups.keys()).sort(function(a, b) {
            var aRank = AI_IMPORTANT_VENDORS.indexOf(a), bRank = AI_IMPORTANT_VENDORS.indexOf(b);
            if (aRank !== -1 || bRank !== -1) return (aRank === -1 ? 99 : aRank) - (bRank === -1 ? 99 : bRank);
            return aiModelVendorLabel(a).localeCompare(aiModelVendorLabel(b));
        }).flatMap(function(vendor) { return groups.get(vendor); });
    }

    function aiModelFilterChanged() {
        aiModelComboboxes.forEach(function(box) { box.refresh(); });
        if (aiCurrentProvider() === 'kie' && aiModelCatalogs.kie) aiCatalogStatus('kie');
    }

    function aiModelSuggestions() {
        var provider = document.getElementById('aiProvider')?.value
            || (currentAiSettings && currentAiSettings.provider) || 'openai-compatible';
        var preset = AI_TEXT_MODEL_PRESETS[provider] || AI_TEXT_MODEL_PRESETS['openai-compatible'];
        // The provider's own list wins once it is loaded; the presets are the fallback.
        var catalog = aiModelCatalogs[provider];
        var detected = aiDetectedServer();
        if (detected && !aiCanListSavedModels(provider)) return detected.models.filter(aiIsInteractiveModel);
        if (currentAiSettings?.newLocalConnection && !detected) return [];
        var models = catalog?.textModels.length ? catalog.textModels.map(function(entry) { return entry.id; })
            : (aiCanListSavedModels(provider) && aiLiveModels[provider]?.length ? aiLiveModels[provider]
                : (aiIsLocalProviderUrl(aiCurrentBaseUrl()) ? [] : preset.suggestions));
        models = models.filter(aiIsInteractiveModel);
        if (aiHasModelCatalog(provider)) {
            if (aiById('aiImportantVendorsOnly')?.checked !== false) {
                models = models.filter(function(model) { return AI_IMPORTANT_VENDORS.includes(aiModelVendor(model)); });
            }
            return aiGroupModelSuggestions(models);
        }
        return models;
    }

    // Models the saved provider offers (GET /models through the server, admins only).
    var aiLiveModels = {};
    var aiLiveModelsLoading = {};

    function aiCanListSavedModels(provider) {
        return provider === currentAiSettings?.provider && !currentAiSettings.newLocalConnection && !!currentAiSettings.providerConfigured
            && aiById('aiBaseUrl')?.value.trim().replace(/\/+$/, '') === currentAiSettings.baseUrl;
    }

    async function loadProviderModels(force) {
        var provider = aiCurrentProvider();
        var hint = aiById('aiModelsHint');
        var button = aiById('aiRefreshModelsBtn');
        if (!hint || aiHasModelCatalog(provider)) return;
        if (!aiCanListSavedModels(provider)) {
            var detected = aiDetectedServer();
            if (detected && force) return aiDiscoverLocal();
            button.disabled = false;
            hint.textContent = detected ? t('ai.models_loaded', { count: detected.models.length }) : '';
            return;
        }
        if (aiLiveModelsLoading[provider] === aiLiveModels) return;
        button.disabled = false;
        if (aiLiveModels[provider] && !force) {
            hint.textContent = t('ai.models_loaded', { count: aiLiveModels[provider].length });
            return;
        }
        // A save replaces the cache. An earlier response must not populate the new endpoint's list.
        var cache = aiLiveModels;
        aiLiveModelsLoading[provider] = cache;
        var formData = new FormData();
        formData.append('action', 'ai-list-models');
        aiTargetConnection(formData);
        formData.append('csrf_token', CSRF_TOKEN);
        formData.append('localProfile', currentAiSettings.localProfile ? '1' : '0');
        button.disabled = true;
        hint.textContent = t('ai.models_loading');
        try {
            var response = await fetch('api.php', { method: 'POST', body: formData, cache: 'no-store' });
            var result = await response.json();
            if (cache !== aiLiveModels || aiCurrentProvider() !== provider || !aiCanListSavedModels(provider)) return;
            if (!result.success && result.data?.error === 'auth') {
                hint.textContent = t('ai.models_auth_failed');
                return;
            }
            if (!result.success || result.data?.provider !== provider || !Array.isArray(result.data.models)) throw new Error();
            cache[provider] = result.data.models;
            hint.textContent = t('ai.models_loaded', { count: cache[provider].length });
            aiModelComboboxes.forEach(function(box) { box.refresh(); });
        } catch (error) {
            if (cache === aiLiveModels && aiCurrentProvider() === provider && aiCanListSavedModels(provider)) {
                hint.textContent = t(aiIsLocalProviderUrl(aiCurrentBaseUrl()) ? 'ai.local_models_failed' : 'ai.models_failed');
            }
        } finally {
            if (aiLiveModelsLoading[provider] === cache) {
                delete aiLiveModelsLoading[provider];
                if (aiCurrentProvider() === provider) button.disabled = false;
            }
        }
    }

    // Custom combobox: identical rendering in every browser (incl. Safari and
    // embedded webviews) instead of the unstylable native datalist popup.
    var aiModelComboboxes = [];
    function setupModelCombobox(root) {
        var input = root.querySelector('input');
        var toggle = root.querySelector('.nb-combobox__toggle');
        var list = root.querySelector('.nb-combobox__list');
        if (!input || !list) return null;
        var activeIndex = -1;
        var navigation = [];
        var lastFilter = '';
        var expandedVendors = new Map();
        list.id = input.id + '-suggestions';
        input.setAttribute('aria-controls', list.id);

        function close() {
            list.hidden = true;
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
            activeIndex = -1;
        }

        function select(value) {
            input.value = value;
            expandedVendors.set(aiModelVendor(value), true);
            close();
            updateClearButton(input);
            input.dispatchEvent(new Event('change', { bubbles: true }));
            input.focus();
        }

        function updateNavigation() {
            navigation = Array.from(list.querySelectorAll('.nb-combobox__group-label, .nb-combobox__option')).filter(function(item) {
                return !item.closest('.nb-combobox__group-items[hidden]');
            });
        }

        function highlight(index) {
            activeIndex = index;
            list.querySelectorAll('.is-active').forEach(function(item) { item.classList.remove('is-active'); });
            list.querySelectorAll('.nb-combobox__option').forEach(function(item) { item.setAttribute('aria-selected', 'false'); });
            var item = navigation[index];
            if (item) {
                item.classList.add('is-active');
                if (item.classList.contains('nb-combobox__option')) item.setAttribute('aria-selected', 'true');
                input.setAttribute('aria-activedescendant', item.id);
                item.scrollIntoView({ block: 'nearest' });
            } else input.removeAttribute('aria-activedescendant');
        }

        function expand(header, value) {
            var body = document.getElementById(header.getAttribute('aria-controls'));
            header.setAttribute('aria-expanded', String(value));
            body.hidden = !value;
            expandedVendors.set(header.dataset.vendor, value);
            updateNavigation();
            highlight(navigation.indexOf(header));
        }

        function open(filterText) {
            lastFilter = filterText;
            var grouped = !root.hasAttribute('data-image-combobox') && aiHasModelCatalog(aiCurrentProvider());
            var all = root.hasAttribute('data-image-combobox') ? aiImageServiceSuggestions() : aiModelSuggestions();
            var filter = String(filterText || '').trim().toLowerCase();
            var searching = !!filter && all.indexOf(input.value.trim()) === -1;
            var names = new Map();
            if (searching && grouped && aiCurrentProvider() === 'kie') {
                (aiModelCatalogs.kie?.textModels || []).forEach(function(entry) { names.set(entry.id, String(entry.name || '').toLowerCase()); });
            }
            var items = searching ? all.filter(function(model) {
                return model.toLowerCase().includes(filter) || names.get(model)?.includes(filter)
                    || (grouped && aiModelVendorLabel(aiModelVendor(model)).toLowerCase().includes(filter));
            }) : all;
            if (!items.length) { close(); return; }
            list.innerHTML = '';
            list.setAttribute('role', grouped ? 'tree' : 'listbox');
            list.setAttribute('aria-label', input.labels?.[0]?.textContent || t('ai.model_label'));
            input.setAttribute('aria-haspopup', grouped ? 'tree' : 'listbox');
            var group = list, previousVendor = null;
            items.forEach(function(model, index) {
                var vendor = aiModelVendor(model);
                if (grouped && vendor !== previousVendor) {
                    var container = document.createElement('div');
                    container.className = 'nb-combobox__group';
                    container.setAttribute('role', 'none');
                    var heading = document.createElement('button');
                    heading.type = 'button'; heading.tabIndex = -1;
                    heading.id = list.id + '-vendor-' + index;
                    heading.className = 'nb-combobox__group-label';
                    heading.setAttribute('role', 'treeitem');
                    heading.setAttribute('aria-level', '1');
                    heading.dataset.vendor = vendor;
                    heading.textContent = aiModelVendorLabel(vendor);
                    heading.setAttribute('aria-label', aiModelVendorLabel(vendor));
                    group = document.createElement('div');
                    group.id = heading.id + '-items';
                    group.className = 'nb-combobox__group-items';
                    group.setAttribute('role', 'group');
                    group.setAttribute('aria-label', aiModelVendorLabel(vendor));
                    heading.setAttribute('aria-controls', group.id);
                    heading.setAttribute('aria-owns', group.id);
                    var isOpen = searching || (expandedVendors.has(vendor) ? expandedVendors.get(vendor) : vendor === aiModelVendor(input.value));
                    heading.setAttribute('aria-expanded', String(isOpen));
                    group.hidden = !isOpen;
                    heading.addEventListener('mousedown', function(event) { event.preventDefault(); });
                    heading.addEventListener('click', function() {
                        input.focus();
                        expand(heading, heading.getAttribute('aria-expanded') !== 'true');
                    });
                    container.appendChild(heading); container.appendChild(group);
                    list.appendChild(container);
                    previousVendor = vendor;
                }
                var item = document.createElement('div');
                item.id = list.id + '-model-' + index;
                item.className = 'nb-combobox__option';
                item.setAttribute('role', grouped ? 'treeitem' : 'option');
                if (grouped) item.setAttribute('aria-level', '2');
                item.dataset.model = model;
                item.textContent = model;
                item.addEventListener('mousedown', function(event) {
                    event.preventDefault();
                    select(model);
                });
                group.appendChild(item);
            });
            list.hidden = false;
            input.setAttribute('aria-expanded', 'true');
            updateNavigation();
            highlight(-1);
        }

        input.addEventListener('input', function() {
            updateClearButton(input);
            open(input.value);
        });
        input.addEventListener('keydown', function(event) {
            var current = navigation[activeIndex];
            var isHeader = current?.classList.contains('nb-combobox__group-label');
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                if (list.hidden) open(input.value);
                var count = navigation.length;
                if (!count || list.hidden) return;
                var next = event.key === 'ArrowDown'
                    ? (activeIndex + 1) % count
                    : (activeIndex < 0 ? count - 1 : (activeIndex - 1 + count) % count);
                highlight(next);
            } else if (event.key === 'Enter' && !list.hidden && current) {
                event.preventDefault();
                if (isHeader) expand(current, current.getAttribute('aria-expanded') !== 'true');
                else select(current.dataset.model);
            } else if (!list.hidden && current && (event.key === 'ArrowRight' || event.key === 'ArrowLeft')) {
                if (isHeader) {
                    event.preventDefault();
                    if (event.key === 'ArrowRight' && current.getAttribute('aria-expanded') === 'true') {
                        if (navigation[activeIndex + 1]?.dataset.model) highlight(activeIndex + 1);
                    } else expand(current, event.key === 'ArrowRight');
                } else if (event.key === 'ArrowLeft' && current.closest('.nb-combobox__group')) {
                    event.preventDefault();
                    highlight(navigation.indexOf(current.closest('.nb-combobox__group').querySelector('.nb-combobox__group-label')));
                }
            } else if (event.key === 'Escape' && !list.hidden) {
                event.stopPropagation();
                close();
            }
        });
        input.addEventListener('blur', close);
        if (toggle) {
            toggle.addEventListener('mousedown', function(event) {
                event.preventDefault();
                loadProviderModels(false);
                if (list.hidden) { input.focus(); open(''); }
                else close();
            });
        }
        return { refresh: function() { if (!list.hidden) open(lastFilter); } };
    }

    document.querySelectorAll('[data-model-combobox]').forEach(function(root) {
        var combobox = setupModelCombobox(root);
        if (combobox) aiModelComboboxes.push(combobox);
    });

    ['aiChatModel', 'aiTextModel'].forEach(function(id) { document.getElementById(id)?.addEventListener('change', maybeAutofillOpenRouterPricing); });

    var AI_IMAGE_MODEL_OPTIONS = Object.fromEntries(Object.entries(window.NB_AI_CATALOG).map(([key, provider]) => [key, provider.images.map(image => ({ value: image.value, label: image.label.startsWith('ai.') ? t(image.label) : image.label }))]));

    function normalizeOpenRouterImageModel(model) {
        model = String(model || '').trim();
        var aliases = window.NB_AI_CATALOG.openrouter.imageAliases;
        var valid = AI_IMAGE_MODEL_OPTIONS.openrouter.map(function(option) {
            return option.value;
        });
        if (valid.indexOf(model) !== -1) {
            return model;
        }
        return aliases[model] || 'openai/gpt-5.4-image-2';
    }

    function normalizeOpenAiImageModel(model) {
        model = String(model || '').trim();
        return model === 'gpt-image-2' ? model : 'gpt-image-2';
    }

    function normalizeKieImageModel(model) {
        model = String(model || '').trim();
        var aliases = window.NB_AI_CATALOG.kie.imageAliases;
        model = aliases[model] || model;
        return model || AI_IMAGE_MODEL_OPTIONS.kie[0].value;
    }

    function currentAiProviderKey(settings) {
        settings = settings || currentAiSettings || {};
        var provider = document.getElementById('aiProvider')?.value || settings.provider || 'openai-compatible';
        if (provider === 'kie' || aiUsesKie(settings)) return 'kie';
        return provider === 'openrouter' || aiUsesOpenRouter(settings) ? 'openrouter' : 'openai-compatible';
    }

    // ---- Image service: chosen apart from the chat provider ----------------------------------------------------
    var AI_IMG = window.NB_AI_IMAGE_SERVICES || { services: {}, ids: [] };
    var aiImagePriceChanges = {};

    function aiImageServiceId(settings) {
        settings = settings || currentAiSettings || {};
        return aiById('aiImageService')?.value || (settings.imageService && settings.imageService.provider) || 'inherit';
    }

    function aiImageServiceStatusOf(id, settings) {
        settings = settings || currentAiSettings || {};
        return ((settings.imageServiceStatus || {}).services || {})[id] || {};
    }

    // The model in effect for an explicit service: typed, otherwise the default of the service.
    function aiImageServiceModelValue(id) {
        id = id || aiImageServiceId();
        var typed = String(aiById('aiImageServiceModel')?.value || '').trim();
        if (typed) return typed;
        var entry = AI_IMG.services[id] || {};
        if (entry.catalogModels) { var options = AI_IMAGE_MODEL_OPTIONS[id] || []; return options[0] ? options[0].value : ''; }
        return entry.defaultModel || '';
    }

    // Image service catalogs loaded through the server and retained for this page view.
    var aiLiveImageModels = {};
    var aiLiveImageLoading = {};

    function aiImageServiceSuggestions() {
        var id = aiImageServiceId();
        var entry = AI_IMG.services[id];
        if (!entry) return [];
        if (id === 'kie' && aiLiveImageModels.kie?.models.length) return aiLiveImageModels.kie.models.map(function(row) { return row.id; });
        if (entry.catalogModels) return (AI_IMAGE_MODEL_OPTIONS[id] || []).map(function(option) { return option.value; }).filter(aiIsInteractiveModel);
        var ids = (entry.models || []).map(function(model) { return model.id; });
        ((aiLiveImageModels[id] || {}).models || []).forEach(function(model) { if (ids.indexOf(model.id) === -1) ids.push(model.id); });
        return ids.filter(aiIsInteractiveModel);
    }

    function aiLoadLiveImageModels(id, refresh) {
        if (!['fal', 'comet', 'kie'].includes(id)) return;
        if ((aiLiveImageModels[id] && !refresh) || aiLiveImageLoading[id]) return;
        var catalogs = aiLiveImageModels;
        aiLiveImageLoading[id] = true;
        var hint = aiById('aiImageServiceModelHint');
        if (hint && aiImageServiceId() === id) hint.textContent = t('ai.models_loading');
        var formData = new FormData();
        formData.append('action', 'ai-image-models');
        aiTargetConnection(formData);
        formData.append('service', id);
        if (id === 'kie') formData.append('inherit', aiImageServiceId() === 'inherit' ? '1' : '0');
        if (refresh) formData.append('refresh', '1');
        formData.append('csrf_token', CSRF_TOKEN);
        fetch('api.php', { method: 'POST', body: formData, cache: 'no-store' })
            .then(function(response) { return response.json(); })
            .then(function(result) {
                if (!result.success || !Array.isArray(result.data?.models)) throw new Error(result.message || t('ai.openrouter_models_invalid'));
                if (catalogs !== aiLiveImageModels) return;
                aiLiveImageModels[id] = result.data;
            })
            .catch(function(error) {
                if (catalogs !== aiLiveImageModels) return;
                aiLiveImageModels[id] = Object.assign({}, aiLiveImageModels[id] || { models: [] }, { failed: String(error.message || '') });
            })
            .finally(function() {
                if (catalogs !== aiLiveImageModels) return;
                aiLiveImageLoading[id] = false;
                if (aiImageServiceId() === id || (id === 'kie' && aiImageServiceId() === 'inherit' && currentAiProviderKey() === 'kie')) {
                    aiRenderImageService(false);
                    aiModelComboboxes.forEach(function(box) { box.refresh(); });
                    updateAiImageModelControl(currentAiSettings || {});
                }
            });
    }

    // What the registry knows about a model: a listed model, or the defaults of the service (not verified).
    function aiImageModelInfo(id, model) {
        var entry = AI_IMG.services[id];
        if (!entry || entry.catalogModels) return null;
        var found = (entry.models || []).find(function(item) { return item.id.toLowerCase() === String(model || '').toLowerCase(); });
        if (!found && id === 'kie') found = aiLiveImageModels.kie?.models.find(function(row) { return row.id === model; });
        return found || { id: model, verified: (entry.defaults || {}).verified, note: (entry.defaults || {}).note, known: false, price: null, resolutions: (entry.defaults || {}).resolutions || [] };
    }

    // Whether images can be generated with the service as it is chosen in the form (a typed key counts).
    function aiImageServiceUsable(settings) {
        settings = settings || currentAiSettings || {};
        var id = aiImageServiceId(settings);
        if (id === 'inherit') return !aiUsesAnthropic(settings);
        if (id === 'drawthings') return !!settings.localProfile && !!settings.allowLocalProvider;
        var status = aiImageServiceStatusOf(id, settings);
        var hasKey = !!aiTypedSecret('aiImageApiKey') || !!status.hasApiKey || !!status.chatKeyAvailable;
        var base = id === 'custom' ? String(aiById('aiImageCustomBaseUrl')?.value || ((settings.imageService || {}).custom || {}).baseUrl || '').trim() : 'x';
        var local = !!settings.allowLocalProvider && id === 'custom' && aiIsLocalProviderUrl(base);
        return (hasKey || local) && base !== '' && aiImageServiceModelValue(id) !== '';
    }

    // Why images cannot be generated with the service as chosen in the form ('' when they can). Shown in the image tool.
    function aiImageUnavailableMessage(settings) {
        settings = settings || currentAiSettings || {};
        var id = aiImageServiceId(settings);
        if (id === 'inherit') return aiUsesAnthropic(settings) ? t('ai.image_service_inherit_anthropic') : '';
        if (id === 'drawthings') return aiImageServiceUsable(settings) ? '' : t('ai.allow_local_provider_hint');
        var entry = AI_IMG.services[id] || {};
        var name = entry.label ? t(entry.label) : id;
        var status = aiImageServiceStatusOf(id, settings);
        var base = id === 'custom' ? String(aiById('aiImageCustomBaseUrl')?.value || ((settings.imageService || {}).custom || {}).baseUrl || '').trim() : 'x';
        var local = !!settings.allowLocalProvider && id === 'custom' && aiIsLocalProviderUrl(base);
        if (id === 'custom' && base === '') return t('ai.image_service_custom_base_url_missing');
        if (!aiTypedSecret('aiImageApiKey') && !status.hasApiKey && !status.chatKeyAvailable && !local) return t('ai.image_service_unusable_key', { service: name });
        if (aiImageServiceModelValue(id) === '') return t('ai.image_service_unusable_model', { service: name });
        return '';
    }

    // The service and model the image price belongs to; null when no image can be generated.
    function aiImagePriceContext() {
        var id = aiImageServiceId();
        if (id === 'drawthings') return null;
        if (id === 'inherit') {
            if (aiUsesAnthropic()) return null;
            id = currentAiProviderKey();
            var model = String(aiById('aiImageModelPicker')?.value || aiById('aiImageModel')?.value || '').trim();
            return model ? { service: id, model: model, inherit: true } : null;
        }
        var chosen = aiImageServiceModelValue(id);
        return chosen ? { service: id, model: chosen, inherit: false } : null;
    }

    function aiImagePriceKey(service, model) { return service + '|' + String(model || '').trim().toLowerCase(); }
    function aiStoredImagePrice(key) { return (((currentAiSettings || {}).pricing || {}).imageModels || {})[key] || null; }

    var AI_IMG_RESOLUTIONS = ['1K', '2K', '3K', '4K'];
    var AI_IMG_QUALITIES = ['low', 'medium', 'high'];

    // The inputs of the image price row as one entry: a price for any image and optional tables by resolution and quality.
    function aiReadImagePriceInputs() {
        var entry = { perImage: aiById('aiPriceImage').value.trim(), currency: aiById('aiPriceCur_image').value, byResolution: {}, byQuality: {} };
        AI_IMG_RESOLUTIONS.forEach(function(step) { entry.byResolution[step] = aiById('aiPriceRes_' + step).value.trim(); });
        AI_IMG_QUALITIES.forEach(function(step) { entry.byQuality[step] = aiById('aiPriceQual_' + step).value.trim(); });
        return entry;
    }

    function aiImagePriceEntryEmpty(entry) {
        if (!entry) return true;
        var any = String(entry.perImage || '') !== '';
        Object.keys(entry.byResolution || {}).forEach(function(step) { if (String(entry.byResolution[step]) !== '') any = true; });
        Object.keys(entry.byQuality || {}).forEach(function(step) { if (String(entry.byQuality[step]) !== '') any = true; });
        return !any;
    }

    function aiFillImagePriceInputs(entry, placeholder) {
        entry = entry || {};
        aiById('aiPriceImage').value = entry.perImage !== undefined ? entry.perImage : '';
        aiById('aiPriceImage').placeholder = placeholder && placeholder.perImage !== undefined ? aiFormatNumber(placeholder.perImage) : '';
        AI_IMG_RESOLUTIONS.forEach(function(step) {
            aiById('aiPriceRes_' + step).value = entry.byResolution && entry.byResolution[step] !== undefined ? entry.byResolution[step] : '';
            aiById('aiPriceRes_' + step).placeholder = placeholder && placeholder.byResolution && placeholder.byResolution[step] !== undefined ? aiFormatNumber(placeholder.byResolution[step]) : '';
        });
        AI_IMG_QUALITIES.forEach(function(step) {
            aiById('aiPriceQual_' + step).value = entry.byQuality && entry.byQuality[step] !== undefined ? entry.byQuality[step] : '';
            aiById('aiPriceQual_' + step).placeholder = placeholder && placeholder.byQuality && placeholder.byQuality[step] !== undefined ? aiFormatNumber(placeholder.byQuality[step]) : '';
        });
    }

    function aiRenderImagePrice() {
        var row = aiById('aiPriceRow_image');
        if (!row) return false;
        var context = aiImagePriceContext();
        if (!context) { row.hidden = true; return false; }
        row.hidden = false;
        row.querySelector('[data-price-title]').textContent = t('ai.image_price_model') + ' · ' + context.model;
        var key = aiImagePriceKey(context.service, context.model);
        var pending = Object.prototype.hasOwnProperty.call(aiImagePriceChanges, key) ? aiImagePriceChanges[key] : undefined;
        var stored = aiStoredImagePrice(key);
        var shown = pending === undefined ? stored : pending;
        if (shown && aiImagePriceEntryEmpty(shown)) shown = null;
        var info = context.inherit ? null : aiImageModelInfo(context.service, context.model);
        var catalog = info && info.price ? info.price : null;
        // Typing keeps its own inputs: refill only when the model or the stored state changed
        if (row.getAttribute('data-for') !== key + '|' + (pending === undefined ? 's' : 'p')) {
            aiFillImagePriceInputs(shown, catalog);
            aiById('aiPriceCur_image').value = shown ? (shown.currency || 'USD') : (catalog ? (catalog.currency || 'USD') : 'USD');
            row.setAttribute('data-for', key + '|' + (pending === undefined ? 's' : 'p'));
        }
        aiById('aiPriceRemove_image').hidden = !shown;
        var tables = function(entry) { return !!entry && (Object.keys(entry.byResolution || {}).some(function(k) { return String(entry.byResolution[k]) !== ''; }) || Object.keys(entry.byQuality || {}).some(function(k) { return String(entry.byQuality[k]) !== ''; })); };
        var details = aiById('aiPriceImageDetails');
        if (details && (tables(shown) || (catalog && (catalog.byResolution || catalog.byQuality)))) details.open = true;
        var defaultCents = parseFloat(aiById('aiImagePrice')?.value || '0') || 0;
        var status = row.querySelector('[data-price-status]');
        var unknown = false;
        if (shown && String(shown.perImage || '') !== '') status.textContent = t('ai.image_price_status_override', { price: aiFormatNumber(shown.perImage), currency: shown.currency || 'USD' }) + (tables(shown) ? ' ' + t('ai.image_price_status_tables') : '');
        else if (tables(shown)) status.textContent = t('ai.image_price_status_tables_only');
        else if (catalog && catalog.perImage === undefined && (catalog.byResolution || catalog.byQuality)) status.textContent = t('ai.image_price_status_catalog_tables', { date: catalog.updatedAt || '' });
        else if (catalog && catalog.perImage !== undefined) status.textContent = t('ai.image_price_status_catalog', { price: aiFormatNumber(catalog.perImage), currency: catalog.currency || 'USD', date: catalog.updatedAt || '' });
        else if (defaultCents > 0) status.textContent = t('ai.image_price_status_default', { cents: aiFormatNumber(defaultCents) });
        else { status.textContent = t('ai.price_unknown'); unknown = true; }
        return unknown;
    }

    {
        ['aiPriceImage', 'aiPriceCur_image'].concat(AI_IMG_RESOLUTIONS.map(function(step) { return 'aiPriceRes_' + step; }), AI_IMG_QUALITIES.map(function(step) { return 'aiPriceQual_' + step; })).forEach(function(id) {
            aiById(id)?.addEventListener('input', function() {
                var context = aiImagePriceContext();
                if (!context) return;
                var key = aiImagePriceKey(context.service, context.model);
                var entry = aiReadImagePriceInputs();
                if (aiImagePriceEntryEmpty(entry)) {
                    if (aiStoredImagePrice(key)) aiImagePriceChanges[key] = null; else delete aiImagePriceChanges[key];
                } else {
                    aiImagePriceChanges[key] = entry;
                }
                aiById('aiPriceRow_image').setAttribute('data-for', key + '|' + (Object.prototype.hasOwnProperty.call(aiImagePriceChanges, key) ? 'p' : 's'));
                aiById('aiPriceRemove_image').hidden = aiImagePriceEntryEmpty(entry);
                aiRenderImagePrice();
            });
        });
    }
    aiById('aiPriceRemove_image')?.addEventListener('click', function() {
        var context = aiImagePriceContext();
        if (context) aiImagePriceChanges[aiImagePriceKey(context.service, context.model)] = null;
        aiById('aiPriceRow_image')?.removeAttribute('data-for');
        aiRenderImagePrice();
    });
    aiById('aiImagePrice')?.addEventListener('input', aiRenderImagePrice);

    function aiCollectImagePriceChanges() {
        var out = {};
        var number = function(value) { return String(value) !== '' && !isNaN(parseFloat(value)) ? parseFloat(value) : null; };
        Object.keys(aiImagePriceChanges).forEach(function(key) {
            var entry = aiImagePriceChanges[key];
            if (entry === null) { out[key] = null; return; }
            var clean = { currency: entry.currency };
            if (number(entry.perImage) !== null) clean.perImage = number(entry.perImage);
            ['byResolution', 'byQuality'].forEach(function(field) {
                Object.keys(entry[field] || {}).forEach(function(step) {
                    if (number(entry[field][step]) !== null) { clean[field] = clean[field] || {}; clean[field][step] = number(entry[field][step]); }
                });
            });
            out[key] = Object.keys(clean).length > 1 ? clean : null;
        });
        return out;
    }

    // Key field: the hint says where the key in use comes from. resetField clears what was typed.
    function aiRenderImageKey(resetField) {
        var id = aiImageServiceId();
        var status = aiImageServiceStatusOf(id);
        if (resetField) aiSetSecretField('aiImageApiKey', 'aiRemoveImageApiKey', 'aiImageApiKeyHint', !!status.hasApiKey);
        var input = aiById('aiImageApiKey');
        var hint = aiById('aiImageApiKeyHint');
        if (!input || !hint) return;
        var source = status.hasApiKey ? 'own' : (status.chatKeyAvailable ? 'chat' : 'none');
        input.placeholder = status.hasApiKey ? AI_MASK : '';
        hint.textContent = t('ai.image_service_key_' + source);
        var remove = aiById('aiRemoveImageApiKey');
        if (remove) remove.hidden = !status.hasApiKey;
    }

    function aiRenderImageService(resetKey) {
        if (!aiById('aiImageServiceSection')) return;
        var id = aiImageServiceId();
        var drawThings = id === 'drawthings';
        var explicit = id !== 'inherit' && !drawThings;
        if (aiById('aiDrawThingsGroup')) {
            aiById('aiDrawThingsGroup').hidden = !drawThings;
            aiById('aiDrawThingsLimitGroup').hidden = !drawThings;
            aiById('aiDrawThingsMinutes').disabled = !drawThings;
            if (drawThings) aiById('aiDrawThingsModel').value = aiImageServiceModelValue(id);
        }
        aiById('aiImageServiceModelGroup').hidden = !explicit;
        aiById('aiImageServiceKeyGroup').hidden = !explicit;
        aiById('aiImageCustomGroup').hidden = id !== 'custom';
        aiById('aiImageExtraGroup').hidden = !(id === 'fal' || id === 'comet' || id === 'custom');
        var entry = AI_IMG.services[id] || {};
        var modelInput = aiById('aiImageServiceModel');
        if (modelInput) { modelInput.placeholder = entry.defaultModel || ''; updateClearButton(modelInput); }
        if (id === 'openrouter') loadAiModelCatalog('openrouter'); // the live list of image models, also under another chat provider
        aiRenderImageKey(resetKey);
        var notice = aiById('aiImageServiceNotice');
        var hint = aiById('aiImageServiceHint');
        var modelHint = aiById('aiImageServiceModelHint');
        var text = '';
        var kind = 'warning';
        if (drawThings) {
            hint.textContent = t('ai.drawthings_reference');
            modelHint.textContent = '';
        } else if (!explicit) {
            hint.textContent = t('ai.image_service_inherit_hint');
            if (aiUsesAnthropic()) text = t('ai.image_service_inherit_anthropic');
            modelHint.textContent = '';
        } else {
            hint.textContent = '';
            var model = aiImageServiceModelValue(id);
            var info = aiImageModelInfo(id, model);
            modelHint.textContent = '';
            if (info && info.verified === false) { text = t('ai.image_service_unverified'); kind = 'info'; modelHint.textContent = info.note || ''; }
            else if (info && info.note) modelHint.textContent = info.note;
            if (['kie', 'fal', 'comet'].includes(id)) {
                var live = aiLiveImageModels[id];
                if (!live && !aiLiveImageLoading[id]) aiLoadLiveImageModels(id, false);
                else if (aiLiveImageLoading[id]) modelHint.textContent = t('ai.models_loading');
                else if (live && live.failed !== undefined) modelHint.textContent = t('ai.models_failed');
                else if (live) modelHint.textContent = t('ai.image_service_models_loaded', { count: (live.models || []).length });
            }
            if (id === 'custom' && !String(aiById('aiImageCustomBaseUrl')?.value || '').trim()) { text = t('ai.image_service_custom_base_url_missing'); kind = 'warning'; }
        }
        if (notice) {
            notice.hidden = text === '';
            notice.textContent = text;
            notice.classList.toggle('info-banner--warning', kind === 'warning');
        }
        aiRenderImagePrice();
    }

    function aiPopulateImageService(settings) {
        var image = (settings && settings.imageService) || {};
        var custom = image.custom || {};
        var provider = image.provider || 'inherit';
        var select = aiById('aiImageService');
        if (select && aiById('aiDrawThingsGroup')) {
            var option = select.querySelector('option[value="drawthings"]');
            if (settings.localProfile && !option) {
                select.add(new Option(t('ai.image_service_drawthings'), 'drawthings'), 1);
                aiById('aiDrawThingsModel').replaceChildren(...AI_IMG.services.drawthings.models.map(function(row) {
                    return new Option(row.label, row.id);
                }));
            } else if (!settings.localProfile && option) option.remove();
        }
        if (aiById('aiImageService')) aiById('aiImageService').value = provider;
        if (aiById('aiImageServiceModel')) aiById('aiImageServiceModel').value = image.model || (image.models || {})[provider] || '';
        if (aiById('aiImageCustomBaseUrl')) aiById('aiImageCustomBaseUrl').value = custom.baseUrl || '';
        if (aiById('aiImageCustomSizeMode')) aiById('aiImageCustomSizeMode').value = custom.sizeMode || 'size';
        if (aiById('aiImageCustomAuth')) aiById('aiImageCustomAuth').value = custom.authStyle || 'bearer';
        var params = custom.extraParams;
        if (aiById('aiImageCustomParams')) aiById('aiImageCustomParams').value = params && Object.keys(params).length ? JSON.stringify(params, null, 2) : '';
        aiImagePriceChanges = {};
        aiRenderImageService(true);
    }

    function aiCollectImageService() {
        var id = aiImageServiceId();
        var typedKey = aiTypedSecret('aiImageApiKey');
        var keys = {};
        if (typedKey && id !== 'inherit' && id !== 'drawthings') keys[id] = { apiKey: typedKey };
        return {
            imageService: {
                provider: id,
                model: id === 'drawthings' ? aiImageServiceModelValue(id) : String(aiById('aiImageServiceModel')?.value || '').trim(),
                custom: {
                    baseUrl: String(aiById('aiImageCustomBaseUrl')?.value || '').trim(),
                    sizeMode: aiById('aiImageCustomSizeMode')?.value || 'size',
                    authStyle: aiById('aiImageCustomAuth')?.value || 'bearer',
                    extraParams: String(aiById('aiImageCustomParams')?.value || '').trim()
                }
            },
            imageServices: keys
        };
    }

    function aiImageServiceChanged() {
        var id = aiImageServiceId();
        var remembered = ((currentAiSettings || {}).imageService || {}).models || {};
        var modelInput = aiById('aiImageServiceModel');
        if (modelInput) modelInput.value = remembered[id] || '';
        var keyInput = aiById('aiImageApiKey');
        if (keyInput) keyInput.value = '';
        aiRenderImageService(true);
        updateAiImageModelControl(currentAiSettings || {});
        var draft = Object.assign({}, currentAiSettings || {}, collectAiSettingsForm());
        draft.hasApiKey = !!(currentAiSettings && currentAiSettings.hasApiKey) || !!aiById('aiApiKey')?.value.trim();
        updateAiAvailability(draft);
    }

    function renderKieImagePicker(picker, selected) {
        aiLoadLiveImageModels('kie', false);
        var catalog = aiLiveImageModels.kie;
        var rows = catalog?.models.length ? catalog.models : AI_IMAGE_MODEL_OPTIONS.kie.map(function(option) {
            var vendor = option.value.startsWith('nano-banana') ? 'Google' : option.value.startsWith('gpt-image') ? 'OpenAI' : 'ByteDance';
            var preset = AI_IMG.services.kie.models.find(function(item) { return item.id === option.value; });
            return { id: option.value, textLabel: preset?.textModel || option.label, editLabel: preset?.editModel || option.label, maxReferences: preset?.maxReferences || 0, vendor: vendor };
        });
        var count = (typeof aiImageReferences === 'undefined' ? 0 : aiImageReferences.length) + aiStyles.refs();
        var labelKey = count ? 'editLabel' : 'textLabel';
        rows = rows.filter(function(row) {
            return row[labelKey] && (!count || (count >= (row.minReferences || 1) && count <= row.maxReferences));
        });
        var filter = aiById('aiImageVendor');
        var vendors = Array.from(new Set(rows.map(function(row) { return row.vendor; }))).sort();
        var value = filter.value || 'main';
        filter.replaceChildren(new Option(t('ai.important_vendors_only'), 'main'), new Option(t('filter.all'), 'all'));
        vendors.forEach(function(vendor) { filter.add(new Option(vendor, vendor)); });
        filter.value = vendors.includes(value) || value === 'all' ? value : 'main';
        picker.replaceChildren();
        var visible = 0;
        vendors.forEach(function(vendor) {
            if (filter.value === 'main' && !AI_IMPORTANT_VENDORS.includes(vendor.toLowerCase())) return;
            if (filter.value !== 'main' && filter.value !== 'all' && filter.value !== vendor) return;
            var group = document.createElement('optgroup');
            group.label = vendor;
            rows.filter(function(row) { return row.vendor === vendor; }).forEach(function(row) {
                group.append(new Option(row[labelKey], row.id));
                visible++;
            });
            picker.append(group);
        });
        // Browsing another provider must not replace the chosen model on refresh or save.
        if (!Array.from(picker.options).some(function(option) { return option.value === selected; })) {
            var current = rows.find(function(row) { return row.id === selected; });
            if (current) {
                var pinned = new Option(current[labelKey], selected);
                pinned.hidden = true;
                picker.prepend(pinned);
            } else {
                selected = '';
                var placeholder = new Option(t('ai.choose_image_model'), '');
                placeholder.disabled = true;
                picker.prepend(placeholder);
            }
        }
        picker.value = selected;
        var generate = aiById('aiGenerateImageButton');
        if (generate) generate.disabled = !selected || !dashboardAiImageUsable || !!aiImageBusy;
        var busy = !!aiLiveImageLoading.kie;
        var refresh = aiById('aiRefreshImageCatalog');
        if (refresh) { refresh.disabled = busy; refresh.setAttribute('aria-busy', String(busy)); }
        var status = '';
        if (busy) status = t('ai.models_loading');
        else if (catalog?.fetchedAt) status = t(catalog.cached ? 'ai.kie_models_cached' : 'ai.kie_models_updated', {
            visible: visible, count: rows.length, date: new Date(catalog.fetchedAt * 1000).toLocaleString(document.documentElement.lang || undefined)
        });
        aiById('aiImageCatalogHint').textContent = [t(count ? 'ai.kie_editing_models' : 'ai.kie_add_reference'), status].filter(Boolean).join(' ')
            + (catalog?.failed || catalog?.refreshError ? '\n' + t('ai.models_failed') : '');
    }

    aiById('aiImageVendor')?.addEventListener('change', function() { updateAiImageModelControl(currentAiSettings); });
    aiById('aiRefreshImageCatalog')?.addEventListener('click', function() {
        aiLoadLiveImageModels('kie', true);
        updateAiImageModelControl(currentAiSettings);
    });

    function updateAiImageModelControl(settings) {
        settings = settings || currentAiSettings || {};
        var providerKey = currentAiProviderKey(settings);
        var input = document.getElementById('aiImageModel');
        var picker = document.getElementById('aiImageModelPicker');
        if (!input) return;
        var serviceId = aiImageServiceId(settings);
        var useKie = serviceId === 'kie' || (serviceId === 'inherit' && providerKey === 'kie');
        if (picker) picker.required = useKie;
        if (aiById('aiImageVendorGroup')) {
            aiById('aiImageVendorGroup').hidden = !useKie;
            aiById('aiImageCatalogTools').hidden = !useKie;
        }
        if (useKie && picker) {
            var chosen = normalizeKieImageModel(serviceId === 'kie' ? aiImageServiceModelValue('kie') : input.value || settings.imageModel);
            if (serviceId === 'inherit') input.value = chosen;
            renderKieImagePicker(picker, chosen);
            updateAiImageScaleOptions();
            return;
        }
        if (serviceId !== 'inherit') {
            // An own image service: the picker lists its models and keeps the model of the settings form in step.
            if (picker) {
                var current = aiImageServiceModelValue(serviceId);
                var suggestions = aiImageServiceSuggestions().slice();
                if (current && suggestions.indexOf(current) === -1) suggestions.unshift(current);
                var labels = {};
                var entry = AI_IMG.services[serviceId] || {};
                (entry.models || []).forEach(function(model) { labels[model.id] = model.label; });
                (AI_IMAGE_MODEL_OPTIONS[serviceId] || []).forEach(function(option) { labels[option.value] = option.label; });
                picker.innerHTML = suggestions.map(function(value) {
                    return '<option value="' + escapeHtml(value) + '">' + escapeHtml(labels[value] || value) + '</option>';
                }).join('');
                picker.value = current;
            }
            updateAiImageScaleOptions();
            return;
        }
        var options = AI_IMAGE_MODEL_OPTIONS[providerKey] || AI_IMAGE_MODEL_OPTIONS['openai-compatible'];
        var selected = providerKey === 'openrouter'
            ? normalizeOpenRouterImageModel(settings.imageModel || input.value || '')
            : normalizeOpenAiImageModel(settings.imageModel || input.value || '');
        if (picker) {
            picker.innerHTML = options.map(function(option) {
                return '<option value="' + escapeHtml(option.value) + '">' + escapeHtml(option.label) + '</option>';
            }).join('');
            if (!options.some(function(option) { return option.value === selected; })) {
                selected = options[0] ? options[0].value : '';
            }
            picker.value = selected;
        }
        input.value = selected;
        updateAiImageScaleOptions();
    }

    function aiImageResolutionSteps() {
        var model = aiById('aiImageModelPicker')?.value || aiById('aiImageModel')?.value || '';
        var service = aiImageServiceId();
        if (service === 'drawthings') {
            var steps = aiImageModelInfo(service, model)?.resolutions || [];
            return steps.map(step => step === '0.5K' ? 'preview' : step);
        }
        if (service === 'kie' || (service === 'inherit' && currentAiProviderKey() === 'kie')) {
            var row = aiLiveImageModels.kie?.models.find(function(item) { return item.id === model; });
            if (row) return (aiImageReferences?.length || aiStyles.refs() ? row.editResolutions : row.resolutions) || [];
            return aiImageModelInfo('kie', model)?.resolutions || [];
        }
        var info = service === 'inherit' ? null : aiImageModelInfo(service, model);
        var supports4K = info ? (info.resolutions || []).includes('4K') : !/(^|\/)gpt-5\.4-image-2(?:$|-)|^gpt-image-2(?:$|-)/i.test(model);
        return supports4K ? ['1K', '2K', '3K', '4K'] : ['1K', '2K'];
    }

    function updateAiImageScaleOptions() {
        var scale = aiById('aiImageScale');
        if (!scale) return;
        var current = Number(scale.value) || 2048;
        var steps = aiImageResolutionSteps();
        if (steps.includes('preview') && !scale.querySelector('option[value="512"]')) current = 512;
        var values = { preview: 512, '1K': 1024, '2K': 2048, '3K': 3072, '4K': 3840 };
        var options = Object.keys(values).filter(function(step) { return steps.includes(step); });
        scale.replaceChildren(...options.map(function(step) { return new Option(step === 'preview' ? t('ai.drawthings_preview') + ' (512)' : step, values[step]); }));
        scale.closest('.form-group').hidden = !options.length;
        var lower = options.filter(function(step) { return values[step] <= current; });
        if (options.length) scale.value = String(values[lower.pop() || options[0]]);
        if (typeof updateAiImageRatioIcon === 'function') updateAiImageRatioIcon();
    }

    function updateAiAvailability(settings) {
        settings = settings || currentAiSettings || {};
        updateDashboardAiPanel(settings);
        if (!AI_FEATURES_ENABLED) return;
        updateAiImageModelControl(settings);
        // Refresh the size note so the estimated per-image cost reflects the
        // current pricing once settings have loaded.
        if (typeof updateAiImageRatioIcon === 'function') updateAiImageRatioIcon();
        var configured = aiProviderIsConfigured(settings);
        var enabled = !!settings.enabled;
        var usable = configured && enabled;
        var assistantUsable = usable && aiFeatureEnabled(settings, 'backendAssistant');
        var textUsable = usable && aiFeatureEnabled(settings, 'seoTextGeneration');
        var imageUsable = usable && aiFeatureEnabled(settings, 'imageGeneration') && aiImageServiceUsable(settings);
        dashboardAiImageUsable = imageUsable;
        dashboardAiTextUsable = textUsable;
        if (typeof syncAiImageHints === 'function') syncAiImageHints();
        var status = document.getElementById('aiProviderStatus');
        if (status) {
            var connections = aiById('aiConnections');
            var inactive = connections && aiEditingInactive(settings);
            status.hidden = !!(inactive && usable);
            status.className = 'ai-status-box ' + (usable ? 'ai-status-box--ok' : 'ai-status-box--warning');
            status.textContent = usable
                ? t('ai.configured_status')
                : (configured ? t('ai.disabled_status') : t('ai.not_configured_text'));
            if (connections && !settings.localProfile && !configured) status.textContent = t('ai.api_needed');
            if (inactive && usable && aiById('aiSwitchProfile').disabled) {
                status.hidden = false;
                status.textContent = t('ai.save_first');
            }
        }

        var banner = document.getElementById('aiUnavailableBanner');
        if (banner) banner.hidden = usable;

        document.querySelectorAll('#aiChatForm textarea, #aiChatForm button').forEach(function(el) {
            el.disabled = !assistantUsable;
        });
        document.querySelectorAll('#aiTextForm textarea, #aiTextForm input, #aiTextForm button').forEach(function(el) {
            el.disabled = !textUsable;
        });
        document.querySelectorAll('#aiImageForm textarea, #aiImageForm select, #aiImageForm input, #aiImageForm button').forEach(function(el) {
            el.disabled = !imageUsable || (el.id === 'aiRefreshImageCatalog' && !!aiLiveImageLoading.kie);
        });

        updateAiFilenameButton();
        var drawThings = aiImageServiceId(settings) === 'drawthings';
        var reference = aiById('aiImageReference');
        if (reference) {
            if (reference.dataset.localService !== String(drawThings) && aiImageReferences?.length) {
                // A reference selected for the local service must not follow a service switch.
                aiImageReferences = [];
                updateAiImageReferences();
            }
            reference.dataset.localService = String(drawThings);
            aiMask?.setSource();
        }
        ['aiImageQuality', 'aiImageModeration'].forEach(function(id) {
            var group = aiById(id)?.closest('.form-group');
            if (group) group.hidden = drawThings;
        });
        var imageModel = String(document.getElementById('aiImageModelPicker')?.value ?? settings.imageModel ?? '').trim();
        var imageModelMissing = imageUsable && !imageModel;
        var imageModelNote = document.getElementById('aiImageModelNote');
        var imageButton = document.getElementById('aiGenerateImageButton');
        if (imageButton) {
            imageButton.disabled = !imageUsable || imageModelMissing || !!aiImageBusy || !!aiMask?.needsSelection();
        }
        if (imageModelNote) {
            var imageUnavailable = usable && aiFeatureEnabled(settings, 'imageGeneration') ? aiImageUnavailableMessage(settings) : '';
            if (imageUnavailable) {
                imageModelNote.textContent = imageUnavailable;
                imageModelNote.hidden = false;
            } else {
                imageModelNote.textContent = imageModelMissing && aiById('aiImageModelPicker')?.required ? t('ai.choose_image_model') : aiUsesOpenRouter(settings) && aiImageServiceId(settings) === 'inherit'
                    ? t('ai.image_openrouter_note') : t('ai.image_model_missing_note');
                imageModelNote.hidden = !imageUsable || (!imageModelMissing && !(aiUsesOpenRouter(settings) && aiImageServiceId(settings) === 'inherit'));
            }
        }

        document.querySelectorAll('#aiFeatureAssistant, #aiFeatureSeo, #aiFeatureImages').forEach(function(el) {
            el.disabled = !configured;
        });
        refreshSeoAiButtons();
    }

    async function loadAiSettings(profile) {
        if (!AI_FEATURES_ENABLED) return;
        var form = aiById('aiSettingsForm');
        if (!profile && form?.getAttribute('aria-busy') === 'true' && currentTab === 'settings') return;
        var request = ++aiSettingsRequest;
        var connections = aiById('aiConnections');
        if (connections) {
            form.inert = true;
            form.setAttribute('aria-busy', 'true');
            connections.inert = true;
        }
        try {
            var url = 'api.php?action=load-ai-settings' + (profile ? '&editProfile=' + encodeURIComponent(profile) : '');
            var response = await fetch(url, { cache: 'no-store' });
            var result = await response.json();
            if (request !== aiSettingsRequest) return;
            if (!result.success) throw new Error(result.message || t('toast.error'));
            var settings = result.data.settings || {};
            if (currentAiSettings?.localProfile !== settings.localProfile) aiResetConnectionLists();
            currentAiSettings = settings;
            if (form) delete form.dataset.edited;
            if (aiById('aiSettingsResult')) setSettingsResult(aiById('aiSettingsResult'));
            populateAiSettings(settings);
            updateAiUsage(result.data.usage);
            if (currentTab === 'settings' && settings.localProfile) aiDiscoverLocal();
        } catch (error) {
            if (request !== aiSettingsRequest) return;
            if (currentAiSettings) aiRenderConnection(currentAiSettings);
            showToast(error.message, 'error');
        } finally {
            if (connections && request === aiSettingsRequest) {
                form.inert = false;
                form.removeAttribute('aria-busy');
                connections.inert = false;
            }
        }
    }

    function populateAiSettings(settings) {
        settings = settings || {};
        aiStyles.load(settings.imageStyles);
        var provider = settings.provider || 'openai-compatible';
        var providerCredentials = aiProviderCredentials(settings, provider);
        if (!aiEditingInactive(settings)) aiRuntimeSettings = settings;
        var fields = {
            aiEnabled: !!settings.enabled,
            aiAllowLocalProvider: !!settings.allowLocalProvider,
            aiAssistantForceEnglish: !!settings.assistantForceEnglish,
            aiAssistantSurfaceVisualEditor: !settings.assistantSurfaces || settings.assistantSurfaces.visualEditor !== false,
            aiAssistantSurfaceDashboard: !settings.assistantSurfaces || settings.assistantSurfaces.dashboard !== false,
            aiFeatureAssistant: !!(settings.features && settings.features.backendAssistant),
            aiFeatureSeo: !!(settings.features && settings.features.seoTextGeneration),
            aiFeatureImages: !!(settings.features && settings.features.imageGeneration)
        };
        Object.keys(fields).forEach(function(id) {
            var el = document.getElementById(id);
            if (el) el.checked = fields[id];
        });
        var values = {
            aiProvider: provider,
            aiBaseUrl: Object.prototype.hasOwnProperty.call(providerCredentials, 'baseUrl') ? (providerCredentials.baseUrl || '') : (settings.baseUrl || ''),
            aiOrganization: Object.prototype.hasOwnProperty.call(providerCredentials, 'organization') ? (providerCredentials.organization || '') : (settings.organization || ''),
            aiImageModel: Object.prototype.hasOwnProperty.call(settings, 'imageModel') ? (settings.imageModel || '') : 'gpt-image-2',
            aiMonthlyBudget: settings.limits?.monthlyBudgetCents ?? 1000,
            aiDailyRequests: settings.limits?.dailyRequests ?? 300,
            aiDailyTextRequests: settings.limits?.dailyTextRequests ?? 250,
            aiDailyImageRequests: settings.limits?.dailyImageRequests ?? 10,
            aiMaxInputTokens: settings.limits?.maxInputTokens ?? 64000,
            aiMaxOutputTokens: settings.limits?.maxOutputTokens ?? 16000,
            aiRequestTimeout: settings.limits?.requestTimeoutSeconds ?? 300,
            aiDrawThingsMinutes: settings.limits?.drawThingsMinutes ?? 45,
            aiImagePrice: settings.pricing?.imageCentsPerRequest ?? 5,
            aiFxRate: settings.pricing?.usdPerEur > 0 ? settings.pricing.usdPerEur : ''
        };
        Object.keys(values).forEach(function(id) {
            var el = document.getElementById(id);
            if (el) el.value = values[id];
        });
        if (settings.newLocalConnection) aiById('aiBaseUrl').value = '';
        aiRenderConnection(settings);
        updateAiImageModelControl(settings);
        aiPopulateImageService(settings);
        updateAiImageModelControl(settings);
        populateAgentSettings(settings);
        // Models and reasoning levels come from the saved settings of the active provider; presets fill what is empty.
        aiProviderDrafts = {};
        aiPriceChanges = {};
        aiLastProvider = provider;
        var defaults = aiProviderModelDefaults(provider, values.aiBaseUrl);
        var reasoning = settings.reasoning || {};
        aiReasoning = { chat: reasoning.chat || 'recommended', text: reasoning.text || 'recommended' };
        var chatModel = Object.prototype.hasOwnProperty.call(settings, 'chatModel') ? (settings.chatModel || '') : defaults.chat;
        var textModel = Object.prototype.hasOwnProperty.call(settings, 'textModel') ? (settings.textModel || chatModel) : defaults.text;
        aiById('aiChatModel').value = chatModel;
        aiById('aiTextModel').value = textModel;
        aiLegacy = { provider: provider, chat: aiReasoning.chat === 'legacy' ? chatModel.toLowerCase() : '', text: aiReasoning.text === 'legacy' ? textModel.toLowerCase() : '' };
        aiUpdateOrganizationVisibility(provider);
        updateAiApiKeyHint(provider);
        updateAiModelPlaceholders(provider);
        updateAiAvailability(settings);
        if (!aiEditingInactive(settings)) aiSyncDashboardCopilot(settings);
    }

    function updateAiApiKeyHint(provider) {
        var credentials = aiProviderCredentials(currentAiSettings || {}, provider || document.getElementById('aiProvider')?.value || 'openai-compatible');
        aiSetSecretField('aiApiKey', 'aiRemoveApiKey', 'aiApiKeyHint', !!credentials.hasApiKey);
    }

    // The organization header only goes to providers that take it.
    function aiUpdateOrganizationVisibility(provider) {
        var group = document.getElementById('aiOrganizationGroup');
        if (group) group.hidden = provider === 'anthropic' || provider === 'kie' || !!currentAiSettings?.localProfile || aiIsLocalProviderUrl(aiCurrentBaseUrl());
    }

    function applyAiDefaultsForNewApiKey() {
        var keyInput = document.getElementById('aiApiKey');
        if (!keyInput || !aiTypedSecret('aiApiKey')) return;
        var provider = document.getElementById('aiProvider')?.value || (currentAiSettings && currentAiSettings.provider) || 'openai-compatible';
        var credentials = aiProviderCredentials(currentAiSettings || {}, provider);
        if ((currentAiSettings && currentAiSettings.hasApiKey) || credentials.hasApiKey) return;
        [
            'aiEnabled',
            'aiAssistantSurfaceVisualEditor',
            'aiAssistantSurfaceDashboard',
            'aiFeatureAssistant',
            'aiFeatureSeo',
            'aiFeatureImages'
        ].forEach(function(id) {
            var el = document.getElementById(id);
            if (el) el.checked = true;
        });
    }

    function collectAiSettingsForm() {
        applyAiDefaultsForNewApiKey();
        var provider = document.getElementById('aiProvider').value;
        var imagePicker = document.getElementById('aiImageModelPicker');
        if (imagePicker?.value && aiImageServiceId() === 'inherit') {
            document.getElementById('aiImageModel').value = imagePicker.value;
        }
        var imagePart = aiCollectImageService();
        var agentPart = collectAgentSettings();
        return {
            localProfile: !!currentAiSettings?.localProfile,
            enabled: document.getElementById('aiEnabled').checked,
            provider: provider,
            baseUrl: document.getElementById('aiBaseUrl').value.trim(),
            apiKey: aiTypedSecret('aiApiKey'),
            organization: document.getElementById('aiOrganization').value.trim(),
            allowLocalProvider: document.getElementById('aiAllowLocalProvider').checked,
            assistantForceEnglish: document.getElementById('aiAssistantForceEnglish').checked,
            assistantSurfaces: {
                visualEditor: document.getElementById('aiAssistantSurfaceVisualEditor').checked,
                dashboard: document.getElementById('aiAssistantSurfaceDashboard').checked
            },
            chatModel: document.getElementById('aiChatModel').value.trim(),
            textModel: document.getElementById('aiTextModel').value.trim(),
            reasoning: { chat: aiReasoning.chat, text: aiReasoning.text },
            imageModel: document.getElementById('aiImageModel').value.trim(),
            imageStyles: aiStyles.draft(),
            imageService: imagePart.imageService,
            imageServices: imagePart.imageServices,
            features: {
                backendAssistant: document.getElementById('aiFeatureAssistant').checked,
                seoTextGeneration: document.getElementById('aiFeatureSeo').checked,
                imageGeneration: document.getElementById('aiFeatureImages').checked
            },
            limits: {
                monthlyBudgetCents: parseInt(document.getElementById('aiMonthlyBudget').value || '0', 10),
                dailyRequests: parseInt(document.getElementById('aiDailyRequests').value || '0', 10),
                dailyTextRequests: parseInt(document.getElementById('aiDailyTextRequests').value || '0', 10),
                dailyImageRequests: parseInt(document.getElementById('aiDailyImageRequests').value || '0', 10),
                maxInputTokens: parseInt(document.getElementById('aiMaxInputTokens').value || '0', 10),
                maxOutputTokens: parseInt(document.getElementById('aiMaxOutputTokens').value || '0', 10),
                requestTimeoutSeconds: parseInt(document.getElementById('aiRequestTimeout').value || '0', 10),
                drawThingsMinutes: parseInt(aiById('aiDrawThingsMinutes')?.value || '45', 10)
            },
            pricing: {
                models: aiCollectPriceChanges(),
                imageModels: aiCollectImagePriceChanges(),
                usdPerEur: parseFloat(document.getElementById('aiFxRate').value || '0') || 0,
                imageCentsPerRequest: parseInt(document.getElementById('aiImagePrice').value || '0', 10)
            },
            agent: agentPart.agent,
            research: agentPart.research,
            stock: agentPart.stock
        };
    }

    // ---- AI agent section ----------------------------------------------------------------------------------
    var agentRightIds = ['publish', 'stockImages', 'uploadImages', 'generateImages', 'research', 'structural', 'createPages', 'createNews', 'createEvents', 'editSharedContent'];

    function agentInt(id, fallback) {
        var value = parseInt(document.getElementById(id)?.value || '', 10);
        return Number.isFinite(value) ? value : fallback;
    }

    function collectAgentSettings() {
        var roles = {};
        agentRightIds.forEach(function(right) {
            var el = document.getElementById('aiAgentRight_' + right);
            if (el) roles[right] = el.checked;
        });
        return {
            agent: {
                enabled: !!document.getElementById('aiAgentEnabled')?.checked,
                classicMode: document.getElementById('aiAgentClassicMode') ? !!document.getElementById('aiAgentClassicMode').checked : true,
                limits: {
                    runsPerHour: agentInt('aiAgentRunsPerHour', 10),
                    maxTurns: agentInt('aiAgentMaxTurns', 14),
                    maxToolCalls: agentInt('aiAgentMaxToolCalls', 40),
                    maxCostCentsPerRun: agentInt('aiAgentMaxCost', 100),
                    maxRuntimeSeconds: agentInt('aiAgentMaxRuntime', 15) * 60,
                    uploadsPer10Minutes: agentInt('aiAgentUploads', 10)
                },
                roles: { editor: roles },
                mediaFolder: (document.getElementById('aiAgentMediaFolder')?.value || '').trim() || 'agent',
                creditInNews: !!document.getElementById('aiAgentCreditInNews')?.checked,
                sourcesInNews: !!document.getElementById('aiAgentSourcesInNews')?.checked
            },
            research: {
                braveApiKey: aiTypedSecret('aiBraveApiKey'),
                allowDomains: document.getElementById('aiAgentAllowDomains')?.value || '',
                denyDomains: document.getElementById('aiAgentDenyDomains')?.value || '',
                respectRobots: !!document.getElementById('aiAgentRespectRobots')?.checked
            },
            stock: {
                pexelsApiKey: aiTypedSecret('aiPexelsApiKey')
            }
        };
    }

    function populateAgentSettings(settings) {
        var agent = settings.agent || {};
        var limits = agent.limits || {};
        var editor = (agent.roles && agent.roles.editor) || {};
        var research = settings.research || {};
        var stock = settings.stock || {};
        var checks = {
            aiAgentEnabled: !!agent.enabled,
            aiAgentClassicMode: agent.classicMode !== false,
            aiAgentCreditInNews: agent.creditInNews !== false,
            aiAgentSourcesInNews: agent.sourcesInNews !== false,
            aiAgentRespectRobots: research.respectRobots !== false
        };
        Object.keys(checks).forEach(function(id) {
            var el = document.getElementById(id);
            if (el) el.checked = checks[id];
        });
        agentRightIds.forEach(function(right) {
            var el = document.getElementById('aiAgentRight_' + right);
            if (el) el.checked = editor[right] === true;
        });
        var values = {
            aiAgentRunsPerHour: limits.runsPerHour ?? 10,
            aiAgentMaxTurns: limits.maxTurns ?? 14,
            aiAgentMaxToolCalls: limits.maxToolCalls ?? 40,
            aiAgentMaxCost: limits.maxCostCentsPerRun ?? 100,
            aiAgentMaxRuntime: Math.max(1, Math.round((limits.maxRuntimeSeconds ?? 900) / 60)),
            aiAgentUploads: limits.uploadsPer10Minutes ?? 10,
            aiAgentMediaFolder: agent.mediaFolder || 'agent',
            aiAgentAllowDomains: (research.allowDomains || []).join('\n'),
            aiAgentDenyDomains: (research.denyDomains || []).join('\n'),
            // Keys are never sent back: the fields stay empty and the hints say whether a key is saved.
            aiBraveApiKey: '',
            aiPexelsApiKey: ''
        };
        Object.keys(values).forEach(function(id) {
            var el = document.getElementById(id);
            if (el) el.value = values[id];
        });
        aiSetSecretField('aiBraveApiKey', 'aiRemoveBraveApiKey', 'aiBraveApiKeyHint', !!research.hasBraveApiKey);
        aiSetSecretField('aiPexelsApiKey', 'aiRemovePexelsApiKey', 'aiPexelsApiKeyHint', !!stock.hasPexelsApiKey);
        renderAgentStatus(settings);
    }

    function kieToolStatusText(status) {
        const labels = {
            ready: 'ai.agent_model_supports_tools', chat_only: 'ai.agent_status_chat_only',
            no_tools: 'ai.agent_status_no_tools', unverified: 'ai.agent_status_unverified'
        };
        return t(labels[status] || labels.unverified);
    }

    function renderAgentStatus(settings) {
        var box = document.getElementById('aiAgentStatus');
        if (!box) return;
        var status = settings.agentStatus;
        if (!status) {
            // The dashboard overview carries the settings without the status; keep what
            // the full AI settings showed instead of blanking the box until they return
            if (!box.textContent) box.hidden = true;
            return;
        }
        var messages = [];
        if (!(settings.agent && settings.agent.enabled)) {
            messages.push(t('ai.agent_status_off'));
        } else if (!settings.enabled || !settings.providerConfigured) {
            messages.push(t('ai.agent_status_ai_off'));
        } else if (status.toolStatus === 'chat_only' || status.toolStatus === 'unverified') {
            messages.push(kieToolStatusText(status.toolStatus));
        } else if (!status.toolCalling) {
            messages.push(t('ai.agent_status_no_tools'));
        } else {
            messages.push(t('ai.agent_status_ready'));
        }
        if (!status.gd) messages.push(t('ai.agent_status_no_gd'));
        else if (!status.webp) messages.push(t('ai.agent_status_no_webp'));
        if (settings.agent && settings.agent.enabled && status.limits && (status.limits.maxInputTokens < 60000 || (status.limits.dailyRequests > 0 && status.limits.dailyRequests < 200))) {
            messages.push(t('ai.agent_status_limits', { requests: status.limits.dailyRequests, tokens: status.limits.maxInputTokens }));
        }
        box.textContent = messages.join(' ');
        box.hidden = false;
    }

    // Preview only the chat model being edited. Saving the settings activates it for the agent.
    async function previewKieToolStatus() {
        var box = aiById('aiAgentStatus');
        var model = aiById('aiChatModel').value.trim();
        if (!box || !currentAiSettings) return;
        if (aiCurrentProvider() !== 'kie' || (currentAiSettings.provider === 'kie' && currentAiSettings.chatModel === model)) {
            renderAgentStatus(currentAiSettings);
            return;
        }
        box.hidden = false;
        box.textContent = t('ai.agent_checking_model');
        var data = new FormData();
        data.append('action', 'ai-kie-model-tools');
        aiTargetConnection(data);
        data.append('csrf_token', CSRF_TOKEN);
        data.append('model', model);
        var status = 'unverified';
        try {
            var response = await fetch('api.php', {method: 'POST', body: data});
            var result = await response.json();
            if (result.success) status = result.data.status;
        } catch (error) { /* Show the unverified state. */ }
        if (aiCurrentProvider() === 'kie' && aiById('aiChatModel').value.trim() === model &&
            !(currentAiSettings.provider === 'kie' && currentAiSettings.chatModel === model)) {
            box.textContent = kieToolStatusText(status);
        }
    }

    aiById('aiChatModel')?.addEventListener('change', previewKieToolStatus);

    // What the agent needs to work (model turns carry the page content and tool results).
    var AI_AGENT_RECOMMENDED_LIMITS = { aiMaxInputTokens: 64000, aiMaxOutputTokens: 16000, aiDailyRequests: 300, aiDailyTextRequests: 250 };

    function raiseAgentLimits() {
        var raised = false;
        Object.keys(AI_AGENT_RECOMMENDED_LIMITS).forEach(function(id) {
            var el = document.getElementById(id);
            if (el && (parseInt(el.value || '0', 10) || 0) < AI_AGENT_RECOMMENDED_LIMITS[id]) {
                el.value = AI_AGENT_RECOMMENDED_LIMITS[id];
                raised = true;
            }
        });
        return raised;
    }

    document.getElementById('aiAgentRecommendedLimits')?.addEventListener('click', function() {
        showToast(t(raiseAgentLimits() ? 'ai.agent_limits_raised' : 'ai.agent_limits_fine'), 'info');
    });
    document.getElementById('aiAgentEnabled')?.addEventListener('change', function() {
        if (this.checked && raiseAgentLimits()) showToast(t('ai.agent_limits_raised'), 'info');
    });

    // After a save that adds a key or puts a powerful chat model in place, offer the agent while it is off.
    // A key that was just added always gets the question; a changed model only once per model.
    function maybeOfferAiAgent(previous, saved) {
        if (!saved || !saved.enabled || !saved.hasApiKey || (saved.agent && saved.agent.enabled)) return;
        if (!saved.agentStatus || !saved.agentStatus.toolCalling) return;
        var caps = aiModelCaps(saved.provider, saved.baseUrl, saved.chatModel);
        if (!caps || caps.tier !== 'power') return;
        var before = previous && previous.providerCredentials && previous.providerCredentials[saved.provider];
        var keyAdded = !before || !before.hasApiKey;
        var modelChanged = !previous || previous.provider !== saved.provider || previous.chatModel !== saved.chatModel;
        if (!keyAdded && !modelChanged) return;
        var memo = 'nbAgentOffer:' + saved.provider + '|' + String(saved.chatModel).toLowerCase();
        try {
            if (!keyAdded && localStorage.getItem(memo)) return;
            localStorage.setItem(memo, '1');
        } catch (e) { /* without storage the question may come again */ }
        showModal(t('ai.agent_offer_title'), t('ai.agent_offer_text', { model: caps.label }), function() {
            closeModal();
            var toggle = document.getElementById('aiAgentEnabled');
            if (!toggle) return;
            toggle.checked = true;
            raiseAgentLimits();
            saveAiSettingsForm();
        }, { confirmText: t('ai.agent_offer_confirm'), confirmClass: 'btn btn-primary' });
    }

    // The assistant button (bottom right) belongs to the page only when the assistant is usable. The page loads its script
    // and styles only then, so after the first key is saved they are loaded here, and the button goes away when it stops being usable.
    var aiCopilotLoading = false;
    function aiSyncDashboardCopilot(settings) {
        if (!AI_FEATURES_ENABLED || !settings) return;
        var available = !!settings.enabled && !!settings.providerConfigured && !!(settings.features && settings.features.backendAssistant)
            && !(settings.assistantSurfaces && settings.assistantSurfaces.dashboard === false)
            && (!settings.agent?.enabled || settings.agent.classicMode !== false || !!window.NB_AI_AGENT?.available);
        window.NB_AI_COPILOT_AVAILABLE = available;
        var root = document.querySelector('.nb-copilot');
        if (root) {
            root.hidden = !available;
            if (!available && window.NibblyAiCopilot) window.NibblyAiCopilot.close();
            return;
        }
        if (!available || window.NibblyAiCopilot || aiCopilotLoading) return;
        aiCopilotLoading = true;
        var style = document.createElement('link');
        style.rel = 'stylesheet';
        style.href = '../css/ai-copilot.css?v=<?php echo @filemtime(__DIR__ . '/../../../css/ai-copilot.css') ?: time(); ?>';
        document.head.appendChild(style);
        var script = document.createElement('script');
        script.src = '../js/ai-copilot.js?v=<?php echo @filemtime(__DIR__ . '/../../../js/ai-copilot.js') ?: time(); ?>';
        script.onerror = function() { aiCopilotLoading = false; };
        document.body.appendChild(script);
    }

    document.getElementById('aiAgentClearCache')?.addEventListener('click', async function() {
        var button = this;
        button.disabled = true;
        try {
            var formData = new FormData();
            formData.append('action', 'ai-agent-clear-cache');
            formData.append('csrf_token', CSRF_TOKEN);
            var response = await fetch('api.php', { method: 'POST', body: formData });
            var result = await response.json();
            if (!result.success) throw new Error(result.message);
            showToast(t('ai.agent_cache_cleared', { count: result.data.removed }), 'success');
        } catch (error) {
            showToast(error.message, 'error');
        } finally {
            button.disabled = false;
        }
    });

    document.getElementById('aiProvider')?.addEventListener('change', function() {
        // The models and levels typed for the provider left behind are kept for this visit; the typed key is dropped.
        aiStashProviderModels(aiLastProvider);
        aiLastProvider = this.value;
        var baseUrl = document.getElementById('aiBaseUrl');
        var credentials = aiProviderCredentials(currentAiSettings || {}, this.value);
        if (baseUrl) baseUrl.value = credentials.baseUrl || '';
        var organization = document.getElementById('aiOrganization');
        if (organization) organization.value = credentials.organization || '';
        aiUpdateOrganizationVisibility(this.value);
        updateAiApiKeyHint(this.value);
        if (this.value === 'kie' && aiImageServiceId() === 'inherit') {
            aiById('aiImageModel').value = currentAiSettings?.provider === 'kie' ? currentAiSettings.imageModel : AI_IMAGE_MODEL_OPTIONS.kie[0].value;
        }
        aiApplyProviderModels(this.value, baseUrl ? baseUrl.value : '');
        previewKieToolStatus();
        updateAiModelPlaceholders(this.value);
        updateAiImageModelControl({
            provider: this.value,
            baseUrl: baseUrl ? baseUrl.value : '',
            imageModel: document.getElementById('aiImageModel')?.value || ''
        });
        var draft = Object.assign({}, currentAiSettings || {}, collectAiSettingsForm());
        draft.hasApiKey = !!(currentAiSettings && currentAiSettings.hasApiKey) || !!document.getElementById('aiApiKey').value.trim();
        updateAiAvailability(draft);
    });

    document.getElementById('aiImageModelPicker')?.addEventListener('change', function() {
        if (aiMask && !aiMask.allowModel(this)) return;
        if (aiImageServiceId() === 'drawthings') updateAiImageReferences();
        var imageInput = document.getElementById('aiImageModel');
        if (aiImageServiceId() !== 'inherit') {
            var serviceModel = document.getElementById('aiImageServiceModel');
            if (serviceModel) { serviceModel.value = this.value; updateClearButton(serviceModel); }
            aiRenderImageService(false);
        } else if (imageInput) {
            imageInput.value = this.value;
            aiRenderImagePrice();
        }
        updateAiImageScaleOptions();
        var draft = Object.assign({}, currentAiSettings || {}, collectAiSettingsForm());
        draft.hasApiKey = !!(currentAiSettings && currentAiSettings.hasApiKey) || !!document.getElementById('aiApiKey').value.trim();
        updateAiAvailability(draft);
    });

    ['aiApiKey', 'aiBaseUrl', 'aiAllowLocalProvider', 'aiEnabled', 'aiAssistantForceEnglish', 'aiAssistantSurfaceVisualEditor', 'aiAssistantSurfaceDashboard', 'aiFeatureAssistant', 'aiFeatureSeo', 'aiFeatureImages', 'aiImageModel'].forEach(function(id) {
        document.addEventListener('input', function(e) {
            if (e.target && e.target.id === id) {
                if (id === 'aiApiKey') applyAiDefaultsForNewApiKey();
                var draft = Object.assign({}, currentAiSettings || {}, collectAiSettingsForm());
                draft.hasApiKey = !!(currentAiSettings && currentAiSettings.hasApiKey) || !!document.getElementById('aiApiKey').value.trim();
                updateAiAvailability(draft);
            }
        });
        document.addEventListener('change', function(e) {
            if (e.target && e.target.id === id) {
                if (id === 'aiApiKey') applyAiDefaultsForNewApiKey();
                var draft = Object.assign({}, currentAiSettings || {}, collectAiSettingsForm());
                draft.hasApiKey = !!(currentAiSettings && currentAiSettings.hasApiKey) || !!document.getElementById('aiApiKey').value.trim();
                updateAiAvailability(draft);
            }
        });
    });

    aiById('aiImageService')?.addEventListener('change', aiImageServiceChanged);
    aiById('aiDrawThingsModel')?.addEventListener('change', function() {
        if (aiImageServiceId() !== 'drawthings' || (aiMask && !aiMask.allowModel(this))) return;
        aiById('aiImageServiceModel').value = this.value;
        aiById('aiImageServiceModel').dispatchEvent(new Event('change', { bubbles: true }));
    });
    ['input', 'change'].forEach(function(type) {
        aiById('aiImageServiceModel')?.addEventListener(type, function() {
            aiRenderImageService(false);
            updateAiImageModelControl(currentAiSettings || {});
            var draft = Object.assign({}, currentAiSettings || {}, collectAiSettingsForm());
            draft.hasApiKey = !!(currentAiSettings && currentAiSettings.hasApiKey) || !!aiById('aiApiKey')?.value.trim();
            updateAiAvailability(draft);
        });
    });
    ['aiImageApiKey', 'aiImageCustomBaseUrl'].forEach(function(id) {
        aiById(id)?.addEventListener('input', function() {
            aiRenderImageService(false);
            var draft = Object.assign({}, currentAiSettings || {}, collectAiSettingsForm());
            draft.hasApiKey = !!(currentAiSettings && currentAiSettings.hasApiKey) || !!aiById('aiApiKey')?.value.trim();
            updateAiAvailability(draft);
        });
    });

    aiById('aiBaseUrl')?.addEventListener('change', function() {
        if (aiById('aiLocalServer')) aiById('aiLocalServer').value = aiDetectedServer()?.baseUrl || '';
        aiUpdateOrganizationVisibility(aiCurrentProvider());
        updateAiModelPlaceholders(aiCurrentProvider());
    });
    document.getElementById('aiBaseUrl')?.addEventListener('input', function() {
        aiRenderEffort('chat');
        aiRenderEffort('text');
        aiRenderPricing();
    });

    // Remove a stored key right away, after asking. Unsaved edits in the form stay as they are.
    document.querySelectorAll('[data-secret-target]').forEach(function(button) {
        button.addEventListener('click', function() {
            var kind = button.getAttribute('data-secret-target');
            var target = kind === 'provider' ? 'provider:' + aiCurrentProvider() : (kind === 'image' ? 'image:' + aiImageServiceId() : kind);
            showModal(t('ai.remove_key_title'), t('ai.remove_key_confirm'), async function() {
                closeModal();
                try {
                    var formData = new FormData();
                    formData.append('action', 'ai-clear-secret');
                    aiTargetConnection(formData);
                    formData.append('localProfile', currentAiSettings?.localProfile ? '1' : '0');
                    formData.append('target', target);
                    formData.append('csrf_token', CSRF_TOKEN);
                    var response = await fetch('api.php', { method: 'POST', body: formData });
                    var result = await response.json();
                    if (!result.success) throw new Error(result.message);
                    var fresh = result.data.settings || {};
                    currentAiSettings = Object.assign({}, currentAiSettings, {
                        hasApiKey: fresh.hasApiKey,
                        providerConfigured: fresh.providerConfigured,
                        providerCredentials: fresh.providerCredentials,
                        research: Object.assign({}, (currentAiSettings || {}).research, { hasBraveApiKey: !!(fresh.research && fresh.research.hasBraveApiKey) }),
                        stock: Object.assign({}, (currentAiSettings || {}).stock, { hasPexelsApiKey: !!(fresh.stock && fresh.stock.hasPexelsApiKey) }),
                        agentStatus: fresh.agentStatus,
                        imageServiceStatus: fresh.imageServiceStatus
                    });
                    if (!aiEditingInactive(currentAiSettings)) aiRuntimeSettings = currentAiSettings;
                    aiRenderConnection(currentAiSettings);
                    aiLiveModels = {};
                    aiLiveImageModels = {};
                    updateAiApiKeyHint(aiCurrentProvider());
                    aiRenderImageService(true);
                    aiSetSecretField('aiBraveApiKey', 'aiRemoveBraveApiKey', 'aiBraveApiKeyHint', !!currentAiSettings.research.hasBraveApiKey);
                    aiSetSecretField('aiPexelsApiKey', 'aiRemovePexelsApiKey', 'aiPexelsApiKeyHint', !!currentAiSettings.stock.hasPexelsApiKey);
                    renderAgentStatus(currentAiSettings);
                    if (!aiEditingInactive(currentAiSettings)) aiSyncDashboardCopilot(currentAiSettings);
                    updateAiAvailability(Object.assign({}, currentAiSettings, collectAiSettingsForm(), { hasApiKey: !!currentAiSettings.hasApiKey }));
                    if (result.data.usage) updateAiUsage(result.data.usage);
                    showToast(t('ai.key_removed'), 'success');
                } catch (error) {
                    showToast(error.message, 'error');
                }
            }, { confirmText: t('ai.remove_key_button'), confirmClass: 'btn btn-danger' });
        });
    });

    // The "thinking" bubble at the end of the chat while an answer is on its way; the caller removes it.
    function appendAiThinking() {
        var log = document.getElementById('aiChatLog');
        if (!log) return null;
        var item = document.createElement('div');
        item.className = 'ai-chat-message ai-chat-message--thinking';
        item.setAttribute('role', 'status');
        item.innerHTML = '<span class="nb-spinner" aria-hidden="true"></span><span>' + escapeHtml(t('ai.answering')) + '</span><span class="nb-thinking-dots" aria-hidden="true"><i></i><i></i><i></i></span>';
        log.appendChild(item);
        log.scrollTop = log.scrollHeight;
        return item;
    }

    function appendAiChat(role, text) {
        var log = document.getElementById('aiChatLog');
        if (!log) return;
        var item = document.createElement('div');
        item.className = 'ai-chat-message ai-chat-message--' + role;
        if (role === 'assistant') {
            item.innerHTML = window.renderSimpleMarkup(text);
        } else {
            item.textContent = text;
        }
        log.appendChild(item);
        log.scrollTop = log.scrollHeight;
    }

    window.renderSimpleMarkup = function(text) {
        var escaped = escapeHtml(String(text || ''));
        return escaped
            .replace(/\[([^\]\n]+)\]\((https?:\/\/[^)\s]+|mailto:[^)\s]+)\)/g, function(match, label, url) {
                var safeUrl = url.replace(/&amp;/g, '&');
                return '<a href="' + safeUrl + '" target="_blank" rel="noopener noreferrer">' + label + '</a>';
            })
            .replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
            .replace(/(^|[^*])\*([^*\\n]+)\*/g, '$1<em>$2</em>')
            .replace(/`([^`]+)`/g, '<code>$1</code>');
    };

    // Form definitions
    let formsAdminData = [];
    let currentFormEditorId = '';

    function defaultFormDefinition(id) {
        return {
            id: id || 'kontakt',
            label: t('forms.contact_default'),
            description: '',
            enabled: true,
            submit: {
                store: true,
                email: true,
                subject: '{form}: {name}',
                successText: t('forms.default_success')
            },
            fields: [
                { type: 'text', key: 'name', label: t('mails.name').replace(':', ''), placeholder: '', required: true, width: 6, options: [] },
                { type: 'email', key: 'email', label: t('mails.email').replace(':', ''), placeholder: '', required: true, width: 6, options: [] },
                { type: 'textarea', key: 'message', label: t('mails.message').replace(':', ''), placeholder: '', required: true, width: 12, options: [] }
            ]
        };
    }
