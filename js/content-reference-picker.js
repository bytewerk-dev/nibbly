/* Shared by the visual group editor and the dashboard. No site-specific taxonomy. */
(function () {
    'use strict';
    const catalogs = new Map();
    let branchId = 0;
    const clone = value => JSON.parse(JSON.stringify(value || {}));
    const fallback={"reference.could_not_load_content": "Could not load content.", "reference.loading_content": "Loading content …", "reference.select_content": "Select content", "reference.content_type": "Content kind", "reference.pages_and_posts": "Pages and posts", "reference.pages": "Pages", "reference.posts": "Posts", "reference.page_type": "Page type", "reference.all_page_types": "All page types", "reference.sections": "Sections", "reference.all_sections": "All sections", "reference.page_or_post": "Page or post", "reference.the_current_target_is_outside_these_filters_and_is_retained_until_you_select_another_one": "The current target is outside these filters and is retained until you select another one.", "reference.the_previous_target_is_no_longer_available_please_choose_another_page": "The previous target is no longer available. Please choose another page.", "reference.available_items": "available items", "reference.title": "Title", "reference.inherited_from_selection": "Inherited from selection", "reference.leave_empty_to_inherit_the_linked_content_s_title": "Leave empty to inherit the linked content’s title.", "reference.use_original_title": "Use original title", "reference.card_image": "Card image", "reference.custom_image_for_this_card": "Custom image for this card.", "reference.image_is_inherited_from_the_linked_content": "Image is inherited from the linked content.", "reference.the_selection_has_no_image_yet": "The selection has no image yet.", "reference.choose_another_image": "Choose another image", "reference.use_original_image": "Use original image", "reference.image_description": "Image description"};
    Object.assign(fallback,{"reference.page_sections": "Page section", "reference.all_page_sections": "All page sections", "reference.direct_children": "Direct children only", "reference.section_help": "Unless restricted to direct children, content from deeper subsections is included.", "reference.post_categories": "Post category", "reference.all_post_categories": "All post categories", "reference.page_categories": "Page categories", "reference.all_page_categories": "All page categories"});
    const tr = key => window.NB_REFERENCE_STRINGS?.[key] || fallback[key] || key;
    function catalog(apiUrl, lang) {
        const url = new URL(apiUrl, location.href);
        url.searchParams.set('action','list-content-references');
        if (lang) url.searchParams.set('lang',lang);
        const key = url.href;
        if (!catalogs.has(key)) catalogs.set(key, fetch(key,{credentials:'same-origin'}).then(r=>r.json()).then(r=>{
            if (!r.success || !r.data?.items) throw new Error(r.error || tr("reference.could_not_load_content"));
            return r.data;
        }).catch(error=>{catalogs.delete(key);throw error;}));
        return catalogs.get(key);
    }
    function resolve(value, data) {
        const target = data.items.find(item=>item.id===value?.target);
        if (!target) return null;
        const result=clone(target);
        if (value.titleOverride?.trim()) result.title=value.titleOverride;
        if (/^(?:\/(?!\/)|https?:\/\/)/i.test(value.imageOverride?.src || '')) { result.image=clone(value.imageOverride);result.fit='cover';result.position='50% 50%'; }
        return result;
    }
    function matches(item, value) {
        if ((value.kind && item.kind!==value.kind) || (value.pageType && item.pageType!==value.pageType)) return false;
        return !value.categories?.length || value.categories.some(id=>
            value.directChildren===true && id.startsWith('section:')
                ? (item.directSections || []).includes(id)
                : item.categories.includes(id));
    }
    function mount(host, options) {
        let value=clone(options.value), data=null;
        const expandedSections=new Set();
        value.type='content-reference'; value.categories=value.categories || [];
        host.classList.add('nb-reference');
        host.nbReference={read:()=>clone(value)}; // Preserve the full value while loading or if the API fails.
        host.textContent=tr("reference.loading_content");
        catalog(options.apiUrl, options.lang).then(result=>{
            data=result;
            const byId=new Map(data.categories.map(c=>[c.id,c]));
            value.categories.forEach(id=>{
                const seen=new Set();let parent=byId.get(id)?.parent;
                while(parent && !seen.has(parent)){seen.add(parent);expandedSections.add(parent);parent=byId.get(parent)?.parent;}
            });
            // Older references allowed a mixed picker. Choose the destination's kind
            // when opening one, without changing its identity or presentation overrides.
            if (!value.kind) {
                value.kind=data.items.find(item=>item.id===value.target)?.kind || byId.get(value.categories[0])?.kind || 'page';
                value.categories=value.categories.filter(id=>!byId.has(id)||byId.get(id).kind===value.kind);
            }
            render();
        }).catch(error=>{host.textContent=error.message;});
        function changed() { options.onChange?.(clone(value)); options.onPreview?.(resolve(value,data)?.title || tr("reference.select_content")); }
        function el(tag,text,parent) { const node=document.createElement(tag);if(text)node.textContent=text;if(parent)parent.append(node);return node; }
        function option(select,id,label) { const node=el('option',label,select);node.value=id; }
        function selectField(label,key,choices) {
            const wrap=el('label',label,host), input=el('select','',wrap);
            input.dataset.referenceFilter=key;
            choices.forEach(([id,text])=>option(input,id,text));input.value=value[key] || '';
            input.addEventListener('change',()=>{value[key]=input.value;if(key==='kind'){value.categories=[];value.pageType='';value.directChildren=false;} changed();render();host.querySelector(`[data-reference-filter="${key}"]`)?.focus();});
        }
        function categoryGroup(id) {
            if (id.startsWith('section:')) return 'section';
            if (id.startsWith('news-category:')) return 'news';
            return 'page-category';
        }
        function categoryCheck(parent, id, label, group) {
            const row=el('label','',parent), input=el('input','',row);
            input.type='checkbox';input.dataset.referenceCategory=id;input.dataset.referenceCategoryGroup=group;
            input.checked=id ? value.categories.includes(id) : !value.categories.some(c=>categoryGroup(c)===group);
            const text=el('span',label,row);text.title=label;
            input.addEventListener('change',()=>{
                value.categories=id ? (input.checked ? [...new Set([...value.categories,id])] : value.categories.filter(c=>c!==id)) : value.categories.filter(c=>categoryGroup(c)!==group);
                changed();render();
                [...host.querySelectorAll('[data-reference-category]')].find(c=>c.dataset.referenceCategory===id && c.dataset.referenceCategoryGroup===group)?.focus();
            });
            return row;
        }
        function renderCategoryFilters() {
            const categories=data.categories.filter(c=>!value.kind||c.kind===value.kind);
            if(value.kind!=='news') {
                const filters=el('fieldset','',host);filters.className='nb-reference-sections';
                el('legend',tr('reference.page_sections'),filters);
                categoryCheck(filters,'',tr('reference.all_page_sections'),'section');
                const sections=categories.filter(c=>categoryGroup(c.id)==='section');
                const byId=new Map(sections.map(c=>[c.id,c]));
                const tree=el('ul','',filters);tree.className='nb-reference-tree';
                const seen=new Set();
                function branch(parent,container) {
                    sections.filter(c=>(byId.has(c.parent)?c.parent:null)===parent).sort((a,b)=>(a.order??100)-(b.order??100)||a.label.localeCompare(b.label)).forEach(c=>{
                        if(seen.has(c.id))return;seen.add(c.id);
                        const li=el('li','',container),row=el('div','',li);row.className='nb-reference-tree-row';
                        row.classList.toggle('is-selected',value.categories.includes(c.id));
                        const children=sections.some(child=>child.parent===c.id);
                        let toggle;
                        if(children){
                            toggle=el('button','',row);toggle.type='button';toggle.className='nb-reference-tree-toggle';
                            toggle.dataset.referenceToggle=c.id;toggle.setAttribute('aria-label',c.label);
                            toggle.setAttribute('aria-expanded',String(expandedSections.has(c.id)));
                            toggle.innerHTML='<svg viewBox="0 0 16 16" aria-hidden="true"><path d="m6 3 5 5-5 5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>';
                        }else el('span','',row).className='nb-reference-tree-spacer';
                        categoryCheck(row,c.id,c.label,'section');
                        if(children){
                            const nested=el('ul','',li);nested.id='nb-reference-branch-'+(++branchId);
                            nested.hidden=!expandedSections.has(c.id);toggle.setAttribute('aria-controls',nested.id);
                            branch(c.id,nested);
                            toggle.addEventListener('click',()=>{
                                const open=!expandedSections.has(c.id);
                                if(open)expandedSections.add(c.id);else expandedSections.delete(c.id);
                                toggle.setAttribute('aria-expanded',String(open));nested.hidden=!open;
                            });
                        }
                    });
                }
                branch(null,tree);
                const direct=el('label','',filters);direct.className='nb-reference-direct';
                const input=el('input','',direct);input.type='checkbox';input.dataset.referenceDirect='';input.checked=value.directChildren===true;
                input.disabled=!value.categories.some(c=>categoryGroup(c)==='section');
                el('span',tr('reference.direct_children'),direct);
                input.addEventListener('change',()=>{value.directChildren=input.checked;changed();render();host.querySelector('[data-reference-direct]')?.focus();});
                el('small',tr('reference.section_help'),filters);
            }
            for(const [group,title,all] of [['news','reference.post_categories','reference.all_post_categories'],['page-category','reference.page_categories','reference.all_page_categories']]){
                const entries=categories.filter(c=>categoryGroup(c.id)===group);
                if(!entries.length && !(group==='news' && value.kind==='news'))continue;
                const filters=el('fieldset','',host);filters.className='nb-reference-categories';el('legend',tr(title),filters);
                categoryCheck(filters,'',tr(all),group);
                entries.forEach(c=>categoryCheck(filters,c.id,c.label,group));
            }
        }
        function render() {
            host.replaceChildren();
            selectField(tr("reference.content_type"),'kind', [['page',tr("reference.pages")],['news',tr("reference.posts")]]);
            if (value.kind==='page') selectField(tr("reference.page_type"),'pageType', [['',tr("reference.all_page_types")],...Array.from(new Set(data.items.filter(i=>i.kind==='page').map(i=>i.pageType))).sort().map(t=>[t,data.contentTypes?.[t]?.label || t])]);
            renderCategoryFilters();
            const label=el('label',tr("reference.page_or_post"),host), select=el('select','',label);
            option(select,'',tr("reference.select_content"));
            const available=data.items.filter(item=>matches(item,value));
            available.forEach(item=>option(select,item.id,item.title+' — '+item.url));
            const target=data.items.find(item=>item.id===value.target);
            if(target)value.label=target.title;
            if(value.target && !available.some(i=>i.id===value.target)) {
                const missing=el('p',target?tr("reference.the_current_target_is_outside_these_filters_and_is_retained_until_you_select_another_one"):tr("reference.the_previous_target_is_no_longer_available_please_choose_another_page"),host);missing.className='nb-reference-warning';
                // Only matching entries appear in the dropdown; never silently replace an existing reference.
            }
            select.value=available.some(i=>i.id===value.target)?value.target:'';
            select.addEventListener('change',()=>{value.target=select.value;value.label=data.items.find(i=>i.id===value.target)?.title || '';changed();render();});
            el('small',`${available.length} ${tr("reference.available_items")}`,label);
            const preview=resolve(value,data);
            options.onPreview?.(preview?.title || tr("reference.select_content"));
            const titleLabel=el('label',tr("reference.title"),host),title=el('input','',titleLabel);
            title.type='text';title.value=value.titleOverride || '';title.placeholder=target?.title || tr("reference.inherited_from_selection");
            title.addEventListener('input',()=>{value.titleOverride=title.value;changed();});
            el('small',tr("reference.leave_empty_to_inherit_the_linked_content_s_title"),titleLabel);
            if(value.titleOverride){const reset=el('button',tr("reference.use_original_title"),titleLabel);reset.type='button';reset.addEventListener('click',()=>{delete value.titleOverride;changed();render();});}
            const imageArea=el('div','',host);imageArea.className='nb-reference-image';
            el('strong',tr("reference.card_image"),imageArea);
            if(preview?.image?.src){const img=el('img','',imageArea);img.src=preview.image.src;img.alt=preview.image.alt || '';}
            el('small',value.imageOverride?.src?tr("reference.custom_image_for_this_card"):target?.image?.src?tr("reference.image_is_inherited_from_the_linked_content"):tr("reference.the_selection_has_no_image_yet"),imageArea);
            const choose=el('button',tr("reference.choose_another_image"),imageArea);choose.type='button';choose.addEventListener('click',()=>options.chooseImage?.(src=>{value.imageOverride={src,alt:''};changed();render();},preview?.image?.src || ''));
            if(value.imageOverride?.src){
                const reset=el('button',tr("reference.use_original_image"),imageArea);reset.type='button';reset.addEventListener('click',()=>{delete value.imageOverride;changed();render();});
                const altLabel=el('label',tr("reference.image_description"),imageArea),alt=el('input','',altLabel);alt.type='text';alt.value=value.imageOverride.alt || '';alt.addEventListener('input',()=>{value.imageOverride.alt=alt.value;changed();});
            }
        }
    }
    function refresh(root, contentData, apiUrl, syncImage) {
        const nodes=Array.from(root.querySelectorAll('[data-nb-reference-field]'));
        if(!nodes.length)return;
        nodes.forEach(node=>catalog(apiUrl,contentData[node.dataset.page]?.lang).then(data=>{
            if(!node.isConnected)return;
            const page=contentData[node.dataset.page];
            const value=node.dataset.nbReferenceField.split('.').reduce((v,k)=>v?.[k],page);
            const target=resolve(value,data), link=node.querySelector('[data-reference-link]'), title=node.querySelector('[data-reference-title]'),img=node.querySelector('[data-reference-image]'),media=node.querySelector('[data-reference-media]');
            if(link){if(target)link.href=target.url;else link.removeAttribute('href');}
            if(title)title.textContent=target?.title || tr("reference.select_content");
            if(img){img.removeAttribute('srcset');img.removeAttribute('sizes');img.hidden=!target?.image?.src;if(target?.image?.src)img.src=target.image.src;else img.removeAttribute('src');img.alt=target?.image?.alt || '';syncImage?.(img);}
            if(media){if(media.dataset.referencePositionProperty)media.style.setProperty(media.dataset.referencePositionProperty,target?.position || '50% 50%');if(media.dataset.referenceContainClass)media.classList.toggle(media.dataset.referenceContainClass,target?.fit==='contain');}
        }).catch(error=>console.warn('Content reference preview:',error)));
    }
    window.NbContentReference={mount,resolve,matches,catalog,refresh};
})();
