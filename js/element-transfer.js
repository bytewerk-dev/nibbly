/* Shared by the visual editor and dashboard. The host owns history and persistence. */
(() => {
    'use strict';
    const {api,options} = document.currentScript.dataset;
    const features = JSON.parse(options);
    if (!features.duplicate && !features.clipboard && !features.templates) return;
    const t = key => window.NB_LANG?.['transfer.'+key] || key;
    const registry = () => window.BlockTypeRegistry || {};
    const spec = type => type === 'gallery' ? {type:'gallery-image',label:t('gallery')} : registry()[type]?.itemList;
    const label = type => type === 'gallery-image' ? t('gallery') : registry()[type]?.label ||
        Object.values(registry()).find(d=>d.itemList?.type===type)?.itemList.label || type;
    const stringify = data => JSON.stringify(data,null,2);
    const el = (tag, cls, text) => {
        const node = document.createElement(tag);
        if(cls) node.className = cls;
        if(text != null) node.textContent = text;
        return node;
    };
    async function request(op, params={}) {
        const body = new FormData();
        body.set('action','element-transfer');
        body.set('csrf_token',document.querySelector('meta[name=csrf-token]').content);
        body.set('op',op);
        for (const [k,v] of Object.entries(params)) body.set(k,v);
        const result = await (await fetch(api,{method:'POST',body})).json();
        if (!result.success) throw Error(result.message || t('error'));
        return result.data;
    }
    function parse(raw) {
        if (new Blob([raw]).size>524288) throw Error(t('size'));
        let obj;
        try { obj=JSON.parse(raw); } catch { throw Error(t('invalid')); }
        if(obj?.format!=='nibbly' || !obj.data || !['item','block'].includes(obj.kind)) throw Error(t('invalid'));
        return obj;
    }
    function listAt(sections, parent) {
        if (parent==null) return sections;
        const block=sections[parent];
        return block.type==='gallery' ? block.images : block.data[spec(block.type).key];
    }
    function snapshot(host) {
        const sections = host.read();
        const parent = host.parent==null ? null : sections[host.parent];
        const list = listAt(sections,host.parent);
        if (!Array.isArray(list)) throw Error(t('incompatible'));
        const value = list[host.index];
        const at = host.index==null ? host.at : host.index+1;
        if (!Number.isInteger(at) || at<0 || at>list.length || (host.index!=null && !value)) throw Error(t('changed'));
        const type = parent ? spec(parent.type)?.type : value?.type;
        const supported = parent ? !!type : features.blocks.includes(type) || type==='project' || !!spec(type)?.type;
        if (host.native) throw Error(t('native'));
        let item = null;
        if (value && type && supported) {
            const data=structuredClone(value);
            if(!parent) { delete data.id; delete data.type; delete data.display; }
            if(parent?.hidden) data.hidden=true;
            item={format:'nibbly',version:1,kind:parent?'item':'block',type:type==='project'?'card':type,
                typeVersion:1,language:host.lang || document.documentElement.lang || 'en',data};
        }
        return {host,sections:structuredClone(sections),state:JSON.stringify(sections),item,
            parent:parent?.type,count:list.length,at,
            unavailable:value && !supported ? type : '', protected:host.protected,
            max:parent && spec(parent.type)?.max};
    }
    function target(s) {
        return {area:s.host.area,parent:s.parent,count:s.count,native:!!s.host.native,
            left:s.parent?null:s.sections[s.at-1]?.type,right:s.parent?null:s.sections[s.at]?.type};
    }
    function summary(item) {
        const d=item.data;
        const first=d.title || d.text || d.description || d.content || d.alt || d.caption || d.cover?.alt || '';
        return String(first).replace(/<[^>]*>/g,' ').replace(/\s+/g,' ').trim().slice(0,200);
    }
    function message(text) {
        const notice=el('div','nb-transfer-notice',text);
        notice.role='status'; document.body.append(notice);
        setTimeout(()=>notice.remove(),2800);
    }
    let modal, content, status, stopWatching, generation=0;
    function resetScreen(){
        stopWatching?.();
        stopWatching=null;
        generation++;
    }
    function close(){
        resetScreen();
        modal?.close();
        modal?.remove();
        modal=null;
    }
    function error(e) {
        if (modal?.open) {status.textContent=e.message || t('error'); status.hidden=false; status.scrollIntoView({block:'nearest'});}
        else message(e.message || t('error'));
    }
    function action(text,fn,primary=false){
        const button=el('button','nb-x-button'+(primary?' nb-x-primary':''),text);
        button.type='button';
        button.onclick=async event=>{
            event.stopPropagation();
            if(button.disabled) return;
            button.disabled=true;
            try { await fn(); } catch(e){ error(e); }
            finally {button.disabled=false;}
        };
        return button;
    }
    function screen(title) {
        resetScreen();
        if(!modal) {
            modal=el('dialog','nb-transfer');
            modal.setAttribute('aria-labelledby','nb-x-title');
            modal.oncancel=e=>{e.preventDefault();close();};
            // nb-select hides its options on mousedown. The following click can
            // target the dialog even though the press started on a filter option.
            let pressedBackdrop=false;
            modal.addEventListener('pointerdown',e=>{pressedBackdrop=e.target===modal;},true);
            modal.onclick=e=>{
                if(pressedBackdrop && e.target===modal)close();
                pressedBackdrop=false;
            };
            modal.addEventListener('keydown',e=>e.stopPropagation());
            document.body.append(modal);
        }
        const panel=el('div','nb-x-panel'), header=el('div','nb-x-header');
        const heading=el('h2','',title);heading.id='nb-x-title';
        const dismiss=action('×',close);dismiss.setAttribute('aria-label',t('close'));
        header.append(heading,dismiss);
        status=el('div','nb-x-error');status.hidden=true;status.role='alert';
        content=el('div','nb-x-body');
        panel.append(header,content,status);
        modal.replaceChildren(panel);
        if(!modal.open)modal.showModal();
        modal.scrollTop=0;
        return generation;
    }
    function input(name,value='',multiline=false){
        const row=el('label','nb-x-field',t(name));
        const field=el(multiline?'textarea':'input');
        field.value=value;
        row.append(field);content.append(row);return field;
    }
    // The {} button keeps JSON and both template actions in one dialog.
    function workspace(s,view='manual') {
        const tabs=el('div','nb-x-tabs');
        tabs.setAttribute('role','group');
        tabs.setAttribute('aria-label',t('jsonTools'));
        function tab(key,open) {
            const b=action(t(key),()=>{if(key!==view)return open();});
            b.setAttribute('aria-pressed',String(key===view));
            tabs.append(b);
        }
        if(features.clipboard)tab('manual',()=>manual(s));
        if(features.templates) {
            if(s.item && !s.protected)tab('saveAs',()=>saveTemplate(s,s.item));
            tab('templates',()=>library(s));
        }
        const n=screen(t(features.templates?(features.clipboard?'jsonTools':'library'):'manual'));
        if(tabs.childElementCount>1)content.append(tabs);
        if(s.item)content.append(el('p','nb-x-context',[label(s.item.type),summary(s.item)].filter(Boolean).join(' · ')));
        if(s.protected)content.append(el('p','nb-x-hint',t('protected')));
        return n;
    }
    function manual(s) {
        workspace(s);
        content.append(el('p','',t('manualPaste')));
        const area=el('textarea','nb-x-source');
        area.setAttribute('aria-label','JSON');area.spellcheck=false;
        area.value=s.draft || '';
        area.oninput=()=>{s.draft=area.value;};
        content.append(area,action(t('cancel'),close),action(t('check'),()=>preview(s,parse(area.value)),true));
        area.focus();
    }
    function copyManually(s,raw) {
        screen(t('copy'));
        content.append(el('p','',t('manualCopy')));
        const area=el('textarea','nb-x-source');area.value=raw;area.readOnly=true;
        area.setAttribute('aria-label','JSON');area.spellcheck=false;
        content.append(area,action(t('retry'),()=>copy(s)));
        area.focus();area.select();
    }
    async function copy(s) {
        if(s.protected)throw Error(t('protected'));
        if(!s.item)throw Error(t('unknown')+' ('+s.unavailable+')');
        const turn=generation, raw=stringify(s.item);
        const checked=request('check',{json:JSON.stringify(s.item)});
        try {
            // Call write during the click. Only release the plain text after validation.
            if(navigator.clipboard?.write && window.ClipboardItem) {
                const text=checked.then(()=>new Blob([raw],{type:'text/plain'}));
                await Promise.all([text,navigator.clipboard.write([new ClipboardItem({'text/plain':text})])]);
            } else {
                await checked;
                if(turn!==generation)return;
                await navigator.clipboard.writeText(raw);
            }
        } catch {
            await checked;
            if(turn===generation)copyManually(s,raw);
            return;
        }
        if(turn===generation){close();message(t('copied'));}
    }
    function pasteHelp(s,reason) {
        screen(t('paste'));
        const watch=new AbortController();
        stopWatching=()=>watch.abort();
        content.append(el('p','',reason),action(t('manual'),()=>manual(s)),
            action(t('retry'),()=>{resetScreen();return paste(s);},true));
        // A native paste gesture works even if the browser blocks programmatic reads.
        document.addEventListener('paste',event=>{
            if(!event.clipboardData)return;
            event.preventDefault();
            resetScreen();
            previewText(s,event.clipboardData.getData('text/plain')).catch(error);
        },{signal:watch.signal});
        return watch.signal;
    }
    async function previewText(s,raw) {
        let item;
        try {item=parse(raw);}
        catch(e){pasteHelp(s,e.message);return;}
        s.draft=raw;
        await preview(s,item);
    }
    async function paste(s,allowRetry=true) {
        const turn=generation;
        if(!navigator.clipboard?.readText){pasteHelp(s,t('readBlocked'));return;}
        // Start the read under the original user gesture. A permission prompt may
        // reject that read or return an empty string before focus comes back.
        let raw, lostFocus=!document.hasFocus();
        const blur=()=>{lostFocus=true;};
        window.addEventListener('blur',blur);
        try {raw=await navigator.clipboard.readText();}
        catch { /* Query the actual permission state below. */ }
        finally {window.removeEventListener('blur',blur);}
        if(turn!==generation)return;
        if(raw)return previewText(s,raw);
        const failure=raw===''?t('emptyClipboard'):t('readBlocked');
        if(!allowRetry){pasteHelp(s,failure);return;}
        let permission;
        try {permission=await navigator.permissions.query({name:'clipboard-read'});}
        catch { /* Some engines only signal the return of window focus. */ }
        if(turn!==generation)return;
        if(permission?.state==='denied'){pasteHelp(s,t('readBlocked'));return;}
        const canResume=()=>document.hasFocus() && !document.hidden &&
            (permission?.state==='granted' || (!permission && lostFocus));
        if(canResume())return paste(s,false);
        const waiting=permission?.state==='prompt' || !document.hasFocus();
        const signal=pasteHelp(s,waiting?t('awaitPermission'):failure);
        // An embedded browser may signal only blur/focus while its prompt is open.
        if(!permission)window.addEventListener('blur',blur,{signal});
        // Only this open request can resume. Closing or switching views releases all listeners.
        function resume() {
            if(signal.aborted)return;
            if(permission?.state==='denied'){pasteHelp(s,t('readBlocked'));return;}
            if(!canResume())return;
            resetScreen();
            paste(s,false).catch(error);
        }
        permission?.addEventListener?.('change',resume,{signal});
        window.addEventListener('focus',resume,{signal});
        document.addEventListener('visibilitychange',resume,{signal});
        const expiry=setTimeout(()=>pasteHelp(s,failure),30000);
        signal.addEventListener('abort',()=>clearTimeout(expiry),{once:true});
    }
    function download(item){
        const url=URL.createObjectURL(new Blob([stringify(item)],{type:'application/json'}));
        const a=el('a');a.href=url;a.download='nibbly-'+item.type+'.json';a.click();
        setTimeout(()=>URL.revokeObjectURL(url),2000);
    }
    function jsonEditor(item,open=false) {
        const details=el('details','nb-x-json');
        const area=el('textarea','nb-x-source');
        area.setAttribute('aria-label','JSON');area.value=stringify(item);area.spellcheck=false;
        details.open=open;
        details.append(el('summary','',t('json')),area);
        content.append(details);
        return area;
    }
    const identity=row=>row?{templateId:row.id,templateRevision:row.revision}:{};
    async function saveTemplate(s,item,row=null,canShare=null) {
        const selected=!row && item===s.item;
        const n=selected?workspace(s,'saveAs'):screen(t(row?'edit':'saveAs'));
        if(canShare===null)canShare=(await request('check',{json:JSON.stringify(item)})).share;
        if(n!==generation)return;
        const name=input('name',row?.name || (summary(item) || label(item.type)).slice(0,90));
        const description=input('description',row?.description || '');
        const tags=input('tags',row?.tags || '');
        const share=el('input');share.type='checkbox';share.checked=!!row?.shared;
        if(canShare){
            const check=el('label','nb-x-check');check.append(share,t('share'));content.append(check);
        }
        const json=jsonEditor(item);
        content.append(action(t('cancel'),selected?close:()=>library(s)), action(t('save'),async()=>{
            if (!name.value.trim()) {name.focus();return;}
            await request('save',{...identity(row),json:JSON.stringify(parse(json.value)),name:name.value,
                tags:tags.value,description:description.value,shared:share.checked?'1':'0'});
            if(n===generation){close();message(t('saved'));}
        },true));
        name.focus(); name.select();
    }
    async function library(s) {
        const n=workspace(s,'templates');
        const {items,share}=await request('library');
        if(n!==generation)return;
        const search=input('search');
        const filters=el('div','nb-x-filters');
        function filter(name,values){
            const a=el('select');a.setAttribute('aria-label',t(name));
            for(const [key,text] of values)a.add(new Option(text,key));
            a.onchange=render; filters.append(a);return a;
        }
        const scope=filter('all',[['',t('all')],['private',t('private')],['shared',t('shared')]]);
        const types=[...new Set(items.map(r=>r.element.type))];
        const type=filter('type',[['',t('type')],...types.map(key=>[key,label(key)])]);
        const languages=[...new Set(items.map(r=>r.element.language))];
        const lang=filter('languages',[['',t('languages')],...languages.map(key=>[key,key.toUpperCase()])]);
        const rows=el('div','nb-x-library');
        const file=el('input');file.type='file';file.accept='.json,application/json';file.hidden=true;
        file.onchange=async()=>{
            try {
                const f=file.files[0];if(!f)return;
                if(f.size>524288)throw Error(t('size'));
                const item=parse(await f.text());
                await request('check',{json:JSON.stringify(item)});
                await saveTemplate(s,item,null,share);
            } catch(e){error(e);}
            finally {file.value='';}
        };
        content.append(filters,rows,file,action(t('upload'),()=>file.click()));
        function render(){
            rows.replaceChildren();
            const match=row=>!s.parent?row.element.kind==='block':row.element.type===spec(s.parent).type;
            for (const row of items.slice().sort((a,b)=>Number(match(b))-Number(match(a)))) {
                const item=row.element;
                if ((scope.value && (scope.value==='shared')!==row.shared) || (type.value&&type.value!==item.type)
                    || (lang.value && lang.value!==item.language) ||
                    ![row.name,row.description,row.tags].join(' ').toLowerCase().includes(search.value.toLowerCase())) continue;
                const card=el('div','nb-x-card');
                card.append(el('strong','',row.name),el('p','',[
                    label(item.type), item.language.toUpperCase(),t(row.shared?'shared':'private'),
                    new Date(row.updated).toLocaleDateString()].join(' · ')));
                if(row.description||row.tags)card.append(el('p','',[row.description,row.tags].filter(Boolean).join(' · ')));
                const actions=el('div','nb-x-row');
                actions.append(action(t('apply'),()=>preview(s,item,row),true),action(t('download'),()=>download(item)));
                if(row.canEdit)actions.append(action(t('edit'),()=>saveTemplate(s,item,row,share)),action(t('delete'),async()=>{
                    if(!confirm(t('deleteConfirm')))return;
                    await request('delete',identity(row));await library(s);
                }));
                card.append(actions);rows.append(card);
            }
            if(!rows.childElementCount)rows.append(el('p','',t('empty')));
        }
        search.oninput=render;render();search.focus();
    }
    async function preview(s,item,row=null,duplicate=false) {
        const turn=generation, dest=JSON.stringify(target(s));
        const params={target:dest,json:JSON.stringify(item),...identity(row)};
        const result=await request('preview',params);
        if(turn!==generation)return;
        const n=screen(t(duplicate?'duplicate':'preview'));
        const card=el('div','nb-x-card');
        card.append(el('strong','',label(item.type)),el('p','',summary(item)));
        const asset=item.data.cover?.src || item.data.src || item.data.image;
        if(typeof asset==='string' && /^\/?assets\/images\//.test(asset)) {
            const img=el('img');img.alt='';img.src='/'+asset.replace(/^\//,'');card.prepend(img);
        }
        if(item.data.pdf?.href)card.append(el('p','',(item.data.pdf.text || 'PDF')+' · '+item.data.pdf.href));
        card.append(el('p','',[s.parent?label(s.parent):t(s.host.area.split('-')[0]),t('position')+' '+(s.at+1),
            t(item.data.hidden || s.sections[s.host.parent]?.hidden ? 'hidden':'visible')].join(' · ')));
        content.append(card);
        if(asset || item.data.pdf?.href || item.data.images?.length || item.data.data)content.append(el('p','',t('mediaReview')));
        if(result.wrap)content.append(el('p','nb-x-hint',t('wrap')));
        if(item.language!==s.host.lang)content.append(el('p','nb-x-hint',item.language.toUpperCase()+' · '+t('language')));
        const area=jsonEditor(item);
        const note=el('p','',t(s.host.immediate?'immediate':'draft'));
        content.append(note);
        const ok=action(t(duplicate?'duplicate':'apply'),async()=>{
            if(area.value!==stringify(item)) { await preview(s,parse(area.value),null,duplicate); return; }
            const checked=await request('preview',params);
            if(n!==generation)return;
            if(JSON.stringify(s.host.read())!==s.state)throw Error(t('changed'));
            const next=structuredClone(s.sections);
            listAt(next,s.host.parent).splice(s.at,0,checked.value);
            await s.host.commit(next,s.at,s.host.parent);
            if(n===generation)close();
            s.host.focus?.(s.at,s.host.parent);
            message(t('inserted'));
        },true);
        area.oninput=()=>{ok.textContent=t(area.value===stringify(item)?(duplicate?'duplicate':'apply'):'check');};
        content.append(action(t('cancel'),close),ok);
        if(row)content.append(action(t('back'),()=>library(s)));
        ok.focus();
    }
    const icons={
        duplicate:'<rect x="7" y="7" width="14" height="14" rx="2"/><path d="M3 16V5a2 2 0 0 1 2-2h11m-2 8v6m-3-3h6"/>',
        copy:'<rect x="8" y="8" width="13" height="13" rx="2"/><path d="M15 5V4a1 1 0 0 0-1-1H4a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h1"/>',
        paste:'<rect x="8" y="2" width="8" height="5" rx="1.5"/><path d="M8 4H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2h-2M9 12h6m-6 4h4"/>',
        json:'<path d="M9 3H7a2 2 0 0 0-2 2v4a3 3 0 0 1-3 3 3 3 0 0 1 3 3v4a2 2 0 0 0 2 2h2m6 0h2a2 2 0 0 0 2-2v-4a3 3 0 0 1 3-3 3 3 0 0 1-3-3V5a2 2 0 0 0-2-2h-2"/>'
    };
    async function run(key,getHost) {
        const s=snapshot(getHost());
        resetScreen();
        if(key==='json')return features.clipboard?manual(s):library(s);
        if(key==='copy')return copy(s);
        if(s.max!=null && s.count>=s.max)throw Error(t('full')+' '+s.count+' / '+s.max);
        if(key==='paste')return paste(s);
        if(!s.item)throw Error(t('unknown')+' ('+s.unavailable+')');
        return preview(s,s.item,null,true);
    }
    function buttons(getHost,classes='',insertOnly=false) {
        const group=el('span','nb-transfer-tools'+(insertOnly?' nb-transfer-insert':''));
        group.setAttribute('role','group');
        group.setAttribute('aria-label',t('actions'));
        group.contentEditable='false';
        function add(key,title=key) {
            const b=el('button','nb-transfer-trigger '+classes);
            b.type='button';
            b.dataset.transfer=key;
            b.innerHTML='<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'+icons[key]+'</svg>';
            b.title=t(title);
            if(insertOnly)b.append(b.title);
            if(classes.includes('overlay-btn'))b.dataset.editorTooltip=b.title;
            b.setAttribute('aria-label',b.title);
            if(key!=='copy')b.setAttribute('aria-haspopup','dialog');
            b.addEventListener('mousedown',e=>e.stopPropagation());
            b.onclick=e=>{
                e.preventDefault();e.stopPropagation();
                run(key,getHost).catch(error);
            };
            group.append(b);
        }
        if(!insertOnly && features.duplicate)add('duplicate');
        if(features.clipboard) {
            if(!insertOnly)add('copy');
            add('paste');
        }
        if(features.clipboard || features.templates)add('json',features.templates?(features.clipboard?'jsonTools':'library'):'manual');
        group.addEventListener('keydown',e=>{
            if(!features.clipboard || !(e.metaKey || e.ctrlKey) || e.altKey || e.shiftKey
                || !getSelection().isCollapsed || e.target.closest('input,textarea,select'))return;
            const key=e.key.toLowerCase();
            if(key!=='v' && (key!=='c' || insertOnly))return;
            e.preventDefault();e.stopPropagation();
            if(!e.repeat)run(key==='c'?'copy':'paste',getHost).catch(error);
        });
        return group;
    }
    // A copy in a child list has no ID of its own. Ask the save handler to
    // validate that parent as well, even after sorting the containing blocks.
    // A rerender or an undo can reconstruct every object in the editor.
    // Key by document as well as ID so a second page can reuse its IDs.
    const editedParents=new Map();
    function mark(sections,parent,owner) {
        if(parent==null || !sections[parent].id)return;
        if(!editedParents.has(owner))editedParents.set(owner,new Set());
        editedParents.get(owner).add(sections[parent].id);
    }
    function attach(form,sections,owner) {
        const ids=(sections||[]).filter(section=>editedParents.get(owner)?.has(section.id)).map(section=>section.id);
        if(ids.length)form.set('element_parents',JSON.stringify(ids));
    }
    window.NbElements={buttons,mark,attach};
})();
