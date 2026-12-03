<?php if (!defined('NIBBLY_DASHBOARD')) { http_response_code(404); exit; } ?>
/* Rubric navigation is a view over the same identities used by the public site. */
const PageDirectory = (() => {
    let state; try { state=JSON.parse(sessionStorage.getItem('nb-page-directory')||'null'); } catch (_) {}
    state=Object.assign({section:null,deep:false,type:'',globalSearch:false,open:[],scroll:0},state||{});
    const nodes=()=> (pageListCache?.directory||[]).filter(n=>n.lang===document.getElementById('pageListLang').value);
    const find=id=>nodes().find(n=>n.id===id);
    const children=id=>nodes().filter(n=>n.parent===id||n.relatedParents.includes(id));
    const isFolder=n=>!!n&&n.slug!=='home'&&nodes().some(child=>child.parent===n.id&&child.id!==n.id);
    function ancestors(id) { const out=[],seen=new Set();let n=find(id);while(n&&!seen.has(n.id)){seen.add(n.id);out.unshift(n);n=find(n.parent);}return out; }
    function within(n,id,deep) { return n.parent===id||n.relatedParents.includes(id)||(deep&&(ancestors(n.parent).some(a=>a.id===id)||n.relatedParents.some(p=>ancestors(p).some(a=>a.id===id)))); }
    function matches(info, search=true) {
        const n=info?.directory;if(!n)return true;
        if(state.type&&n.contentType!==state.type)return false;
        if(state.section&&!(search&&state.globalSearch&&pageListSearchQuery)){
            if(isFolder(find(state.section))?!within(n,state.section,true):n.id!==state.section)return false;
        }
        return true;
    }
    function remember() { state.query=pageListSearchRaw;state.status=pageStatusFilter;state.scope=pageListSearchScope;state.sort=pageListSortField;state.direction=pageListSortDir;state.pagination=dashboardListPages.pages;state.scroll=window.scrollY;sessionStorage.setItem('nb-page-directory',JSON.stringify(state)); }
    function select(id) { state.section=id;state.scroll=0;dashboardListPages.pages=1;pageListSearchQuery='';pageListSearchRaw='';pageListContentMatches=null;document.getElementById('pageListSearch').value='';state.type='';if(!id||!isFolder(find(id)))pageStatusFilter='all';if(!id)state.globalSearch=false;state.open=[...new Set([...state.open,...ancestors(id).slice(0,-1).map(n=>n.id)])];remember();rerenderPageList(); }
    function button(text,action,parent,cls='') {const b=document.createElement('button');b.type='button';b.textContent=text;b.className=cls;b.onclick=action;parent.append(b);return b;}
    function chevron(control) {
        control.innerHTML='<svg class="nb-directory-chevron" viewBox="0 0 16 16" width="16" height="16" aria-hidden="true" focusable="false"><path d="m6 3 5 5-5 5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    }
    function render() {
        const all=nodes();
        if(state.section===null)state.section='';
        if(state.section&&!find(state.section))state.section='';
        const container=document.getElementById('pageListContainer');let layout=document.getElementById('pageDirectoryLayout');
        if(!layout){
            layout=document.createElement('div');layout.id='pageDirectoryLayout';layout.className='nb-directory-layout';
            const nav=document.createElement('nav');nav.id='pageDirectoryTree';nav.className='nb-directory-tree';nav.setAttribute('aria-label',t('directory.rubrics'));
            const main=document.createElement('div');main.className='nb-directory-main';
            [...container.children].forEach(c=>main.append(c));layout.append(nav,main);container.append(layout);
            const filters=document.createElement('div');filters.className='nb-directory-status';
            const links=main.querySelector('#pageFilterLinks');links.before(filters);filters.append(links);
            const summary=document.createElement('span');summary.id='pageDirectorySummary';filters.append(summary);
            const actions=main.querySelector('.nb-filter-bar__actions');
            const search=document.createElement('div');search.className='nb-directory-search';
            search.append(actions.querySelector('.page-list-search'),actions.querySelector('.segmented'));actions.append(search);
        }
        const nav=document.getElementById('pageDirectoryTree'),navScroll=nav.scrollTop;nav.replaceChildren();
        const heading=document.createElement('h3');heading.textContent=t('directory.rubrics');nav.append(heading);
        button(t('directory.all')+' ('+all.length+')',()=>select(''),nav,state.section===''?'is-current':'');
        const shortcuts=document.createElement('div');shortcuts.className='nb-directory-shortcuts';nav.append(shortcuts);
        all.filter(n=>n.shortcut).forEach(n=>button(n.label+' ('+children(n.id).length+')',()=>select(n.id),shortcuts,state.section===n.id?'is-current':''));
        const root=all.find(n=>n.slug==='home');
        const treeActions=document.createElement('div');treeActions.className='nb-directory-tree-actions';treeActions.setAttribute('role','group');treeActions.setAttribute('aria-label',t('directory.toggle_all'));nav.append(treeActions);
        for(const [action,label] of [['expand',t('directory.expand_all')],['collapse',t('directory.collapse_all')]]){
            const control=button(label,()=>{
                const parents=new Set(all.map(n=>n.parent).filter(Boolean));
                state.open=action==='expand'?all.filter(n=>n!==root&&parents.has(n.id)).map(n=>n.id):[];
                remember();render();
                document.querySelector('[data-directory-action="'+action+'"]')?.focus({preventScroll:true});
            },treeActions);
            control.dataset.directoryAction=action;
        }
        const treeList=document.createElement('ul');treeList.className='nb-directory-list';nav.append(treeList);
        const branch=(n,depth,seen,parentList)=>{
            if(seen.has(n.id))return;const next=new Set(seen);next.add(n.id);
            // Every primary child belongs to the same level, including leaf pages.
            // Home's children are displayed alongside Home at the top level.
            const nested=n===root?[]:all.filter(c=>c.parent===n.id&&!next.has(c.id));
            const item=document.createElement('li');parentList.append(item);
            const row=document.createElement('div');row.className='nb-directory-branch';row.style.setProperty('--depth',depth);item.append(row);
            const isOpen=state.open.includes(n.id)||n===root;
            let group;
            if(nested.length){
                group=document.createElement('ul');group.className='nb-directory-list';group.id='directory-children-'+n.id;group.hidden=!isOpen;item.append(group);
                const toggle=button('',()=>{
                    state.open=isOpen?state.open.filter(id=>id!==n.id):[...state.open,n.id];remember();render();
                    document.querySelector('[data-directory-toggle="'+n.id+'"]')?.focus({preventScroll:true});
                },row,'nb-directory-toggle');
                chevron(toggle);toggle.dataset.directoryToggle=n.id;
                toggle.setAttribute('aria-label',t('directory.toggle',{label:n.label}));toggle.setAttribute('aria-expanded',String(isOpen));toggle.setAttribute('aria-controls',group.id);
            } else {const spacer=document.createElement('span');spacer.className='nb-directory-spacer';spacer.setAttribute('aria-hidden','true');row.append(spacer);}
            const b=button(n.label+(nested.length?' ('+nested.length+')':''),()=>{
                select(n.id);
                document.querySelector('[data-directory-branch="'+n.id+'"]')?.focus({preventScroll:true});
            },row,'nb-directory-link'+(state.section===n.id?' is-current':''));
            b.dataset.directoryBranch=n.id;
            b.title=b.textContent;
            const label=document.createElement('span');label.className='nb-directory-label';label.textContent=b.textContent;
            const entryIcon=document.createElement('span');entryIcon.className='nb-directory-entry-icon';entryIcon.setAttribute('aria-hidden','true');entryIcon.innerHTML=icon(nested.length?'folder':'file',14);
            b.replaceChildren(entryIcon,label);
            if(state.section===n.id){b.setAttribute('aria-current','location');row.classList.add('is-selected');}
            if(isOpen)nested.sort((a,b)=>a.order-b.order||a.label.localeCompare(b.label,document.getElementById('pageListLang').value)).forEach(c=>branch(c,depth+1,next,group));
        };
        const roots=all.filter(n=>!n.parent||!find(n.parent)||n.parent===root?.id).sort((a,b)=>(a===root?-1:b===root?1:a.order-b.order));
        const grouped=new Set();
        const renderGroup=(label,items)=>{
            if(!items.length)return;
            const group=document.createElement('li');group.className='nb-directory-group';
            const title=document.createElement('h4');title.textContent=label;group.append(title);
            const list=document.createElement('ul');list.className='nb-directory-list';group.append(list);treeList.append(group);
            items.forEach(n=>{grouped.add(n.id);branch(n,0,new Set(),list);});
        };
        const groups=pageListCache.directoryGroups||[];
        groups.forEach(group=>renderGroup(group.label,group.pages.map(id=>roots.find(n=>n.id===id)).filter(n=>n&&!grouped.has(n.id))));
        const remaining=roots.filter(n=>!grouped.has(n.id));
        if(groups.length)renderGroup(t('directory.other'),remaining);
        else remaining.forEach(n=>branch(n,0,new Set(),treeList));
        nav.scrollTop=navScroll;
        container.querySelector('.nb-directory-controls')?.remove();
        container.querySelector('.nb-directory-search-limit')?.remove();
        container.querySelector('.nb-directory-edit')?.remove();
        const current=find(state.section);
        let context=document.getElementById('pageDirectoryContext');
        if(!context){context=document.createElement('div');context.id='pageDirectoryContext';context.className='nb-directory-context';document.getElementById('pageListTable').closest('.page-list-table-wrap').before(context);context.append(document.getElementById('pageListFooterTop'));}
        context.querySelector('.nb-directory-trail')?.remove();
        const trail=document.createElement('nav');trail.className='nb-directory-trail';trail.setAttribute('aria-label',t('directory.view'));context.prepend(trail);
        const reset=()=>{select('');document.querySelector('#pageDirectoryContext .nb-directory-trail button')?.focus();};
        const allButton=button(t('directory.all'),reset,trail);
        if(!current)allButton.setAttribute('aria-current','location');
        ancestors(state.section).filter(n=>n.slug!=='home'||n.id===state.section).forEach(n=>{
            const separator=document.createElement('span');separator.textContent='›';separator.setAttribute('aria-hidden','true');trail.append(separator);
            if(n.id===state.section){const label=document.createElement('span');label.textContent=n.label;label.setAttribute('aria-current','location');trail.append(label);}
            else button(n.label,()=>select(n.id),trail);
        });
        const h=container.querySelector('.page-list-header h2');h.textContent=current?.label||t('directory.all');
        const newButton=container.querySelector('.page-list-header-actions button');newButton.textContent=pageListCache.contentTypes?.[current?.childType]?.newLabel||t('directory.new_page');
        if(current)button(isFolder(current)?t('directory.edit_section'):t('directory.edit_page'),()=>openPageFromList(current.lang,current.slug),container.querySelector('.page-list-header-left'),'btn btn-secondary btn-sm nb-directory-edit');
        const controls=document.createElement('div');controls.className='nb-directory-controls';container.querySelector('.nb-filter-bar__actions').prepend(controls);
        if(current){
            const wrap=document.createElement('label');wrap.className='nb-directory-search-limit';
            const input=document.createElement('input');input.type='checkbox';input.checked=!state.globalSearch;
            input.onchange=()=>{state.globalSearch=!input.checked;dashboardListPages.pages=1;remember();rerenderPageList();container.querySelector('.nb-directory-search-limit input')?.focus({preventScroll:true});};
            const label=document.createElement('span');label.append(document.createTextNode(t('directory.limit_line1')),document.createElement('br'),document.createTextNode(t('directory.limit_line2')));
            wrap.append(input,label);container.querySelector('.nb-directory-search .segmented').before(wrap);
        }
        const typeLabel=document.createElement('label');typeLabel.textContent=t('directory.type')+' ';const type=document.createElement('select');type.setAttribute('aria-label',t('directory.filter_type'));type.add(new Option(t('directory.all_types'),''));
        Object.entries(pageListCache.contentTypes||{}).forEach(([key,def])=>type.add(new Option(def.label,key)));type.value=state.type;type.onchange=()=>{state.type=type.value;dashboardListPages.pages=1;remember();rerenderPageList();};typeLabel.append(type);controls.append(typeLabel);
    }
    function decorate(row, info, depth=0, context='') {
        const n=info.directory;
        const type=document.createElement('td');type.className='page-list-cell-type';type.textContent=pageListCache.contentTypes?.[n?.contentType]?.label||t('directory.page');row.append(type);
        if(!n)return;
        if(n.relatedParents.includes(state.section)){const note=document.createElement('small');note.className='nb-directory-meta';note.textContent=t('directory.related_note');type.append(note);}
        row.style.setProperty('--directory-depth',Math.min(depth,6));
        row.dataset.directoryId=n.id;
        row.dataset.directoryDepth=depth;
        if(depth)row.classList.add('nb-directory-child-row');
        if(context){const trail=document.createElement('small');trail.className='nb-directory-row-context';trail.textContent=context;row.querySelector('.page-list-cell-title').prepend(trail);}

    }
    // Keep sibling sorting, but always render a page immediately before its descendants.
    // When filters remove a parent, retain its path as context on the matching child.
    function outline(pages, lang) {
        const byId=new Map(), groups=new Map(), result=[], seen=new Set();
        pages.forEach(page=>{const n=page.languages[lang]?.directory;if(n)byId.set(n.id,page);});
        const parentOf=n=>find(n.parent)?.slug==='home'?'':byId.has(n.parent)?n.parent:(n.relatedParents||[]).find(id=>byId.has(id)&&id===state.section)||'';
        pages.forEach(page=>{const n=page.languages[lang]?.directory,p=n?parentOf(n):'';if(!groups.has(p))groups.set(p,[]);groups.get(p).push(page);});
        const visit=(page,depth)=>{
            if(seen.has(page))return;seen.add(page);
            const n=page.languages[lang]?.directory;
            const context=n&&!depth&&n.parent&&n.parent!==state.section&&find(n.parent)?.slug!=='home'?ancestors(n.parent).map(a=>a.label).join(' › '):'';
            result.push({page,depth,context});
            if(n)(groups.get(n.id)||[]).forEach(child=>visit(child,depth+1));
        };
        const roots=groups.get('')||[];
        roots.filter(page=>page.languages[lang]?.directory?.slug==='home').forEach(page=>visit(page,0));
        roots.forEach(page=>visit(page,0));
        pages.forEach(page=>{if(!seen.has(page))visit(page,0);});
        return result;
    }

    // Reuse the native select as the value/event contract; the bounded chooser presents
    // short labels, a navigable hierarchy and search instead of huge breadcrumb options.
    function enhanceParentSelect(select, mode='id') {
        if(!select||select.dataset.directoryPicker)return;
        select.dataset.directoryPicker='true';select.setAttribute('data-native-select','');select.hidden=true;
        const label=select.closest('label');
        if(label){const group=document.createElement('div');group.className=label.className+' nb-directory-field';while(label.firstChild)group.append(label.firstChild);label.replaceWith(group);}
        const wrapper=document.createElement('div');wrapper.className='nb-parent-picker';select.after(wrapper);
        const trigger=button('',()=>setOpen(panel.hidden),wrapper,'nb-parent-picker__trigger');
        trigger.setAttribute('aria-expanded','false');trigger.dataset.chooseLabel=t('directory.choose');
        const panel=document.createElement('div');panel.className='nb-parent-picker__panel';panel.hidden=true;panel.id=select.id+'-choices';wrapper.append(panel);trigger.setAttribute('aria-controls',panel.id);
        const search=document.createElement('input');search.type='search';search.placeholder=t('directory.find_placeholder');search.setAttribute('aria-label',t('directory.find'));panel.append(search);
        const list=document.createElement('div');list.className='nb-parent-picker__list';panel.append(list);
        const available=[...select.options].map(option=>({value:option.value,node:nodes().find(n=>mode==='id'?n.id===option.value:n.slug===option.value),label:option.textContent.trim()}));
        const mapped=new Map(available.filter(o=>o.node).map(o=>[o.node.id,o]));
        const selected=()=>available.find(o=>o.value===select.value);
        const expanded=new Set(ancestors(selected()?.node?.id).map(n=>n.id));
        const trail=o=>o.node?ancestors(o.node.parent).map(n=>n.label).join(' › '):'';
        function refreshLabel(){
            const o=selected();trigger.replaceChildren();
            const title=document.createElement('span');title.textContent=o?.node?.label||o?.label||t('directory.choose_parent');trigger.append(title);
            const path=trail(o||{});if(path){const small=document.createElement('small');small.textContent=path;trigger.append(small);}
            trigger.setAttribute('aria-label',t('directory.parent')+': '+(o?.node?.label||o?.label||t('directory.none')));
        }
        function choose(o){select.value=o.value;select.dispatchEvent(new Event('change',{bubbles:true}));refreshLabel();setOpen(false);trigger.focus();}
        function renderChoices(){
            list.replaceChildren();const query=normalizePageListSearchValue(search.value);
            const sorted=[...available].sort((a,b)=>(a.node?.label||a.label).localeCompare(b.node?.label||b.label,document.getElementById('pageListLang').value));
            const added=new Set();
            function row(o,depth){
                if(added.has(o.value))return;added.add(o.value);
                const item=document.createElement('div');item.className='nb-parent-picker__row';item.style.setProperty('--depth',depth);list.append(item);
                const nested=o.node?sorted.filter(c=>c.node?.parent===o.node.id):[];
                if(nested.length&&!query){const toggle=button('',()=>{expanded.has(o.node.id)?expanded.delete(o.node.id):expanded.add(o.node.id);renderChoices();list.querySelector('[data-toggle="'+o.node.id+'"]')?.focus();},item,'nb-parent-picker__toggle');chevron(toggle);toggle.dataset.toggle=o.node.id;toggle.setAttribute('aria-label',t('directory.children',{label:o.node.label}));toggle.setAttribute('aria-expanded',String(expanded.has(o.node.id)));}
                else {const spacer=document.createElement('span');spacer.className='nb-parent-picker__spacer';item.append(spacer);}
                const pick=button('',()=>choose(o),item,'nb-parent-picker__option');pick.dataset.value=o.value;
                const title=document.createElement('span');title.textContent=o.node?.label||o.label;pick.append(title);
                pick.title=[title.textContent,trail(o)].filter(Boolean).join(' — ');
                if(query&&trail(o)){const small=document.createElement('small');small.textContent=trail(o);pick.append(small);}
                if(o.value===select.value){pick.classList.add('is-selected');pick.setAttribute('aria-current','true');item.classList.add('is-selected');}
                if(!query&&o.node&&expanded.has(o.node.id))nested.forEach(child=>row(child,depth+1));
            }
            if(query)sorted.filter(o=>normalizePageListSearchValue((o.node?.label||o.label)+' '+trail(o)).includes(query)).forEach(o=>row(o,0));
            else sorted.filter(o=>!o.node||!mapped.has(o.node.parent)).forEach(o=>row(o,0));
            if(!list.children.length){const empty=document.createElement('p');empty.textContent=t('directory.empty');list.append(empty);}
        }
        function setOpen(open){panel.hidden=!open;trigger.setAttribute('aria-expanded',String(open));if(open){search.value='';renderChoices();const current=list.querySelector('.is-selected');if(current)list.scrollTop=current.offsetTop-list.offsetTop-list.clientHeight/2;search.focus({preventScroll:true});}}
        search.addEventListener('input',renderChoices);
        wrapper.addEventListener('keydown',event=>{if(event.key==='Escape'&&!panel.hidden){event.preventDefault();event.stopPropagation();setOpen(false);trigger.focus();}else if(event.key==='ArrowDown'&&event.target===search){event.preventDefault();list.querySelector('button')?.focus();}});
        wrapper.addEventListener('focusout',()=>setTimeout(()=>{if(wrapper.isConnected&&!wrapper.contains(document.activeElement))setOpen(false);},0));
        select.addEventListener('change',refreshLabel);refreshLabel();
    }
    function options(selected='',exclude='') {
        const valid=nodes().filter(n=>!exclude||!ancestors(n.id).some(a=>a.id===exclude));
        return '<option value="">'+escapeHtml(t('directory.no_parent'))+'</option>'+valid.map(n=>'<option value="'+escapeHtml(n.id)+'"'+(n.id===selected?' selected':'')+'>'+escapeHtml(ancestors(n.id).map(a=>a.label).join(' › '))+'</option>').join('');
    }
    function settings(content) {
        const aside=document.querySelector('.nb-page-sidebar');if(!aside||!find(content.siteId||currentPage))return;
        const box=document.createElement('section');box.className='nb-page-panel nb-page-panel--meta nb-directory-settings';
        box.innerHTML='<h3>'+escapeHtml(t('directory.settings'))+'</h3>';
        const id=content.siteId||currentPage,s=content.structure||{parent:find(id)?.parent};
        const field=(text,element)=>{const label=document.createElement('label');label.textContent=text;label.append(element);box.append(label);};
        const parent=document.createElement('select');parent.id='directoryParent';parent.setAttribute('data-native-select','');parent.innerHTML=options(s.parent||'',id);parent.onchange=markDirty;field(t('directory.parent'),parent);
        const hint=document.createElement('small');hint.className='nb-directory-parent-hint';hint.textContent=t('directory.parent_hint');box.append(hint);
        const type=document.createElement('select');type.id='directoryContentType';Object.entries(pageListCache?.contentTypes||{}).forEach(([k,d])=>type.add(new Option(d.label,k)));type.value=content.contentType||'page';type.onchange=markDirty;field(t('directory.type'),type);
        const related=document.createElement('details');const summary=document.createElement('summary');summary.textContent=t('directory.related');related.append(summary);
        const relatedHint=document.createElement('small');relatedHint.textContent=t('directory.related_hint');related.append(relatedHint);
        const pageTypes=pageListCache?.contentTypes||{};
        nodes().filter(n=>n.id!==id&&!ancestors(n.id).some(a=>a.id===id)&&n.slug!=='home'&&(n.contentType==='section'||children(n.id).length>0||!!pageTypes?.[n.contentType]?.allowRelatedChildren)).forEach(n=>{const label=document.createElement('label'),cb=document.createElement('input');cb.type='checkbox';cb.dataset.directoryRelated=n.id;cb.checked=(s.relatedParents||[]).includes(n.id);cb.onchange=markDirty;label.append(cb,document.createTextNode(n.label));related.append(label);});box.append(related);
        aside.querySelector('.nb-page-save').after(box);
        enhanceParentSelect(parent);
        parent.closest('.nb-directory-field')?.append(hint);
    }
    function collect(content) {
        const parent=document.getElementById('directoryParent');if(!parent)return;
        content.structure={...(content.structure||{}),parent:parent.value||null,relatedParents:[...document.querySelectorAll('[data-directory-related]:checked')].map(c=>c.dataset.directoryRelated).filter(id=>id!==parent.value)};
        content.contentType=document.getElementById('directoryContentType').value;
    }
    function restore() {
        if(state.query){pageListSearchRaw=state.query;pageListSearchQuery=normalizePageListSearchValue(state.query);document.getElementById('pageListSearch').value=state.query;}
        pageStatusFilter=state.status||'all';pageListSearchScope=state.scope||'title';pageListSortField=state.sort||'title';pageListSortDir=state.direction||'asc';dashboardListPages.pages=state.pagination||1;
    }
    return {render,matches,outline,enhanceParentSelect,decorate,settings,collect,options,nodes,find,ancestors,remember,restore,select,current:()=>find(state.section),restoreScroll:()=>requestAnimationFrame(()=>window.scrollTo(0,state.scroll||0))};
})();

document.addEventListener('DOMContentLoaded',()=>PageDirectory.restore());
