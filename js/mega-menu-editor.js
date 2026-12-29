// Run the menu workspace separately so a page being edited never needs to navigate away.
(() => {
    'use strict';
    const {nbMenu:id,lang}=document.currentScript.dataset;
    const mount=()=>{
        const bar=document.querySelector('#admin-bar .admin-bar-center');
        if(!bar)return false;
        const label=window.NB_LANG?.['mega.editMenu'] || 'Edit menu';
        const launcher=document.createElement('a');
        const url=new URL('dashboard.php',new URL(window.NB_ADMIN_BASE_URL || '/admin/',document.baseURI));
        url.searchParams.set('menuDesigner',id);
        url.searchParams.set('menuLang',lang);
        url.hash='menus';
        launcher.href=url.href;
        launcher.className='admin-bar-btn admin-bar-btn-menu';
        launcher.setAttribute('aria-label',label);
        launcher.setAttribute('aria-haspopup','dialog');
        launcher.title=label;
        launcher.innerHTML='<svg viewBox="0 0 24 24" width="16" height="16" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path fill="none" d="M2 5h18M2 11h10M2 17h5M11 21l1-4 7-7 3 3-7 7-4 1Z"/></svg>';
        // Page Tools may mount before or after this optional menu control.
        bar.insertBefore(launcher,bar.querySelector(':scope > [data-page-tools]'));
        launcher.addEventListener('click',e=>{
            if(e.ctrlKey||e.metaKey||e.shiftKey||e.altKey)return;
            e.preventDefault();
            const view=document.createElement('dialog');
            view.style.cssText='position:fixed;inset:0;width:100vw;max-width:none;height:100dvh;max-height:none;padding:0;border:0;margin:0;overflow:hidden;background:#fff';
            view.setAttribute('aria-label',label);
            const frame=document.createElement('iframe');
            frame.title=label;
            frame.style.cssText='display:block;width:100%;height:100%;border:0';
            const cancel=document.createElement('button');
            cancel.type='button';
            cancel.textContent='×';
            cancel.setAttribute('aria-label',window.NB_LANG?.['btn.close'] || 'Close');
            cancel.style.cssText='position:absolute;right:8px;top:8px;background:white;color:#1b3656;padding:6px 14px;font-size:22px;border:1px solid #ccc;border-radius:6px;cursor:pointer';
            cancel.onclick=()=>view.close();
            function receive(event){
                if(event.source!==frame.contentWindow || event.origin!==location.origin)return;
                const action=event.data?.nbMenu;
                if(action==='ready'){cancel.hidden=true;frame.focus();}
                if(action==='close'||action==='saved'){
                    view.close();
                    if(action==='saved'){
                        const note=document.createElement('div');
                        note.setAttribute('role','status');
                        note.textContent=window.NB_LANG?.['mega.reload'] || 'Menu saved';
                        note.style.cssText='position:fixed;z-index:2147483647;bottom:16px;left:50%;transform:translateX(-50%);background:#173049;color:white;font:14px/1.5 system-ui;padding:12px 18px;border-radius:8px;width:max-content;max-width:92vw';
                        document.body.append(note);
                        setTimeout(()=>note.remove(),7000);
                    }
                }
            }
            window.addEventListener('message',receive);
            view.addEventListener('cancel',e=>{if(cancel.hidden)e.preventDefault();});
            view.addEventListener('close',()=>{
                window.removeEventListener('message',receive);
                view.remove();
                launcher.focus({preventScroll:true});
            },{once:true});
            view.append(frame,cancel);
            document.body.append(view);
            view.showModal();
            frame.src=url.href;
        });
        return true;
    };
    if(!mount()){
        const observer=new MutationObserver(()=>{if(mount())observer.disconnect();});
        observer.observe(document.body,{childList:true});
        setTimeout(()=>observer.disconnect(),15000);
    }
})();
