<?php if (!defined('NIBBLY_DASHBOARD')) { http_response_code(404); exit; } ?>
            // The structure tree and the rendered menu share the same in-memory draft.
            let visual = null;
            const requested = new URLSearchParams(location.search);
            const embedded = window.parent !== window && requested.has('menuDesigner');
            let requestedOpened = false;
            function openRequested() {
                if (requestedOpened || !embedded) return;
                const d=defs.find(x=>x.visual && x.id===requested.get('menuDesigner'));
                if (!d) return;
                requestedOpened=true;
                const lang=requested.get('menuLang');
                if (lang && Object.hasOwn(d.languages,lang)) {
                    mf.lang=lang;
                    if(langSelect)langSelect.value=lang;
                    refreshAllMenus();
                }
                openVisual(d,true);
            }

            function openVisual(initial, editing) {
                if (visual) return;
                const id=initial.id, lang=mf.lang;
                const definition=()=>defs.find(d=>d.id===id);
                const parentMessage=event=>{if(embedded)window.parent.postMessage({nbMenu:event},location.origin);};
                let narrow=window.innerWidth<750, structure=editing && window.innerWidth>1180;
                let seq=0, doc=null, busy=false, source='', dragItem=null, saved=false, collapsed=false;
                let lastScroll=0;
                const view=document.createElement('dialog');
                view.className='mx-dialog mv-view';
                view.setAttribute('aria-label',msg('editMenu'));
                view.innerHTML=`
                    <header>
                        <div class="mv-title"><h3>${esc(labelOf(initial.label))}</h3>
                            <button type="button" class="mv-side" data-v="tree">${esc(msg('structure'))}</button></div>
                        <div class="mv-switch"><button type="button" data-v="desktop">Desktop</button>
                            <button type="button" data-v="mobile">${esc(msg('mobile'))}</button></div>
                        <div class="mv-tools">
                            <button type="button" data-v="mode"></button>
                            <button type="button" class="btn btn-primary btn-sm" data-v="save">${esc(tr('save'))}</button>
                            <button type="button" data-v="close" aria-label="${esc(t('btn.close'))}">×</button></div>
                    </header>
                    <div class="mv-body">
                        <aside class="mv-tree"></aside>
                        <div class="mv-stage"><div class="mv-sheet">
                            <iframe sandbox="allow-same-origin" referrerpolicy="no-referrer" title="${esc(t('icons.preview'))}"></iframe>
                        </div></div>
                    </div>
                    <footer><span class="mv-hint"></span><span class="mv-message" role="status"></span></footer>`;
                const ui=s=>view.querySelector(s), control=a=>ui('[data-v="'+a+'"]');
                const stage=ui('.mv-stage'), tree=ui('.mv-tree'), frame=ui('iframe'), sheet=ui('.mv-sheet');
                const anchor=document.createComment('menu structure');
                host.before(anchor);
                tree.append(host);
                document.body.append(view);
                view.showModal();
                const current=()=>selected.get(key(definition()));
                const active=()=>model(definition()).areas.find(a=>a.uid===current());
                const message=(text,error=false)=>{
                    ui('.mv-message').textContent=text;
                    ui('.mv-message').classList.toggle('mv-error',error);
                };
                function sync() {
                    view.classList.toggle('mv-editing',editing);
                    tree.hidden=!editing || !structure;
                    control('tree').hidden=!editing;
                    control('tree').setAttribute('aria-pressed',String(structure));
                    control('mode').textContent=editing?t('icons.preview'):msg('visual');
                    control('desktop').setAttribute('aria-pressed',String(!narrow));
                    control('mobile').setAttribute('aria-pressed',String(narrow));
                    control('save').hidden=!editing;
                    control('save').disabled=!isDirty() || busy;
                    ui('.mv-hint').textContent=editing?msg('visualHint'):'';
                    for (const section of host.querySelectorAll('[data-mx-menu]')) section.hidden=section.dataset.mxMenu!==id;
                    if(doc)doc.body.classList.toggle('nb-design',editing && !busy);
                    fit();
                }
                // Set a real viewport for media queries. Scale the sheet only when space is limited.
                function fit(){
                    const available=stage.clientWidth-24;
                    if(available<=0)return;
                    const width=narrow?390:Math.max(1366,available);
                    const scale=Math.min(1,available/width);
                    const height=Math.max(narrow?844:760,Math.floor((stage.clientHeight-24)/scale));
                    frame.style.width=width+'px';
                    frame.style.height=height+'px';
                    frame.style.transform='scale('+scale+')';
                    sheet.style.width=Math.floor(width*scale)+'px';
                    sheet.style.height=Math.ceil(height*scale)+'px';
                    if(doc)position();
                }
                const observer=new ResizeObserver(fit);
                observer.observe(stage);

                // Renderers mark each placement by immutable ID. No matching by text or URL.
                function position(){
                    for (const el of doc.querySelectorAll('[data-nb-area]')){
                        const open=!collapsed && el.dataset.nbArea===current();
                        if(el.dataset.nbOpen)el.classList.toggle(el.dataset.nbOpen,open);
                        const toggle=el.querySelector('[data-nb-toggle]');
                        if(toggle)toggle.setAttribute('aria-expanded',String(open));
                        const panel=el.querySelector('[data-nb-dropdown]');
                        if(!panel)continue;
                        panel.hidden=!open;
                        if(!open || !panel.getClientRects().length)continue;
                        const link=el.querySelector('a');
                        if(!link || !panel.hasAttribute('data-nb-align'))continue;
                        panel.style.removeProperty('--nb-offset');
                        const r=panel.getBoundingClientRect(), l=link.getBoundingClientRect();
                        const offset=Math.round(r.left<12?12-r.left:Math.min(0,doc.documentElement.clientWidth-12-r.right));
                        panel.style.setProperty('--nb-offset',offset+'px');
                        panel.style.setProperty('--nb-arrow',Math.round(l.left+l.width/2-r.left-offset)+'px');
                    }
                }
                function select(predicate){
                    const d=definition(), a=model(d).areas.find(predicate);
                    if(!a)return;
                    collapsed=false;
                    if(current()!==a.uid){
                        selected.set(key(d),a.uid);
                        render();
                        tree.scrollTop=0;
                    }
                    if(doc)position();
                    sync();
                }
                function itemAt(node) {
                    const el=node.closest('[data-nb-link],[data-nb-group],[data-nb-panel],[data-nb-area]');
                    if(!el)return;
                    const kind=['link','group','panel','area'].find(k=>el.hasAttribute('data-nb-'+k));
                    const d=definition(), uid=el.getAttribute('data-nb-'+kind);
                    const owner=el.closest('[data-nb-area]')?.dataset.nbArea;
                    const a=model(d).areas.find(x=>x.uid===owner);
                    if(!a)return;
                    const groupId=(kind==='panel'?el.querySelector('[data-nb-group]'):el.closest('[data-nb-group]'))?.dataset.nbGroup;
                    const panel=groupId?a.panels.find(p=>p.groups.includes(groupId)):null;
                    const pos=locate(d,kind,kind==='panel'?panel?.uid:uid,panel?.uid);
                    if(pos)return {el,d,kind,pos};
                }
                function attach(){
                    const html=frame.contentDocument;
                    if(!html?.body || !html.querySelector('[data-nb-stage]'))return;
                    // WebKit blocks host event listeners in a scriptless sandbox. In that engine
                    // let the parent handle events while the preview CSP still forbids all scripts.
                    if(!frame.sandbox.contains('allow-scripts')){
                        let received=false;
                        html.addEventListener('nb-detect',()=>{received=true;},{once:true});
                        html.dispatchEvent(new Event('nb-detect'));
                        if(!received){
                            frame.sandbox.add('allow-scripts');
                            frame.srcdoc=source;
                            return;
                        }
                    }
                    doc=html;
                    let highlight=null;
                    const mark=el=>{
                        highlight?.removeAttribute('data-nb-hover');
                        highlight=el;
                        el?.setAttribute('data-nb-hover','');
                    };
                    let down=null, suppressClick=false;
                    const pick=e=>{
                        e.preventDefault();
                        if(suppressClick){suppressClick=false;return;}
                        if(busy)return;
                        const item=itemAt(e.target);
                        if(!item)return;
                        const {kind,d,pos}=item;
                        if(kind==='area'){
                            const different=current()!==pos.a.uid;
                            if(!different && (e.target.closest('[data-nb-toggle]') || (!editing && narrow))){
                                collapsed=!collapsed;position();return;
                            }
                            select(a=>a===pos.a);
                            if(different && pos.a.panels.length || e.target.closest('[data-nb-toggle]'))return;
                        }
                        if(editing)edit(d,kind,pos);
                    };
                    html.addEventListener('click',pick,true);
                    html.addEventListener('auxclick',e=>e.preventDefault(),true);
                    html.addEventListener('submit',e=>e.preventDefault(),true);
                    html.addEventListener('mouseover',e=>{
                        const item=itemAt(e.target);
                        if(!editing && !narrow && item?.kind==='area' && current()!==item.pos.a.uid)select(a=>a===item.pos.a);
                        mark(editing && !dragItem?item?.el:null);
                    });
                    html.addEventListener('mouseout',e=>{if(!e.relatedTarget)mark(null);});
                    html.addEventListener('keydown',e=>{
                        if(e.key==='Escape'){e.preventDefault();closeView();return;}
                        if(!editing || busy)return;
                        const item=itemAt(e.target);
                        if(!item)return;
                        if(e.key==='Enter'||e.key===' '){pick(e);return;}
                        if(!e.altKey || !['ArrowUp','ArrowDown','ArrowLeft','ArrowRight'].includes(e.key))return;
                        e.preventDefault();
                        const {pos,kind,d}=item;
                        const n=pos.list.indexOf(kind==='group'?pos.g.uid:pos.row)+(['ArrowUp','ArrowLeft'].includes(e.key)?-1:1);
                        if(n>=0 && n<pos.list.length)move(d,kind,pos,{list:pos.list},n);
                    });
                    for(const el of html.querySelectorAll('[data-nb-area],[data-nb-group],[data-nb-panel],[data-nb-link]')){
                        el.draggable=false;
                        if(!el.matches('a,button'))el.tabIndex=0;
                    }
                    // Pointer coordinates stay within the scaled site viewport. Suppress the
                    // browser's native URL drag and do not intercept touch scrolling.
                    html.addEventListener('dragstart',e=>e.preventDefault());
                    html.addEventListener('pointerdown',e=>{
                        suppressClick=false;
                        if(!editing || busy || e.button!==0 || e.pointerType==='touch')return;
                        const item=itemAt(e.target);
                        if(item)down={item,x:e.clientX,y:e.clientY,id:e.pointerId};
                    });
                    const destination=e=>{
                        if(!dragItem)return;
                        const {d,kind,pos}=dragItem;
                        const hit=e.target.closest('[data-nb-'+kind+']');
                        const other=itemAt(hit || e.target);
                        if(!other || other.pos.row===pos.row)return;
                        const options=choices(d,kind,pos);
                        if(!hit){
                            if(kind!=='link' || !other.pos.g)return;
                            const to=options.find(o=>o.list===other.pos.g.links);
                            return to && {to,index:to.list.length,el:other.el};
                        }
                        const to=options.find(o=>o.list===other.pos.list && (!o.a || o.a===other.pos.a));
                        if(!to)return;
                        const r=hit.getBoundingClientRect();
                        // Links may also sit side by side: compare with the neighbouring link of the same group.
                        const links=kind==='link'?[...hit.closest('[data-nb-group]')?.querySelectorAll('[data-nb-link]') || []]:[];
                        const near=links[links.indexOf(hit)+1] || links[links.indexOf(hit)-1];
                        const row=!!near && Math.abs(near.getBoundingClientRect().top-r.top)<4;
                        const after=(['area','panel'].includes(kind) && !narrow) || row ? e.clientX>r.left+r.width/2 : e.clientY>r.top+r.height/2;
                        let index=to.list.indexOf(kind==='group'?other.pos.g.uid:other.pos.row)+Number(after);
                        if(to.list===pos.list && pos.list.indexOf(kind==='group'?pos.g.uid:pos.row)<index)index--;
                        return {to,index,el:hit};
                    };
                    const hitAt=e=>{
                        const target=html.elementFromPoint(e.clientX,e.clientY);
                        return target && destination({target,clientX:e.clientX,clientY:e.clientY});
                    };
                    const release=()=>{
                        down=null;dragItem=null;
                        html.body.removeAttribute('data-nb-dragging');mark(null);
                    };
                    html.addEventListener('pointermove',e=>{
                        if(!down || e.pointerId!==down.id)return;
                        if(!(e.buttons&1)){release();return;}
                        if(!dragItem){
                            if(Math.hypot(e.clientX-down.x,e.clientY-down.y)<5)return;
                            dragItem=down.item;
                            html.body.setPointerCapture(e.pointerId);
                            html.body.setAttribute('data-nb-dragging','');
                        }
                        mark(hitAt(e)?.el);
                    });
                    html.addEventListener('pointerup',e=>{
                        if(!down || e.pointerId!==down.id)return;
                        if(dragItem){
                            suppressClick=true;
                            const hit=hitAt(e);
                            if(hit)move(dragItem.d,dragItem.kind,dragItem.pos,hit.to,hit.index);
                        }
                        release();
                    });
                    html.addEventListener('pointercancel',release);
                    sync();
                    const scroller=html.querySelector('[data-nb-scroll]');
                    if(scroller)scroller.scrollTop=lastScroll;
                    html.fonts.ready.then(()=>{if(doc===html)position();});
                }
                frame.addEventListener('load',attach);
                async function refresh(){
                    const token=++seq, d=definition();
                    sync();
                    message(tr('loading'));
                    try {
                        const {result}=await post({action:'save-menus-footer',revisions:JSON.stringify(mf.state.revisions),
                            payload:JSON.stringify({previewMega:true,renderMenu:true,megaMenus:{[id]:{[lang]:model(d)}}})});
                        if(token!==seq || !view.open)return;
                        if(!result.success)throw Error(result.message || t('toast.error'));
                        const html=result.data.documents?.[id]?.[lang];
                        if(!html)throw Error(msg('invalid'));
                        // Only accept static, site-rendered markup. Keep CSS and the same DOM
                        // hierarchy but remove active content and navigation before mounting.
                        const page=new DOMParser().parseFromString(html,'text/html');
                        page.querySelectorAll('script,base,meta,iframe,object,embed,frame,link:not([rel=stylesheet])').forEach(el=>el.remove());
                        for(const el of page.querySelectorAll('*')){
                            for(const attr of [...el.attributes]){
                                if(/^on|^formaction$|^action$|^target$|^srcdoc$|^ping$/i.test(attr.name))el.removeAttribute(attr.name);
                            }
                            if(el.matches('a,area'))el.setAttribute('href','#');
                        }
                        if(!page.body.hasAttribute('data-nb-stage'))throw Error(msg('invalid'));
                        source=`<!doctype html><html lang="${esc(lang)}"><head><meta charset="utf-8">
                            <meta http-equiv="Content-Security-Policy" content="default-src 'none'; script-src 'none'; style-src 'self' 'unsafe-inline'; font-src 'self' data:; img-src 'self' data:; base-uri 'none'; form-action 'none'">
                            <style>*{transition:none!important;animation:none!important}
                            .nb-design {user-select:none;-webkit-user-select:none}
                            .nb-design [data-nb-hover]{outline:2px solid #1460df!important;outline-offset:1px;cursor:pointer}
                            .nb-design [data-nb-hover] a{cursor:pointer}
                            .nb-design[data-nb-dragging] *{cursor:grabbing!important}
                            .nb-design[data-nb-dragging] [data-nb-hover]{background:#e2eeff!important}
                            </style>${page.head.innerHTML}</head>${page.body.outerHTML}</html>`;
                        lastScroll=doc?.querySelector('[data-nb-scroll]')?.scrollTop || 0;
                        doc=null;
                        frame.srcdoc=source;
                        message(isDirty()?tr('unsaved'):saved?tr('saved'):'');
                    } catch(error) {
                        if(token!==seq)return;
                        frame.removeAttribute('srcdoc');doc=null;
                        message(error.message,true);structure=true;sync();
                    }
                }
                function closeView(){
                    if(busy)return;
                    if(embedded && isDirty() && !window.confirm(tr('leave_confirm')))return;
                    view.close();
                }
                view.addEventListener('cancel',e=>{e.preventDefault();closeView();});
                view.addEventListener('close',()=>{
                    ++seq;observer.disconnect();
                    anchor.replaceWith(host);view.remove();visual=null;
                    render();scheduleSaveBar();
                    if(embedded)parentMessage(saved?'saved':'close');
                },{once:true});
                control('close').onclick=closeView;
                control('tree').onclick=()=>{structure=!structure;sync();};
                control('mode').onclick=()=>{
                    editing=!editing;
                    if(editing && window.innerWidth>1180)structure=true;
                    sync();
                };
                control('desktop').onclick=()=>{narrow=false;sync();};
                control('mobile').onclick=()=>{narrow=true;sync();};
                control('save').onclick=async()=>{
                    if(busy || !isDirty())return;
                    busy=true;tree.inert=true;frame.inert=true;sync();
                    try{
                        await save();
                        if(!isDirty()){saved=true;refresh();}
                        else if(mf.conflict && !embedded)view.close();
                        else if(statusEl.classList.contains('mf-status--error'))message(statusEl.textContent,true);
                    }finally{busy=false;tree.inert=false;frame.inert=false;sync();}
                };
                visual={refresh,select};
                parentMessage('ready');
                refresh();
            }

