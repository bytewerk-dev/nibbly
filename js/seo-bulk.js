/* Bulk SEO: a durable review job, explicit generation and explicit per-file application. */
(() => {
    'use strict';
    const t = key => (window.NB_LANG || {})['seo_bulk.' + key] || key;
    const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const fields = ['title','description','ogTitle','ogDescription','answerSummary'];
    const isAdmin = (typeof USER_ROLE === 'undefined' || USER_ROLE === 'admin')
        && window.NB_IS_ADMIN !== false
        && (typeof IS_ADMIN === 'undefined' || !!IS_ADMIN);
    let state;
    async function api(action, params = {}) {
        const body = new URLSearchParams({action, csrf_token:window.NB_PAGE_TOOLS_HOST.csrf, ...params});
        const response = await fetch(window.NB_PAGE_TOOLS_HOST.api, {method:'POST',body});
        const result = await response.json();
        if (!result.success) throw new Error(result.message || t('error'));
        return result.data;
    }
    function button(action,label,disabled=false) { return `<button type="button" class="btn btn-secondary btn-sm" data-bulk="${action}" ${disabled?'disabled':''}>${esc(t(label))}</button>`; }
    function message(text) { if(state?.dialog.open) state.dialog.querySelector('[role=status]').textContent=text; }
    function shown() {
        const form=state.dialog.querySelector('form'); if(!form) return [];
        const values=new FormData(form), scope=values.get('scope');
        return state.catalog.filter(row=>(scope!=='filtered'||state.filtered?.includes(row.key)) && (scope==='all'||scope==='filtered'||row.kind===scope)
            && (!values.get('type')||row.type===values.get('type')) && (!values.get('lang')||row.lang===values.get('lang'))
            && (!values.get('status')||(values.get('status')==='draft'?row.status!=='public':row.status==='public')) && row.title.toLocaleLowerCase().includes(String(values.get('query')||'').toLocaleLowerCase()));
    }
    function limit() { return state.batchSize||25; }
    function planned(row) {
        const form=state.dialog.querySelector('form'), values=new FormData(form), wanted=values.getAll('fields');
        const covered=values.get('mode')==='rewrite' ? (row.seoPlanned?.rewrite||[]) : [...(row.seoPlanned?.missing||[]),...(row.seoPlanned?.rewrite||[])];
        return wanted.length>0 && wanted.every(field=>covered.includes(field));
    }
    function eligible(row) { return state.dialog.querySelector('[name=includePlanned]')?.checked || !planned(row); }
    function selectFirst() { state.selected=new Set(shown().filter(eligible).slice(0,limit()).map(r=>r.key)); }

    function selectionParams() { return {id:state.job.id,selected:JSON.stringify(state.job.rows.flatMap((r,i)=>r.selected?[i]:[])),changes:JSON.stringify(Object.fromEntries(state.job.rows.map((r,i)=>[i,(r.changes||[]).filter(c=>c.selected).map(c=>c.id)])))}; }
    function renderPicker() {
        const rows=shown(); const root=state.dialog;
        root.querySelector('.nb-bulk-picker').innerHTML=rows.map(row=>`<label class="nb-bulk-pick"><input type="checkbox" data-key="${esc(row.key)}" ${state.selected.has(row.key)&&eligible(row)?'checked':''} ${eligible(row)?'':'disabled'}><span>${esc(row.title)}<small>${esc(row.url || row.title)} · ${esc(row.lang)} · ${esc(t(row.status==='public'?'public':'draft'))}${planned(row)?' · '+esc(t('already_planned')):''}</small></span></label>`).join('') || `<p>${esc(t('empty'))}</p>`;
        const available=rows.filter(eligible).length;
        root.querySelector('[data-bulk=select-all]').textContent=t('select_next').replace('{count}',limit());
        root.querySelector('[data-bulk=select-all]').disabled=available===0;
        root.querySelector('.nb-bulk-count').textContent=`${rows.filter(row=>state.selected.has(row.key)&&eligible(row)).length} / ${rows.length} ${t('selected')} · ${t('maximum')} ${limit()} · ${available} ${t('available')}`;
    }
    function option(value,label) { return `<option value="${esc(value)}">${esc(label)}</option>`; }
    function setup() {
        state.dialog.querySelector('#nb-bulk-title').textContent=t('title_label');
        state.dialog.querySelector('.nb-bulk-footer-actions').replaceChildren();
        const types=[...new Set(state.catalog.map(x=>x.type))].sort(), langs=[...new Set(state.catalog.map(x=>x.lang))].sort();
        const typeLabel=value=>value==='news'?t('news_type'):(window.NB_SEO_LISTS?.typeLabels?.[value]?.label || value);
        state.body.innerHTML=`${state.jobs.length?`<section class="nb-bulk-recent info-banner info-banner--warning mail-config-banner" aria-label="${esc(t('recent'))}"><div class="info-banner__inner"><span class="info-banner__icon" aria-hidden="true">${document.querySelector('#mailConfigBanner .info-banner__icon')?.innerHTML||(typeof icon==='function'?icon('alert',22):'')}</span><div class="info-banner__content"><strong class="info-banner__title">${esc(t('recent'))}</strong><div class="nb-bulk-recent__jobs">${state.jobs.map(j=>`<div class="nb-bulk-recent__job"><span class="info-banner__body">${esc(t(j.task==='content'?'content_review':'seo_review'))} · ${esc(new Date(j.updated).toLocaleString())} · ${j.count} ${esc(t('entries'))} · ${esc(Object.entries(j.states||{}).map(([k,v])=>v+' '+t(k)).join(', '))}</span><button type="button" class="info-banner__cta info-banner__cta-button" data-job="${esc(j.id)}" aria-label="${esc(t('resume'))}: ${esc(t(j.task==='content'?'content_review':'seo_review'))} · ${esc(new Date(j.updated).toLocaleString())}">${esc(t('resume'))} →</button></div>`).join('')}</div></div></div></section>`:''}<p>${esc(t('intro'))}</p><form>
            <div class="nb-bulk-filters">
            <label>${esc(t('scope'))}<select name="scope">${state.filtered?option('filtered',t('filtered')):''}${option('pages',t('pages'))}${option('news',t('news'))}${option('all',t('all'))}</select></label>
            <label>${esc(t('type'))}<select name="type">${option('',t('all_types'))}${types.map(x=>option(x,typeLabel(x))).join('')}</select></label>
            <label>${esc(t('language'))}<select name="lang">${option('',t('all_languages'))}${langs.map(x=>option(x,x)).join('')}</select></label>
            <label>${esc(t('status'))}<select name="status">${option('',t('all_status'))}${option('public',t('public'))}${option('draft',t('draft'))}</select></label>
            <label>${esc(t('search'))}<input name="query" type="search"></label></div>
            <label>${esc(t('batch_size'))}<select data-native-select data-batch-size>${option('25','25')}${option('50','50')}</select></label><div class="nb-bulk-actions">${button('select-all','select_all')}${button('select-none','select_none')}<span class="nb-bulk-count"></span></div><label class="nb-bulk-actions"><input type="checkbox" name="includePlanned"> ${esc(t('include_planned'))}</label><p class="nb-bulk-hint">${esc(t('next_hint'))}</p><div class="nb-bulk-picker"></div>
            <label class="nb-bulk-mode">${esc(t('mode'))}<select name="mode">${option('missing',t('missing'))}${option('rewrite',t('rewrite'))}</select></label>
            <fieldset><legend>${esc(t('fields'))}</legend><div class="nb-bulk-actions">${fields.map(f=>`<label><input type="checkbox" name="fields" value="${f}" ${['title','description'].includes(f)?'checked':''}> ${esc(t(f))}</label>`).join('')}</div></fieldset>
            <p class="nb-bulk-hint">${esc(t('cost'))}</p>${button('create','create')}
            </form>`;
        const form=state.body.querySelector('form'); form.onsubmit=e=>e.preventDefault();
        for(const [key,value] of Object.entries(state.preset||{})) if(form.elements[key]&&[...form.elements[key].options].some(o=>o.value===value)) form.elements[key].value=value;
        if(state.selectionPreset) {
            for(const [key,value] of Object.entries(state.selectionPreset)) {
                if(key==='fields') form.querySelectorAll('[name=fields]').forEach(el=>el.checked=value.includes(el.value));
                else if(form.elements[key]) {if(form.elements[key].type==='checkbox')form.elements[key].checked=value==='on';else form.elements[key].value=value;}
            }
        }
        state.body.querySelector('[data-batch-size]').value=String(limit());selectFirst();renderPicker();
    }
    function renderJob() {
        const scroll=state.body.scrollTop, job=state.job, counts={}; job.rows.forEach(r=>counts[r.status]=(counts[r.status]||0)+1);
        state.dialog.querySelector('#nb-bulk-title').textContent=t(job.task==='content'?'content_review':'title_label');
        const filter=state.resultFilter||'all';
        const rows=job.rows.map((row,i)=>({row,i})).filter(({row})=>filter==='all'||(filter==='unapplied'?(row.proposal||row.changes?.length)&&row.status!=='applied':filter==='problems'?['error','save-error','conflict','running','applying'].includes(row.status):row.notes?.length));
        const pages=Math.max(1,Math.ceil(rows.length/20));state.resultPage=Math.max(0,Math.min(state.resultPage||0,pages-1));
        const visible=rows.slice(state.resultPage*20,state.resultPage*20+20);
        state.body.innerHTML=`<p>${esc(t(job.task==='content'?'content_hint':'job_hint'))}</p>
        <p class="nb-bulk-progress">${Object.entries(counts).map(([k,v])=>`${v} ${esc(t(k))}`).join(' · ')}</p><progress max="${job.rows.length}" value="${job.rows.filter(r=>!['pending','running'].includes(r.status)).length}" aria-label="${esc(t('progress'))}"></progress>
        <div class="nb-bulk-actions"><label>${esc(t('show_results'))} <select data-native-select data-results-filter>${option('all',t('all_results'))}${option('problems',t('problems'))}${option('unapplied',t('unapplied'))}${option('notes',t('advice'))}</select></label>${button('export-notes','export_notes',!job.rows.some(r=>r.notes?.length))}${job.sourceJob?`<button type="button" class="btn btn-secondary btn-sm" data-job="${esc(job.sourceJob)}" ${state.busy?'disabled':''}>${esc(t('seo_review'))}</button>`:''}</div>
        <p class="nb-bulk-hint">${esc(t('notes_hint'))}</p>${job.task!=='content'?`<div class="nb-bulk-actions"><label>${esc(t('batch_size'))}<select data-native-select data-note-limit>${option('25','25')}${option('50','50')}</select></label>${button('select-notes','select_notes',state.busy)}<span>${state.noteSelection?.size||0} ${esc(t('selected'))}</span></div>`:''}
        <div class="nb-bulk-results">${visible.map(({row,i})=>`<article data-result-index="${i}"><header><label><input type="checkbox" data-row="${i}" ${row.selected?'checked':''} ${state.busy||!['ready','save-error','applying'].includes(row.status)?'disabled':''}><strong>${esc(row.title)}</strong></label><span>${esc(t(row.status))}</span></header><small>${esc(row.url || row.title)}</small>
        ${row.proposal?`<dl>${Object.entries(row.proposal).map(([field,value])=>`<dt>${esc(t(field))}</dt><dd><div><small>${esc(t('before'))}</small><p>${esc(row.before[field]||'—')}</p></div><div><small>${esc(t('after'))}</small><p>${esc(value)}</p></div></dd>`).join('')}</dl>`:''}
        ${row.changes?.length?`<dl>${row.changes.map(c=>`<dt><label><input type="checkbox" data-change-row="${i}" data-change-id="${c.id}" ${c.selected?'checked':''} ${state.busy||!['ready','save-error'].includes(row.status)?'disabled':''}> ${esc(c.reason||t('content_change'))}</label></dt><dd><div><small>${esc(t('before'))}</small><p>${esc(c.before)}</p></div><div><small>${esc(t('after'))}</small><p>${esc(c.after)}</p></div></dd>`).join('')}</dl>`:''}
        ${row.unresolved?.length?`<strong>${esc(t('unresolved'))}</strong><ul>${row.unresolved.map(n=>`<li>${esc(n)}</li>`).join('')}</ul>`:''}
        ${row.notes?.length&&job.task!=='content'?`<p class="nb-bulk-note-choice"><label><input type="checkbox" data-note-row="${i}" ${state.noteSelection?.has(i)?'checked':''} ${state.busy?'disabled':''}><span>${esc(t('include_notes'))}</span></label>${row.contentJob?` <button type="button" class="btn btn-secondary btn-sm" data-job="${esc(row.contentJob)}">${esc(t('open_content'))}</button>`:''}</p>`:''}
        ${row.notes?.length?`<details data-notes-index="${i}"><summary>${esc(t('advice'))}</summary><ul>${row.notes.map(n=>`<li>${esc(n)}</li>`).join('')}</ul></details>`:''}
        ${row.truncated?`<p>${esc(t('truncated'))}</p>`:''}${row.error?`<p class="nb-bulk-error">${esc(row.error)}</p>`:''}${row.status==='conflict'?`<p>${esc(t('conflict_hint'))}</p>`:''}${row.backup?`<small>${esc(t('backup'))}: ${esc(row.backup)}</small>`:''}</article>`).join('') || `<p>${esc(t('empty'))}</p>`}</div>`;
        state.body.querySelector('[data-results-filter]').value=filter;
        if(state.body.querySelector('[data-note-limit]'))state.body.querySelector('[data-note-limit]').value=String(limit());
        state.dialog.querySelector('.nb-bulk-footer-actions').innerHTML=`<div class="nb-bulk-pagination">${button('previous','previous',state.resultPage===0)}<span>${state.resultPage+1} / ${pages} · ${rows.length} ${esc(t('entries'))}</span>${button('next','next',state.resultPage>=pages-1)}</div><div class="nb-bulk-actions">${job.task!=='content'?button('content','content_create',state.busy||!state.noteSelection?.size):''}${button('generate','generate',state.busy||!counts.pending)}${button('retry','retry',state.busy||!(counts.error||counts.running))}${button('pause','pause',!state.busy)}${button('apply',counts['save-error']?'retry_save':'apply',state.busy||!job.rows.some(r=>r.selected&&['ready','applying','save-error'].includes(r.status)))}${button('new','new',state.busy)}</div>`;
        state.body.scrollTop=scroll;
    }
    function exportNotes() {
        const job=state.job;
        const parts=[t('advice'),new Date(job.created).toLocaleString(),t('notes_hint'),''];
        job.rows.filter(r=>r.notes?.length).forEach(row=>parts.push(row.title,row.url||row.key,...row.notes.map(n=>'☐ '+n),...(row.unresolved?.length?[t('unresolved'),...row.unresolved.map(n=>'☐ '+n)]:[]),''));
        const url=URL.createObjectURL(new Blob(['\uFEFF'+parts.join('\n')],{type:'text/plain;charset=utf-8'}));
        const link=document.createElement('a');link.href=url;link.download='seo-content-notes-'+job.id+'.txt';state.dialog.append(link);link.click();link.remove();setTimeout(()=>URL.revokeObjectURL(url),1000);
    }
    async function run(kind) {
        state.busy=true; state.stop=false; const current=state; renderJob();
        try {
            if(kind==='apply') {await current.selectionPromise;if(current.selectionError)throw new Error(current.selectionError);}
            if(kind==='apply') current.job=await api('seo-bulk-select',selectionParams());
            let processed=0;
            for(let i=0;i<current.job.rows.length;i++) {
                if(current.stop||processed>=50) break;
                const row=current.job.rows[i];
                if(kind==='generate'?row.status!=='pending':!row.selected||!['ready','save-error','applying'].includes(row.status)) continue;
                message(`${t(kind==='generate'?'generating':'saving')} ${i+1} / ${current.job.rows.length} — ${row.title}`);
                if(kind==='generate') {
                    const indexes=current.job.rows.flatMap((r,j)=>r.status==='pending'?[j]:[]).slice(0,Math.min(10,50-processed));
                    const before=current.job.rows.filter(r=>r.status==='pending').length;
                    current.job=await api('seo-bulk-batch',{id:current.job.id,indexes:JSON.stringify(indexes)});
                    processed+=before-current.job.rows.filter(r=>r.status==='pending').length;
                    i=-1;
                } else {current.job=await api('seo-bulk-apply',{id:current.job.id,index:i});processed++;}
                if(current.dialog.open) renderJob();
            }
            const rows = current.job.rows || [];
            const paused = current.stop || rows.some(r => kind === 'generate' ? r.status === 'pending' : r.selected && ['ready', 'applying'].includes(r.status));
            const issueCount = rows.filter(r => ['conflict', 'error', 'save-error'].includes(r.status)).length;
            const savedCount = rows.filter(r => r.status === 'applied').length;
            let statusText;
            if (paused) {
                statusText = t('paused');
            } else if (issueCount > 0) {
                const raw = t('finished_with_issues');
                const template = raw !== 'finished_with_issues'
                    ? raw
                    : 'Run completed with issues ({saved} saved, {issues} failed or changed). Please review the entries.';
                statusText = template.replace('{saved}', String(savedCount)).replace('{issues}', String(issueCount));
            } else {
                statusText = t('finished');
            }
            message(statusText + (kind === 'generate' ? ' · ' + t('parallelism') + ' ' + (current.job.parallelism || 1) : ''));
        } finally {current.busy=false;if(current.dialog.open)renderJob();if(kind==='apply') {if(typeof loadPageList==='function')loadPageList();if(typeof loadNews==='function')loadNews();}}
    }
    async function open(kind='pages',preset=null) {
        if(!isAdmin) return;
        if(state?.busy) {state.dialog.showModal();return;}
        if(state?.dialog.open) return;
        state?.dialog.remove();
        const dialog=document.createElement('dialog');dialog.className='nb-seo-bulk';dialog.setAttribute('aria-labelledby','nb-bulk-title');
        dialog.innerHTML=`<header><h2 id="nb-bulk-title">${esc(t('title_label'))}</h2>${button('close','close')}</header><div class="nb-bulk-body"></div><footer><div class="nb-bulk-footer-actions"></div><span role="status" aria-live="polite"></span></footer>`;
        document.body.append(dialog);
        state={dialog,body:dialog.querySelector('.nb-bulk-body'),kind,preset,filtered:preset?null:window.NB_SEO_LISTS?.[kind],selected:new Set(),busy:false,stop:false};
        dialog.addEventListener('close',()=>{state.stop=true;});
        dialog.addEventListener('change',e=>{
            if(e.target.hasAttribute('data-results-filter')){state.resultFilter=e.target.value;state.resultPage=0;renderJob();}
            else if(e.target.hasAttribute('data-batch-size')){state.batchSize=Number(e.target.value);selectFirst();renderPicker();}
            else if(e.target.hasAttribute('data-note-limit')){state.batchSize=Number(e.target.value);state.noteSelection=new Set();renderJob();}
            else if(e.target.dataset.noteRow!==undefined){state.noteSelection??=new Set();const i=Number(e.target.dataset.noteRow);if(e.target.checked&&state.noteSelection.size>=limit()){e.target.checked=false;message(t('limit_hint'));return;}e.target.checked?state.noteSelection.add(i):state.noteSelection.delete(i);renderJob();}
            else if(e.target.dataset.changeRow!==undefined){state.selectionError=null;const row=state.job.rows[Number(e.target.dataset.changeRow)];row.changes.find(c=>c.id===Number(e.target.dataset.changeId)).selected=e.target.checked;row.selected=row.changes.some(c=>c.selected);const params=selectionParams();state.selectionPromise=(state.selectionPromise||Promise.resolve()).then(()=>api('seo-bulk-select',params)).catch(error=>{state.selectionError=error.message;message(error.message);});renderJob();}
            else if(e.target.dataset.key){if(e.target.checked&&shown().filter(r=>state.selected.has(r.key)).length>=limit()){e.target.checked=false;message(t('limit_hint'));return;}e.target.checked?state.selected.add(e.target.dataset.key):state.selected.delete(e.target.dataset.key);renderPicker();}
            else if(e.target.dataset.row!==undefined){state.job.rows[Number(e.target.dataset.row)].selected=e.target.checked;const b=dialog.querySelector('[data-bulk=apply]');b.disabled=!state.job.rows.some(r=>r.selected&&['ready','save-error','applying'].includes(r.status));const params=selectionParams();state.selectionError=null;state.selectionPromise=(state.selectionPromise||Promise.resolve()).then(()=>api('seo-bulk-select',params)).catch(error=>{state.selectionError=error.message;message(error.message);});}
            else if(e.target.closest('form')){selectFirst();renderPicker();}
        });
        dialog.addEventListener('input',e=>{if(e.target.name==='query'){selectFirst();renderPicker();}});
        dialog.addEventListener('click',async e=>{
            const b=e.target.closest('button');if(!b)return;
            try {
                if(b.dataset.job){if(state.busy)return;await state.selectionPromise;state.noteSelection=new Set();state.selectionError=null;state.resultPage=0;state.resultFilter='all';state.job=await api('load-seo-bulk-job',{id:b.dataset.job});renderJob();return;}
                switch(b.dataset.bulk){
                    case 'close':state.stop=true;dialog.close();break;
                    case 'select-all':selectFirst();renderPicker();break;
                    case 'select-none':shown().forEach(r=>state.selected.delete(r.key));renderPicker();break;
                    case 'select-notes':state.noteSelection=new Set(state.job.rows.flatMap((r,i)=>r.notes?.length&&!r.contentJob?[i]:[]).slice(0,limit()));renderJob();break;
                    case 'content':{
                        if(!state.noteSelection?.size)throw new Error(t('choose'));
                        b.disabled=true;state.job=await api('seo-bulk-content',{id:state.job.id,indexes:JSON.stringify([...state.noteSelection])});state.noteSelection=new Set();state.resultPage=0;state.resultFilter='all';renderJob();break;
                    }
                    case 'create':{
                        const form=new FormData(dialog.querySelector('form')),keys=shown().filter(r=>state.selected.has(r.key)&&eligible(r)).map(r=>r.key), selectedFields=form.getAll('fields');
                        if(keys.length>limit())throw new Error(t('limit_hint'));
                        if(!keys.length||!selectedFields.length)throw new Error(t('choose'));
                        state.selectionPreset={...Object.fromEntries(form),fields:selectedFields,includePlanned:form.get('includePlanned')||''};
                        b.disabled=true;
                        try {state.resultPage=0;state.resultFilter='all';state.job=await api('seo-bulk-create',{keys:JSON.stringify(keys),fields:JSON.stringify(selectedFields),mode:form.get('mode')});renderJob();}finally{b.disabled=false;}
                        break;
                    }
                    case 'previous':state.resultPage--;renderJob();state.body.scrollTop=0;break;
                    case 'next':state.resultPage++;renderJob();state.body.scrollTop=0;break;
                    case 'export-notes':exportNotes();break;
                    case 'generate':await run('generate');break;
                    case 'apply':await run('apply');break;
                    case 'pause':state.stop=true;message(t('pausing'));break;
                    case 'retry':state.job=await api('seo-bulk-retry',{id:state.job.id});renderJob();break;
                    case 'new':await state.selectionPromise;state.noteSelection=new Set();state.selectionError=null;[state.catalog,state.jobs]=await Promise.all([api('load-seo-bulk-catalog'),api('list-seo-bulk-jobs')]);state.job=null;setup();break;
                }
            } catch(error){message(error.message);}
        });
        dialog.showModal();message(t('loading'));
        try {
            [state.catalog,state.jobs]=await Promise.all([api('load-seo-bulk-catalog'),api('list-seo-bulk-jobs')]);
            state.batchSize=25;
            if(!state.filtered&&!preset)state.preset={scope:kind};
            setup();message('');
        } catch(error){message(error.message);}
    }
    window.NB_SEO_BULK={open};
    if(isAdmin){
        for(const [kind,id] of [['pages','pageListContainer'],['news','newsListContainer']]){
            const actions=document.querySelector(`#${id} .page-list-header-actions`);if(!actions)continue;
            const b=document.createElement('button');b.type='button';b.className='btn btn-secondary btn-sm';b.textContent=t('title_label');b.dataset.seoBulk=kind;
            b.onclick=()=>{if(!Array.isArray(window.NB_SEO_LISTS?.[kind])){alert(t('search_pending'));return;}open(kind);};actions.append(b);
        }
        const query=new URLSearchParams(window.NB_SEO_BULK_QUERY || location.search);
        if(query.get('seoBulk')==='1'){
            const preset={scope:query.get('seoKind')||'pages',mode:query.get('seoMode')||'missing',type:query.get('seoType')||'',lang:query.get('seoLang')||'',status:query.get('seoStatus')||''};
            open(preset.scope,preset); // opens selection only; no provider call or content mutation
        }
    }
})();
