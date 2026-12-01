/* Shared by the visual group editor and the dashboard. No site-specific taxonomy. */
(function () {
    'use strict';
    const catalogs = new Map();
    const clone = value => JSON.parse(JSON.stringify(value || {}));
    const fallback={"reference.could_not_load_content": "Could not load content.", "reference.loading_content": "Loading content …", "reference.select_content": "Select content", "reference.content_type": "Content type", "reference.pages_and_posts": "Pages and posts", "reference.pages": "Pages", "reference.posts": "Posts", "reference.page_type": "Page type", "reference.all_page_types": "All page types", "reference.sections": "Sections", "reference.all_sections": "All sections", "reference.page_or_post": "Page or post", "reference.the_current_target_is_outside_these_filters_and_is_retained_until_you_select_another_one": "The current target is outside these filters and is retained until you select another one.", "reference.the_previous_target_is_no_longer_available_please_choose_another_page": "The previous target is no longer available. Please choose another page.", "reference.available_items": "available items", "reference.title": "Title", "reference.inherited_from_selection": "Inherited from selection", "reference.leave_empty_to_inherit_the_linked_content_s_title": "Leave empty to inherit the linked content’s title.", "reference.use_original_title": "Use original title", "reference.card_image": "Card image", "reference.custom_image_for_this_card": "Custom image for this card.", "reference.image_is_inherited_from_the_linked_content": "Image is inherited from the linked content.", "reference.the_selection_has_no_image_yet": "The selection has no image yet.", "reference.choose_another_image": "Choose another image", "reference.use_original_image": "Use original image", "reference.image_description": "Image description"};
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
        return (!value.kind || item.kind===value.kind) && (!value.pageType || item.pageType===value.pageType) && (!value.categories?.length || value.categories.some(id=>item.categories.includes(id)));
    }
    function mount(host, options) {
        let value=clone(options.value), data=null;
        value.type='content-reference'; value.categories=value.categories || [];
        host.classList.add('nb-reference');
        host.nbReference={read:()=>clone(value)}; // Preserve the full value while loading or if the API fails.
        host.textContent=tr("reference.loading_content");
        catalog(options.apiUrl, options.lang).then(result=>{
            data=result; render();
        }).catch(error=>{host.textContent=error.message;});
        function changed() { options.onChange?.(clone(value)); options.onPreview?.(resolve(value,data)?.title || tr("reference.select_content")); }
        function el(tag,text,parent) { const node=document.createElement(tag);if(text)node.textContent=text;if(parent)parent.append(node);return node; }
        function option(select,id,label) { const node=el('option',label,select);node.value=id; }
        function selectField(label,key,choices) {
            const wrap=el('label',label,host), input=el('select','',wrap);
            input.dataset.referenceFilter=key;
            choices.forEach(([id,text])=>option(input,id,text));input.value=value[key] || '';
            input.addEventListener('change',()=>{value[key]=input.value;if(key==='kind'){value.categories=[];value.pageType='';} changed();render();host.querySelector(`[data-reference-filter="${key}"]`)?.focus();});
        }
        function render() {
            host.replaceChildren();
            selectField(tr("reference.content_type"),'kind', [['',tr("reference.pages_and_posts")],['page',tr("reference.pages")],['news',tr("reference.posts")]]);
            if (value.kind==='page') selectField(tr("reference.page_type"),'pageType', [['',tr("reference.all_page_types")],...Array.from(new Set(data.items.filter(i=>i.kind==='page').map(i=>i.pageType))).sort().map(t=>[t,data.contentTypes?.[t]?.label || t])]);
            const filters=el('fieldset','',host);el('legend',tr("reference.sections"),filters);
            const check=(id,label,checked)=>{const row=el('label','',filters),input=el('input','',row);input.type='checkbox';input.dataset.referenceCategory=id;input.checked=checked;el('span',label,row);input.addEventListener('change',()=>{
                value.categories=id ? (input.checked ? [...new Set([...value.categories,id])] : value.categories.filter(c=>c!==id)) : [];
                changed();render();[...host.querySelectorAll('[data-reference-category]')].find(c=>c.dataset.referenceCategory===id)?.focus();
            });};
            check('',tr("reference.all_sections"),!value.categories.length);
            data.categories.filter(c=>!value.kind||c.kind===value.kind).sort((a,b)=>Number(value.categories.includes(b.id))-Number(value.categories.includes(a.id))).forEach(c=>check(c.id,c.label,value.categories.includes(c.id)));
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
