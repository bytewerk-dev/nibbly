<?php if (!defined('NIBBLY_DASHBOARD')) { http_response_code(404); exit; } ?>
        // The menu form owns saving, language switching, dirty state and revision checks.
        const mega = (refreshAllMenus => {
            const host = document.createElement('div');
            host.id = 'mfMega';
            document.getElementById('mfMenus').before(host);
            const msg = key => t('mega.' + key);
            const changed = new Set(), selected = new Map();
            let defs = [], catalogs = {}, moving = null;
            const key = d => d.id + '|' + mf.lang;
            const state = d => d.languages[mf.lang];
            const model = d => state(d).data;
            const catalog = () => catalogs[mf.lang];
            const makeRow = (type = 'page') => ({uid:newUid(), label:'', type, target:'', hidden:false});
            const group = (m, id) => m.groups.find(g => g.uid === id);
            const uses = (m, id) => m.areas.filter(a => a.panels.some(p => p.groups.includes(id)));
            const option = (v, text, selected, disabled = false) => `<option value="${esc(v)}"${v === selected ? ' selected' : ''}${disabled ? ' disabled' : ''}>${esc(text)}</option>`;
            const button = (action, text, svg = '', attrs = '') =>
                `<button type="button" class="btn btn-secondary btn-sm" data-mx="${action}" ${attrs}>${svg ? icon(svg) : ''}${esc(text)}</button>`;
            const closeButton = () => button('close', t('btn.cancel'));
            const acceptButton = (text = t('ai.audit_apply')) => `<button class="btn btn-primary" type="submit">${esc(text)}</button>`;
            const dest = row => catalog()?.[row.type]?.find?.(p => p.id === row.target);
            const unavailable = row => ['page','category'].includes(row.type) && (!dest(row) || dest(row).issue);
            const name = row => row.label || dest(row)?.title || (row.type === 'none' ? msg('untitledGroup') : tr('untitled'));
            const target = row => row.type === 'link' ? row.target : row.type === 'archive' ? catalog().archive : dest(row)?.href || '';
            const count = m => m.areas.reduce((n,a) => n + a.panels.reduce((s,p) => s + p.groups.reduce((c,id) => c + group(m,id).links.length,0),0),0);
            const addr = href => !href ? '' : /^(?:[a-z]+:|\/|#)/i.test(href) ? href : '/' + (href === '.' ? '' : href);
            function init(data) {
                defs = clone(data?.definitions || []);
                catalogs = data?.catalogs || {};
                changed.clear();
                if (defs.length && !document.getElementById('mx-styles')) {
                    const css = document.createElement('link');
                    css.id = 'mx-styles';
                    css.rel = 'stylesheet';
                    css.href = 'mega-menu.css?v=<?php echo (int)filemtime(__DIR__ . '/../../mega-menu.css'); ?>';
                    document.head.append(css);
                }
            }
            function changes() {
                const payload = {};
                for (const token of changed) {
                    const [id, lang] = token.split('|');
                    (payload[id] ||= {})[lang] = defs.find(d => d.id === id).languages[lang].data;
                }
                return payload;
            }
            function touch(d, focusId) {
                changed.add(key(d));
                render();
                markDirty();
                scheduleSaveBar();
                if (visual) { visual.refresh(); return; }
                if (focusId) host.querySelector('[data-mx-menu="'+d.id+'"] .mx-row[data-mx-uid="'+CSS.escape(focusId)+'"] [data-mx="edit"]')?.focus({preventScroll:true});
            }

            // Native dialog avoids nested forms and keeps keyboard focus inside the current operation.
            function dialog(title, html, onSubmit, wide = false) {
                const el = document.createElement('dialog');
                el.className = 'mx-dialog' + (wide ? ' mx-dialog--wide' : '');
                el.setAttribute('aria-label', title);
                el.innerHTML = `<form><header><h3>${esc(title)}</h3><button type="button" data-mx="close" aria-label="${esc(t('btn.close'))}">×</button></header>${html}</form>`;
                document.body.append(el);
                el.addEventListener('close', () => el.remove(), {once:true});
                el.addEventListener('click', e => { if (e.target.closest('[data-mx="close"]')) el.close(); });
                el.addEventListener('submit', e => {
                    e.preventDefault();
                    if (onSubmit && onSubmit(el) !== false) el.close('ok');
                });
                el.showModal();
                return el;
            }
            function rowHead(kind, row, title, detail, attrs = '') {
                return `<div class="mx-row mx-kind-${kind}${row.hidden?' mx-muted':''}" data-mx-kind="${kind}" data-mx-uid="${esc(row.uid)}" ${attrs}>
                    <button class="mx-grip" type="button" data-mx="move" draggable="true" title="${esc(t('media.bulk_move'))}" aria-label="${esc(tr('move_label',{label:title}))}">${gripSvg}</button>
                    <button class="mx-text" type="button" data-mx="edit"><strong>${esc(title)}</strong>${detail?`<small>${esc(detail)}</small>`:''}</button>
                    ${row.hidden?`<small class="mf-badge">${esc(tr('badge_hidden'))}</small>`:''}
                    ${unavailable(row)?`<small class="mf-badge mf-badge--warning">${esc(tr('badge_error'))}</small>`:''}
                    <button type="button" data-mx="edit" class="mx-icon" title="${esc(t('edit'))}" aria-label="${esc(t('edit')+' '+title)}">${icon('edit')}</button>
                </div>`;
            }
            function panelHtml(d, p, i) {
                const m = model(d);
                return `<div class="mx-panel" data-mx-panel="${esc(p.uid)}">
                    <div class="mx-bar">${rowHead('panel', p, msg('column')+' '+(i+1),'')}
                    ${button('add-group',msg('group'),'plus')}</div>
                    ${p.groups.map(id=>{
                        const g = group(m,id), owners=uses(m,id);
                        return `<div class="mx-group" data-mx-group="${esc(id)}">
                            ${rowHead('group',g,name(g),owners.length>1 ? msg('shared')+' · '+owners.map(name).join(', ') : addr(target(g)))}
                            <div class="mx-entries">${g.links.map(l=>rowHead('link',l,name(l),l.desc)).join('')}</div>
                            ${button('add-link',tr('add_entry'),'plus')}
                        </div>`;
                    }).join('')}
                    ${p.groups.length ? '' : `<button type="button" class="mx-empty" data-mx="add-group">+ ${esc(msg('group'))}</button>`}
                </div>`;
            }
            function render() {
                host.innerHTML = defs.map(d=>{
                    const m=model(d), active=m.areas.find(a=>a.uid===selected.get(key(d))) || m.areas[0];
                    if (active) selected.set(key(d),active.uid);
                    const issues=[...m.areas,...m.groups,...m.groups.flatMap(g=>g.links)].filter(unavailable);
                    const managed=state(d).managed;
                    return `<section class="mf-panel mx" data-mx-menu="${esc(d.id)}">
                        <header class="mf-panel__head">
                            <div class="mf-panel__titles"><h3 class="mf-section-title">${esc(labelOf(d.label))}</h3>
                            <p class="mf-source">${esc(msg('hint'))}</p></div>
                            <div class="mx-actions"><span class="mf-badge">${esc(changed.has(key(d))?tr('badge_changed'):managed?tr('badge_managed'):tr('badge_derived'))}</span>
                            ${d.visual ? button('visual',msg('visual'),'edit') : ''}
                            ${button('preview',t('icons.preview'),'external')}</div>
                        </header>
                        ${issues.length ? `<p class="mx-warn">${esc(msg('unavailable'))} · ${esc(issues.map(name).join(', '))}</p>` : ''}
                        <div class="mx-tabs">
                            ${m.areas.map(a=>`<button type="button" draggable="true" data-mx="area" data-mx-uid="${esc(a.uid)}" data-mx-kind="area" aria-pressed="${a===active}" class="${a.hidden?'mx-muted':''}">${esc(name(a))}${a.hidden?' · '+esc(tr('badge_hidden')):''}</button>`).join('')}
                            ${button('add-area',msg('area'),'plus')}
                        </div>
                        ${active ? `<div class="mx-bar mx-selected">
                            ${rowHead('area',active,name(active),addr(target(active)))}
                            ${active.panels.length<d.maxColumns ? button('add-panel',msg('column'),'plus') : ''}
                        </div>
                        <div class="mx-panels" style="--mx-cols:${active.panels.length || 1}">${active.panels.map((p,i)=>panelHtml(d,p,i)).join('')}</div>` : ''}
                        <div class="mx-bottom"><small>${m.areas.length} ${esc(msg('areas'))} · ${count(m)} ${esc(msg('entries'))}</small>
                        ${managed ? button('reset',tr('reset'),'reset') : (!changed.has(key(d)) ? button('adopt',msg('adopt')) : '')}</div>
                    </section>`;
                }).join('');
            }

            // Resolve positions on demand so operations also work after a reorder or a language change.
            function locate(d, kind, id, panelId) {
                const m=model(d);
                for (const a of m.areas) {
                    if (kind==='area' && a.uid===id) return {a, row:a, list:m.areas};
                    for (const p of a.panels) {
                        if (panelId && p.uid!==panelId) continue;
                        if (kind==='panel' && p.uid===id) return {a,p,row:p,list:a.panels};
                        for (const gid of p.groups) {
                            const g=group(m,gid);
                            if (kind==='group' && gid===id) return {a,p,g,row:g,list:p.groups};
                            const l=g.links.find(l=>l.uid===id);
                            if (kind==='link' && l) return {a,p,g,row:l,list:g.links};
                        }
                    }
                }
            }
            function prune(m) {
                m.groups=m.groups.filter(g=>uses(m,g.uid).length);
            }
            function remove(d, kind, pos, el) {
                const {row,list}=pos, m=model(d);
                const affected=kind==='area'?row.panels.flatMap(p=>p.groups):kind==='panel'?row.groups:kind==='group'?[row.uid]:[];
                const names=affected.flatMap(id=>[name(group(m,id)),...group(m,id).links.map(name)]);
                if (!window.confirm([msg('remove'),...names].join('\n'))) return;
                list.splice(list.indexOf(kind==='group'?row.uid:row),1);
                prune(m);
                el.close();
                touch(d);
            }
            function edit(d,kind,pos,isNew=false) {
                const m=model(d), {a,p,g,row}=pos;
                const types={page:tr('kind_page'),link:tr('kind_link'),archive:t('nav.news'),category:t('icons.category')};
                const owners=g?uses(m,g.uid):[];
                const shared=owners.length>1;
                if(kind==='group') types.none=msg('noLink');
                const available=kind==='group' && isNew ? m.groups.filter(x=>!uses(m,x.uid).includes(a)) : [];
                const title=kind==='panel'?msg('column'):kind==='area'?msg('area'):kind==='group'?msg('group'):tr('add_entry');
                const mode=isNew?title:(kind==='panel'?title:t('edit')+' · '+name(row));
                const el=dialog(mode,`<div class="mx-content">
                    ${shared?`<p class="mx-warn">${esc(msg('shared'))} · ${esc(owners.map(name).join(', '))}</p>`:''}
                    ${available.length?`<label>${esc(msg('reuse'))}<select data-native-select name="reuse">${option('',msg('newGroup'),'')}${available.map(item=>option(item.uid,name(item)+' · '+uses(m,item.uid).map(name).join(', '))).join('')}</select></label>`:''}
                    ${kind==='panel'?'':`<fieldset>
                        <label>${esc(tr('entry_kind'))}<select name="type" data-native-select>${Object.entries(types).map(([v,label])=>option(v,label,row.type)).join('')}</select></label>
                        <div data-destination></div>
                        <label>${esc(tr('label'))}<input name="label" maxlength="200" value="${esc(row.label)}" autocomplete="off"></label>
                        ${kind==='link'?`<label>${esc(msg('description'))}<input name="desc" maxlength="350" value="${esc(row.desc || '')}"></label>`:''}
                        <label class="mx-check"><input name="visible" type="checkbox" ${row.hidden?'':'checked'}>${esc(tr('visible'))}</label>
                    </fieldset>`}
                    <p class="mx-warn" role="alert" hidden></p>
                    ${isNew?'':`<div class="mx-actions">
                        ${button('move',t('media.bulk_move'))}
                        ${kind==='group' && shared?button('detach',msg('detach')):''}
                        ${button('remove',kind==='group' && shared?msg('unlink'):tr('remove'),'trash')}</div>`}
                </div><footer>${closeButton()}${kind==='panel'?'':acceptButton(isNew?tr('add_submit'):t('ai.audit_apply'))}</footer>`,()=>{
                    if(kind==='panel')return;
                    if(fields.reuse?.value){
                        p.groups.push(fields.reuse.value);
                        touch(d,fields.reuse.value);
                        return;
                    }
                    const type=fields.type.value, label=fields.label.value.trim();
                    const value=fields.destination?.value.trim() || '';
                    const fail=text=>{const box=el.querySelector('[role=alert]');box.textContent=text;box.hidden=false;return false;};
                    if(['category','page'].includes(type) && !value)return fail(tr('error_choose_page'));
                    if(['archive','link'].includes(type) && !label)return fail(tr('error_label_href'));
                    if(type==='link' && !safeUrl(value))return fail(tr('error_href'));
                    Object.assign(row,{label,type,target:value,hidden:!fields.visible.checked});
                    if(kind==='link')row.desc=fields.desc.value.trim();
                    if(isNew){
                        if(kind==='area'){m.areas.push(row);selected.set(key(d),row.uid);}
                        if(kind==='group'){m.groups.push(row);p.groups.push(row.uid);}
                        if(kind==='link')g.links.push(row);
                    }
                    touch(d,row.uid);
                });
                const fields=el.querySelector('form').elements;
                el.querySelector('[data-mx=remove]')?.addEventListener('click',()=>remove(d,kind,pos,el));
                el.querySelector('[data-mx=move]')?.addEventListener('click',()=>{el.close();moveDialog(d,kind,pos);});
                el.querySelector('[data-mx=detach]')?.addEventListener('click',()=>{
                    const copy=clone(g);
                    copy.uid=newUid();
                    copy.links.forEach(l=>{l.uid=newUid();});
                    m.groups.push(copy);
                    p.groups[p.groups.indexOf(g.uid)]=copy.uid;
                    el.close();
                    touch(d,copy.uid);
                });
                if(kind==='panel')return;
                fields.reuse?.addEventListener('change',()=>{el.querySelector('fieldset').hidden=!!fields.reuse.value;});
                function destination() {
                    const type=fields.type.value, box=el.querySelector('[data-destination]');
                    const val=row.type===type?row.target:'';
                    const list=catalog()[type];
                    box.innerHTML=(Array.isArray(list)?`<label>${esc(t('icons.search'))}<input type="search" name="query" autocomplete="off"></label>
                        <label>${esc(types[type])}<select data-native-select name="destination"></select></label>`:
                        type==='link'?`<label>${esc(tr('href'))}<input type="text" name="destination" maxlength="2048" placeholder="https://" value="${esc(val)}"></label>`:'')+
                        '<div class="mx-url"></div>';
                    function update() {
                        const temp={type,target:fields.destination?.value.trim() || ''};
                        const url=target(temp), out=box.querySelector('.mx-url');
                        fields.label.placeholder=dest(temp)?.title || (type==='none'?msg('untitledGroup'):'');
                        out.innerHTML=unavailable(temp) && temp.target ? esc(msg('unavailable')) :
                            url && safeUrl(url)?`<a href="${esc(addr(url))}" target="_blank" rel="noopener noreferrer">${esc(addr(url))} ${icon('external')}</a>`:'';
                    }
                    function filter() {
                        const search=fields.query.value.toLocaleLowerCase();
                        const keep=fields.destination.value || val;
                        const filtered=list.filter(i=>(i.title+' '+i.href).toLocaleLowerCase().includes(search));
                        fields.destination.innerHTML=option('',tr('choose_page'),'')+
                            (keep && !list.some(i=>i.id===keep)?option(keep,tr('badge_missing')+' · '+keep,keep,true):'')+
                            filtered.map(i=>option(i.id,i.title+' · '+addr(i.href)+(i.issue?' ('+msg('unavailable')+')':''),keep,!!i.issue)).join('');
                        update();
                    }
                    if(fields.query){
                        filter();
                        fields.query.addEventListener('input',filter);
                        fields.query.addEventListener('keydown',e=>{
                            if(e.key==='Enter'){e.preventDefault();fields.destination.focus();}
                        });
                    }
                    fields.destination?.addEventListener('input',update);
                    fields.destination?.addEventListener('change',update);
                    update();
                }
                fields.type.addEventListener('change',destination);
                destination();
            }
            function safeUrl(url) {
                return !!url && !/[\x00-\x20\x7f\\<>"]/.test(url) && !url.startsWith('//')
                    && (!/^[a-z][a-z0-9+.-]*:/i.test(url) || /^(https?:\/\/|mailto:|tel:)/i.test(url));
            }

            function choices(d,kind,pos) {
                const m=model(d), options=[];
                if(kind==='area')return [{list:m.areas,title:msg('areas')}];
                for(const a of m.areas){
                    const title=name(a);
                    if(kind==='panel' && (a===pos.a || a.panels.length<d.maxColumns)
                        && (a===pos.a || !a.panels.some(other=>other.groups.some(id=>pos.p.groups.includes(id))))){
                        options.push({list:a.panels,title,a});
                    }
                    for(const [i,p] of a.panels.entries()){
                        const path=title+' / '+msg('column')+' '+(i+1);
                        if(kind==='group' && (a===pos.a || !uses(m,pos.g.uid).includes(a))) options.push({list:p.groups,title:path,a,p});
                        if(kind==='link'){
                            if(!p.groups.length) options.push({title:path+' / '+msg('newGroup'),a,p});
                            for(const id of p.groups){
                                const g=group(m,id);
                                options.push({list:g.links,title:path+' / '+name(g),a,p,g});
                            }
                        }
                    }
                }
                return options;
            }
            function move(d,kind,pos,to,index) {
                const item=kind==='group'?pos.row.uid:pos.row;
                const from=pos.list.indexOf(item);
                if(from<0)return;
                if(kind==='link' && to.list!==pos.list && [pos.g,to.g].some(g=>g && uses(model(d),g.uid).length>1)
                    && !window.confirm(msg('sharedChange')))return;
                if(!to.list){
                    if (kind!=='link' || !window.confirm(msg('createGroup')))return;
                    const g={...makeRow('none'),links:[]};
                    model(d).groups.push(g);
                    to.p.groups.push(g.uid);
                    to.list=g.links;
                }
                pos.list.splice(from,1);
                to.list.splice(index,0,item);
                selected.set(key(d), (to.a || pos.a).uid);
                touch(d,pos.row.uid);
                const row=host.querySelector('[data-mx-menu="'+d.id+'"] .mx-row[data-mx-uid="'+CSS.escape(pos.row.uid)+'"] .mx-grip');
                row?.focus({preventScroll:true});
                announce(tr('moved',{label:kind==='panel'?msg('column'):name(pos.row),position:index+1,count:to.list.length}));
            }
            function moveDialog(d,kind,pos){
                const opts=choices(d,kind,pos);
                const current=opts.findIndex(o=>o.list===pos.list && (!o.a || o.a===pos.a));
                const el=dialog(t('media.bulk_move')+' · '+(kind==='panel'?msg('column'):name(pos.row)),`
                    <div class="mx-content">
                    <label>${esc(msg('destination'))}<select name="to" data-native-select>${opts.map((o,i)=>option(i,o.title,current)).join('')}</select></label>
                    <label>${esc(msg('position'))}<select name="at" data-native-select></select></label>
                    </div><footer>${closeButton()}${acceptButton(t('media.bulk_move'))}</footer>`,()=>{
                        move(d,kind,pos,opts[Number(fields.to.value)],Number(fields.at.value));
                    });
                const fields=el.querySelector('form').elements;
                function positions(){
                    const to=opts[Number(fields.to.value)];
                    const item=kind==='group'?pos.row.uid:pos.row;
                    const others=(to.list || []).filter(r=>r!==item);
                    const start=to.list===pos.list?pos.list.indexOf(item):others.length;
                    fields.at.innerHTML=option(0,'1 · '+msg('first'),start)+others.map((r,i)=>{
                        const label=kind==='panel'?msg('column')+' '+(to.list.indexOf(r)+1):name(kind==='group'?group(model(d),r):r);
                        return option(i+1,(i+2)+' · '+msg('after')+' '+label,start);
                    }).join('');
                }
                fields.to.addEventListener('change',positions);
                positions();
            }
            const defOf=el=>defs.find(d=>d.id===el.closest('[data-mx-menu]')?.dataset.mxMenu);
            function position(el, d){
                const entry=el.closest('[data-mx-kind]');
                if(!entry)return;
                const kind=entry.dataset.mxKind;
                return {d,kind,pos:locate(d,kind,entry.dataset.mxUid,entry.closest('[data-mx-panel]')?.dataset.mxPanel)};
            }
            host.addEventListener('click',event=>{
                const btn=event.target.closest('button[data-mx]');
                if(!btn)return;
                const d=defOf(btn), m=model(d);
                const a=m.areas.find(x=>x.uid===selected.get(key(d)));
                const p=a?.panels.find(x=>x.uid===btn.closest('[data-mx-panel]')?.dataset.mxPanel);
                const g=group(m,btn.closest('[data-mx-group]')?.dataset.mxGroup);
                switch(btn.dataset.mx){
                    case 'area':
                        selected.set(key(d),btn.dataset.mxUid);
                        render();
                        if (visual) visual.select(a => a.uid === btn.dataset.mxUid);
                        host.querySelector('[data-mx-menu="'+d.id+'"] [aria-pressed=true]')?.focus({preventScroll:true});
                        break;
                    case 'add-area':edit(d,'area',{row:{...makeRow(),panels:[]}},true);break;
                    case 'add-panel':
                        if(a.panels.length<d.maxColumns){
                            const panel={uid:newUid(),groups:[]};
                            a.panels.push(panel);touch(d,panel.uid);
                        }
                        break;
                    case 'add-group':edit(d,'group',{a,p,row:{...makeRow('none'),links:[]}},true);break;
                    case 'add-link':edit(d,'link',{a,p,g,row:makeRow()},true);break;
                    case 'edit':
                    case 'move':{
                        const {kind,pos}=position(btn,d);
                        if(btn.dataset.mx==='edit') edit(d,kind,pos);
                        else moveDialog(d,kind,pos);
                        break;
                    }
                    case 'visual':openVisual(d,true);break;
                    case 'preview':if(d.visual)openVisual(d,false);else preview(d);break;
                    case 'adopt':touch(d);break;
                    case 'reset':reset(d);break;
                }
            });
            host.addEventListener('keydown',e=>{
                if(!e.target.matches('.mx-grip,[data-mx="area"]') || !['ArrowUp','ArrowDown','ArrowLeft','ArrowRight'].includes(e.key))return;
                e.preventDefault();
                const {d,kind,pos}=position(e.target,defOf(e.target));
                const index=pos.list.indexOf(kind==='group'?pos.g.uid:pos.row)+(['ArrowUp','ArrowLeft'].includes(e.key)?-1:1);
                if(index>=0 && index<pos.list.length)move(d,kind,pos,{list:pos.list},index);
            });
            host.addEventListener('dragstart',e=>{
                if(!e.target.matches('[draggable=true]'))return;
                moving=position(e.target,defOf(e.target));
                e.dataTransfer.effectAllowed='move';
                e.dataTransfer.setData('text/plain',moving.pos.row.uid);
            });
            function dropSite(e){
                if(!moving || defOf(e.target)!==moving.d)return;
                const {d,kind,pos}=moving;
                const row=e.target.closest('[data-mx-kind]');
                const options=choices(d,kind,pos);
                let to, index, marker;
                if(row?.dataset.mxKind===kind){
                    const other=position(row,d).pos;
                    if(other.row===pos.row)return;
                    to=options.find(o=>o.list===other.list);
                    if(!to)return;
                    const rect=row.getBoundingClientRect();
                    const horiz=kind==='area'||kind==='panel';
                    const after=horiz?e.clientX>rect.x+rect.width/2:e.clientY>rect.y+rect.height/2;
                    index=to.list.indexOf(kind==='group'?other.g.uid:other.row)+(after?1:0);
                    if(to.list===pos.list && pos.list.indexOf(kind==='group'?pos.g.uid:pos.row)<index)index--;
                    marker=row;
                }else if(kind==='group'||kind==='link'){
                    const panel=e.target.closest('[data-mx-panel]');
                    const gid=e.target.closest('[data-mx-group]')?.dataset.mxGroup;
                    to=options.find(o=>o.p?.uid===panel?.dataset.mxPanel && (kind==='group'||o.g?.uid===gid));
                    if(!to)return;
                    index=to.list?.length || 0;
                    marker=kind==='group'?panel:e.target.closest('[data-mx-group]')||panel;
                }
                return to && {to,index,marker};
            }
            const clearDrop=()=>host.querySelectorAll('.mx-drop').forEach(e=>e.classList.remove('mx-drop'));
            host.addEventListener('dragover',e=>{
                const target=dropSite(e);clearDrop();
                if(target){e.preventDefault();target.marker.classList.add('mx-drop');}
            });
            host.addEventListener('drop',e=>{
                const target=dropSite(e);clearDrop();
                if(target){
                    e.preventDefault();
                    const {d,kind,pos}=moving;
                    moving=null;
                    move(d,kind,pos,target.to,target.index);
                }
            });
            host.addEventListener('dragend',()=>{moving=null;clearDrop();});

            <?php require __DIR__ . '/menu-visual.php'; ?>

            // Resolve the unsaved copy through the same projector as the public template.
            async function preview(d) {
                const lang=mf.lang;
                try {
                    const {result}=await post({action:'save-menus-footer',revisions:JSON.stringify(mf.state.revisions),
                        payload:JSON.stringify({previewMega:true,megaMenus:{[d.id]:{[lang]:model(d)}}})});
                    if(!result.success)throw Error(result.message || t('toast.error'));
                    const areas=result.data.preview[d.id][lang];
                    let active=Math.max(0,areas.findIndex(a=>a.uid===selected.get(key(d)))), small=false;
                    const el=dialog(t('icons.preview'),'<div class="mx-content"></div>',null,true);
                    const link=(l,hint)=>`<a href="${esc(l.href)}" target="_blank" rel="noopener noreferrer">${esc(l.label)}${hint && l.desc?`<small>${esc(l.desc)}</small>`:''}</a>`;
                    function paint(){
                        const a=areas[active];
                        const panels=a?.panels || [];
                        el.querySelector('.mx-content').innerHTML=`<div class="mx-tabs"><button type="button" data-view="desktop" aria-pressed="${!small}">Desktop</button><button type="button" data-view="mobile" aria-pressed="${small}">${esc(msg('mobile'))}</button></div>
                        <div class="mx-demo ${small?'mx-narrow':''}">
                            <div class="mx-tabs">${areas.map((item,i)=>`<button type="button" data-tab-index="${i}" aria-pressed="${active===i}">${esc(item.label)}</button>`).join('')}</div>
                            ${a?`<div class="mx-url">${link(a,false)} ${icon('external')}</div>`:esc(tr('badge_hidden'))}
                            <div class="mx-panels" style="--mx-cols:${panels.length||1}">${panels.map(panel=>`<div class="mx-panel">${panel.map(g=>`<div>
                                ${g.label?`<strong>${g.href?link(g,false):esc(g.label)}</strong>`:''}
                                ${g.links.map(l=>link(l,!small)).join('')}</div>`).join('')}</div>`).join('')}</div>
                        </div>`;
                    }
                    el.addEventListener('click',e=>{
                        const {view,tabIndex}=e.target.dataset;
                        if(view)small=view==='mobile';
                        else if(tabIndex!=null)active=Number(tabIndex);
                        else return;
                        paint();
                    });
                    paint();
                }catch(e){setStatus(e.message,'error');host.scrollIntoView({block:'start'});}
            }

            function delta(from,to){
                function lines(data){
                    const out=new Map();
                    for(const [i,a] of data.areas.entries()){
                        const add=(k,x,path)=>out.set(k,[path,x.label,x.type,x.target,x.desc,x.hidden?tr('badge_hidden'):''].filter(Boolean).join(' · '));
                        add(a.uid,a,String(i+1));
                        for(const [j,p] of a.panels.entries()){
                            const prefix=(a.label||a.target)+' / '+msg('column')+' '+(j+1);
                            out.set(p.uid,prefix);
                            for(const [k,id] of p.groups.entries()){
                                const g=group(data,id);
                                add(p.uid+'/'+id,g,prefix+' / '+(k+1));
                                for(const [n,l] of g.links.entries())add(p.uid+'/'+id+'/'+l.uid,l,prefix+' / '+(g.label||k+1)+' / '+(n+1));
                            }
                        }
                    }
                    return out;
                }
                const a=lines(from), b=lines(to);
                return [...new Set([...a.keys(),...b.keys()])].filter(id=>a.get(id)!==b.get(id)).map(id=>
                    `<li>${a.has(id)?`<del>${esc(a.get(id))}</del>`:''}${b.has(id)?`<ins>${esc(b.get(id))}</ins>`:''}</li>`).join('');
            }
            function differences(source){
                return [...changed].map(token=>{
                    const [id,lang]=token.split('|'), d=defs.find(x=>x.id===id);
                    const base=source?.definitions.find(x=>x.id===id)?.languages[lang]?.data;
                    const data=d.languages[lang].data;
                    const list=base?delta(base,data):'';
                    const warnings=[...data.areas,...data.groups,...data.groups.flatMap(g=>g.links)].filter(x=>{
                        if(!['page','category'].includes(x.type))return false;
                        const entry=catalogs[lang][x.type].find(p=>p.id===x.target);
                        return !entry || entry.issue;
                    });
                    return `<h4>${esc(labelOf(d.label))} (${esc(lang)}) · ${count(data)} ${esc(msg('entries'))}</h4>
                        ${warnings.length?`<p class="mx-warn">${esc(msg('unavailable'))} · ${esc(warnings.map(w=>w.label||w.target).join(', '))}</p>`:''}
                        ${list?`<ul class="mx-diff">${list}</ul>`:`<p>${esc(msg('identical'))}</p>`}`;
                }).join('');
            }
            function review(){
                return new Promise(resolve=>{
                    const el=dialog(msg('adopt'),`<div class="mx-content"><p>${esc(msg('review'))}</p>${differences(mf.state.mega)}</div><footer>${closeButton()}${acceptButton(t('btn.save'))}</footer>`,()=>true);
                    el.addEventListener('close',()=>resolve(el.returnValue==='ok'),{once:true});
                });
            }
            function compare(container,reload){
                const btn=document.createElement('button');
                btn.type='button';
                btn.className='btn btn-secondary btn-sm';
                btn.textContent=msg('compare');
                container.insertBefore(btn,reload);
                reload.addEventListener('click',e=>{if(!window.confirm(tr('discard_confirm')))e.stopImmediatePropagation();},true);
                btn.onclick=async()=>{
                    try{
                        const res=await fetch('api.php?action=load-menus-footer',{cache:'no-store'});
                        const result=await res.json();
                        if(!result.success)throw Error(result.message);
                        dialog(msg('compare'),`<div class="mx-content"><p>${esc(msg('comparison'))}</p>${differences(result.data.mega)}</div>`,null,true);
                    }catch(e){showToast(e.message,'error');}
                };
            }
            async function reset(d){
                if(isDirty()){setStatus(tr('save_first'),'error');return;}
                if(!window.confirm(tr('reset_confirm',{menu:labelOf(d.label),lang:mf.lang})))return;
                mf.busy=true;form.inert=true;
                try{
                    const {response,result}=await post({action:'save-menus-footer',revisions:JSON.stringify(mf.state.revisions),
                        payload:JSON.stringify({megaMenus:{[d.id]:{[mf.lang]:null}}})});
                    if([409,428].includes(response.status)){showConflict(result.message);return;}
                    if(!result.success)throw Error(result.message);
                    applyState(result.data);
                    refreshAllMenus();setStatus(tr('reset_done'),'success');
                }catch(e){setStatus(e.message,'error');}
                finally{mf.busy=false;form.inert=false;updateSaveBar();}
            }
            const needsReview=()=>[...changed].some(token=>{
                const [id,lang]=token.split('|');
                return !defs.find(d=>d.id===id).languages[lang].managed;
            });
            return {init,render,changes,compare,needsReview,review,openRequested,dirty:()=>changed.size>0};
        })(render);
