<?php if (!defined('NIBBLY_DASHBOARD')) { http_response_code(404); exit; } ?>
    // Keep insertion in the existing form history. Persist only on the usual Save action.
    function pageElementHost(index, parent, at) {
        return {
            index, parent, at, area:'page', lang:currentContent.lang || document.getElementById('langSelect').value,
            get protected() {return currentContent.visibility?.status==='private';},
            focus(position,listIndex) {
                const block=document.getElementById('section-'+(listIndex ?? position));
                const target=listIndex==null?block:block?.querySelectorAll('.ce-array-item')[position];
                target?.querySelector('.nb-transfer-trigger')?.focus({preventScroll:true});
            },
            native:currentContent.editorLayout==='native',
            read() {collectAllContent();return currentContent.sections;},
            commit(next, position, listIndex) {
                pushUndoSnapshot();
                const opened=getOpenGroupPaths();
                currentContent.sections=next;
                NbElements.mark(next,listIndex,currentPage);
                renderEditor();
                restoreOpenGroupPaths(opened);
                const i=listIndex ?? position;
                toggleSectionOpen(i,true);
                const section=document.getElementById('section-'+i);
                const row=listIndex==null?null:section?.querySelectorAll('.ce-array-item')[position];
                if(row && row.querySelector('.ce-array-item-body')?.style.display==='none') {
                    toggleArrayItemBody(row.querySelector('.ce-array-item-header'));
                }
                (row||section)?.scrollIntoView({block:'center'});
                markDirty();
            }
        };
    }

    function dashboardElementButtons(index,parent,at) {
        return NbElements.buttons(()=>pageElementHost(index,parent,at),
            'btn btn-sm btn-secondary'+(at==null?' nb-icon-action':''),at!=null);
    }

    function newsElementButtons(field,index,parent,at) {
        return NbElements.buttons(()=>({
            index,parent,at,area:field==='aside'?'aside':'post',
            lang:document.getElementById('newsLang')?.value || document.documentElement.lang,
            read() {collectNewsBlocks(field);return newsBlocks[field];},
            commit(next,position,listIndex) {
                pushUndoSnapshot();
                newsBlocks[field]=next;
                NbElements.mark(next,listIndex,editingPostId);
                renderNewsBlocks(field);
                document.getElementById('newsBlocks-'+field)?.children[listIndex??position]?.scrollIntoView({block:'center'});
                markDirty();
            }
        }),'btn btn-secondary btn-sm'+(at==null?' nb-icon-action':''),at!=null);
    }
