(() => {
    if (window.PortalUI) return;
    const reduced = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const busyStates = new WeakMap(), generations = new WeakMap(), buttonStates = new WeakMap();
    const dialogs = new WeakMap(), menus = new WeakMap(), icons = new WeakMap();
    let lastTrigger = null;
    const duration = 160;
    const iconSelector='.portal-password-toggle,[data-theme-toggle],#personal-theme summary,[data-bs-toggle="dropdown"]:has([data-theme-current-icon])';
    function animate(node, frames, options = {}) {
        if (reduced() || !node?.animate) return Promise.resolve();
        return node.animate(frames, {duration, easing:'cubic-bezier(.2,.7,.2,1)', ...options}).finished.catch(() => {});
    }
    function spinner() {
        const node = document.createElement('span');
        node.className = 'suite-action-indicator'; node.setAttribute('aria-hidden','true');
        node.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
        return node;
    }
    function action(button, active) {
        if (!button) return;
        let state = buttonStates.get(button);
        if (active) {
            if (state) { ++state.count; return; }
            const indicator = spinner();
            state = {count:1, indicator}; buttonStates.set(button,state);
            button.classList.add('suite-action-busy'); button.append(indicator);
            void animate(indicator,[{opacity:0,filter:'blur(1px)'},{opacity:1,filter:'blur(0px)'}],{duration:120});
        } else if (state && --state.count === 0) {
            state.indicator.remove(); button.classList.remove('suite-action-busy'); buttonStates.delete(button);
        }
    }
    function reflectBusy(element, active, skeleton = false, shape = 'rows') {
        const previous = busyStates.get(element);
        if (active && previous || !active && !previous) return;
        if (!active) {
            clearTimeout(previous.timer); previous.overlay?.remove(); previous.status?.remove();
            element.classList.remove('suite-busy','suite-skeleton-host');
            action(previous.button,false); busyStates.delete(element); return;
        }
        const button = element.matches('button') ? element : element.matches('form')
            ? (element.contains(document.activeElement) && document.activeElement.matches('button') ? document.activeElement : element.querySelector('button[type="submit"],button:not([type])')) : null;
        const state = {button}; busyStates.set(element,state); element.classList.add('suite-busy'); action(button,true);
        if (!skeleton) return;
        element.classList.add('suite-skeleton-host');
        state.status=document.createElement('span');state.status.className='visually-hidden';state.status.setAttribute('role','status');state.status.textContent='Inhalte werden geladen.';element.before(state.status);
        state.timer = setTimeout(() => {
            if (busyStates.get(element) !== state || !element.isConnected) return;
            const overlay = document.createElement('div'); overlay.className = 'suite-skeleton suite-skeleton-'+shape;
            overlay.setAttribute('aria-hidden','true');
            for (let i=0;i<3;i++) { const line=document.createElement('span'); line.className='suite-skeleton-line';overlay.append(line); }
            state.overlay=overlay; element.append(overlay);
        },120);
    }
    function busy(element, {initial = false, shape = 'rows'} = {}) {
        if (!element) return () => {};
        const token = {aria:generations.has(element) ? generations.get(element).aria : element.getAttribute('aria-busy')}; generations.set(element,token);
        reflectBusy(element,false); element.setAttribute('aria-busy','true'); reflectBusy(element,true,initial,shape);
        return () => { if (generations.get(element)!==token) return; generations.delete(element);reflectBusy(element,false);if(token.aria===null)element.removeAttribute('aria-busy');else element.setAttribute('aria-busy',token.aria); };
    }
    function focusKey(root) {
        const node=document.activeElement;
        if (!root.contains(node)) return null;
        return {node,id:node.id,name:node.getAttribute('name'),tag:node.tagName};
    }
    function morph(current, next) {
        if (!current || !next) return current;
        const focus=focusKey(current), height=current.getBoundingClientRect().height;
        // Callers may move draft forms into next before this operation; keep their original nodes.
        for (const attr of [...current.attributes]) if (!next.hasAttribute(attr.name) && !['aria-busy','data-suite-expand'].includes(attr.name)) current.removeAttribute(attr.name);
        for (const attr of next.attributes) current.setAttribute(attr.name,attr.value);
        current.replaceChildren(...next.childNodes);
        const end=current.getBoundingClientRect().height;
        if (height>0 && end>0 && Math.abs(height-end)>1) {
            current.classList.add('suite-expanding');
            void animate(current,[{height:height+'px'},{height:end+'px'}],{duration:180}).finally(()=>current.classList.remove('suite-expanding'));
        } else void animate(current,[{opacity:.88},{opacity:1}],{duration:120});
        if (focus?.node.isConnected && current.contains(focus.node) && document.activeElement===document.body) focus.node.focus({preventScroll:true});
        if (focus && !focus.node.isConnected) {
            const candidates=[...current.querySelectorAll('input,select,textarea,button,a,[tabindex]')];
            const target=candidates.find(node=>focus.id && node.id===focus.id) || candidates.find(node=>focus.name && node.tagName===focus.tag && node.getAttribute('name')===focus.name);
            if (target && (document.activeElement===document.body || document.activeElement===current)) target.focus({preventScroll:true});
        }
        return current;
    }
    function menu(menu, source, motion = true) {
        if (!menu || !source) return;
        menu.dataset.suiteMenu=''; menu.style.translate=''; menu.style.maxHeight='';
        let rect=menu.getBoundingClientRect();const origin=source.getBoundingClientRect();
        // Bootstrap/Popper owns responsive placement; never add a persistent offset to it.
        const managed=source.matches('[data-bs-toggle="dropdown"]');
        const width=document.documentElement.clientWidth || innerWidth;
        const dx=managed ? 0 : rect.right>width-8 ? width-8-rect.right : rect.left<8 ? 8-rect.left : 0;
        let dy=0;
        if(!managed && rect.bottom>innerHeight-8 && origin.top>innerHeight-origin.bottom) dy=origin.top-rect.bottom-6;
        menu.style.translate=dx+'px '+dy+'px';rect=menu.getBoundingClientRect();
        if(rect.bottom>innerHeight-8)menu.style.maxHeight=Math.max(80,innerHeight-rect.top-8)+'px';
        const x=Math.max(0,Math.min(rect.width,origin.left+origin.width/2-rect.left));
        const y=origin.bottom<=rect.top+2 ? 0 : origin.top>=rect.bottom-2 ? rect.height : Math.max(0,Math.min(rect.height,origin.top+origin.height/2-rect.top));
        menu.style.transformOrigin=x+'px '+y+'px';
        if(motion)void animate(menu,[{opacity:0,scale:'.98'},{opacity:1,scale:'1'}],{duration:140});
    }
    function firstFocus(dialog) {
        return dialog.querySelector('[autofocus]:not([disabled])') || dialog.querySelector('[data-confirm-cancel],[data-app-confirm-cancel],[data-cancel]')
            || dialog.querySelector('input:not([type="hidden"]):not([disabled]),select:not([disabled]),textarea:not([disabled]),button:not([disabled]),a[href]');
    }
    function focusDialog(dialog, source = lastTrigger) {
        if (dialogs.has(dialog)) return;
        const state={source:source?.isConnected ? source : null};dialogs.set(dialog,state);dialog.classList.add('suite-dialog');
        const panel=dialog.querySelector('.modal-dialog') || dialog;
        void animate(panel,[{opacity:0,translate:'0 6px',scale:'.99'},{opacity:1,translate:'0 0',scale:'1'}],{duration:180}).then(()=>{
            if (dialogs.get(dialog)!==state || !dialog.isConnected || dialog.hidden) return;
            if (dialog.tagName==='DIALOG' && !dialog.open || dialog.classList.contains('modal') && !dialog.classList.contains('show')) return;
            const active=document.activeElement;
            if (dialog.contains(active) && active.matches('input,select,textarea')) return;
            const target=firstFocus(dialog); if (target && (dialog.contains(active) || active===document.body || active===state.source)) target.focus({preventScroll:true});
        });
    }
    function returnFocus(dialog) {
        const state=dialogs.get(dialog);if(!state)return;dialogs.delete(dialog);
        const active=document.activeElement;
        if(state.source?.isConnected && (active===document.body || dialog.contains(active)))state.source.focus({preventScroll:true});
    }
    function visibleIcon(button) {
        return button.querySelector('.portal-theme-icon') || [...button.querySelectorAll('[data-theme-current-icon]')].find(node=>!node.hidden) || button.querySelector('svg:not(.suite-icon-ghost)');
    }
    function updateIcon(button) {
        if (!button || button.classList.contains('suite-action-busy')) return;
        const icon=visibleIcon(button);if(!icon)return;
        const signature=icon.outerHTML,old=icons.get(button);icons.set(button,{signature,clone:icon.cloneNode(true)});
        if (!old || old.signature===signature || reduced())return;
        const ghost=old.clone;ghost.classList.add('suite-icon-ghost');ghost.setAttribute('aria-hidden','true');
        const box=icon.getBoundingClientRect(),parent=button.getBoundingClientRect();
        ghost.style.left=(box.left-parent.left)+'px';ghost.style.top=(box.top-parent.top)+'px';ghost.style.width=box.width+'px';ghost.style.height=box.height+'px';
        button.classList.add('suite-icon-host');button.append(ghost);
        void animate(ghost,[{opacity:1,filter:'blur(0px)'},{opacity:0,filter:'blur(1px)'}],{duration:120}).finally(()=>ghost.remove());
        void animate(icon,[{opacity:0,filter:'blur(1px)'},{opacity:1,filter:'blur(0px)'}],{duration:120});
    }
    function scan(root) {
        if (!root?.querySelectorAll) return;
        const list=[...(root.matches?.('dialog,.modal,.dropdown-menu,[aria-busy],'+iconSelector)?[root]:[]),...root.querySelectorAll('dialog,.modal,.dropdown-menu,[aria-busy],'+iconSelector)];
        for(const node of list){
            if(node.matches('[aria-busy]')&&!buttonStates.has(node))reflectBusy(node,node.getAttribute('aria-busy')==='true');
            if(node.matches('dialog[open],.modal.show'))focusDialog(node);
            if(node.matches(iconSelector))updateIcon(node);
        }
    }
    function syncMenu(node) {
        const open=node.classList.contains('show') || node.closest('details')?.open;
        if(menus.get(node)===open)return;menus.set(node,open);
        if(open)menu(node,node.closest('details')?.querySelector('summary') || node.parentElement.querySelector('[data-bs-toggle="dropdown"]'));
        else {node.style.translate='';node.style.maxHeight='';}
    }
    const disclosures=new WeakSet();
    function expandDisclosure(details) {
        if(reduced() || !details.animate || disclosures.has(details))return;
        const summary=details.querySelector(':scope > summary');if(!summary)return;
        const closed=summary.getBoundingClientRect().height,opened=details.getBoundingClientRect().height;
        if(details.open)void animate(details,[{height:closed+'px',overflow:'clip'},{height:opened+'px',overflow:'clip'}],{duration:180});
    }
    function start() {
        scan(document);
        const main=document.querySelector('main');if(main)void animate(main,[{opacity:.94,translate:'0 3px'},{opacity:1,translate:'0 0'}],{duration:140});
        document.addEventListener('click',event=>{const source=event.target.closest('button,a,summary,[role="button"]');if(source&&!source.closest('.suite-icon-ghost'))lastTrigger=source;},true);
        document.addEventListener('toggle',event=>{if(event.target.tagName==='DETAILS'){const popup=event.target.querySelector(':scope > .dropdown-menu');if(popup)syncMenu(popup);else expandDisclosure(event.target);}},true);
        document.addEventListener('click',event=>{
            const summary=event.target.closest('summary'),details=summary?.parentElement;
            if(!details?.open || details.querySelector(':scope > .dropdown-menu') || reduced() || !details.animate || event.target.closest('a,button,input,select,textarea'))return;
            event.preventDefault();if(disclosures.has(details))return;disclosures.add(details);
            void animate(details,[{height:details.getBoundingClientRect().height+'px',overflow:'clip'},{height:summary.getBoundingClientRect().height+'px',overflow:'clip'}],{duration:160}).then(()=>{details.open=false;disclosures.delete(details);});
        });
        document.addEventListener('close',event=>returnFocus(event.target),true);
        window.addEventListener('resize',()=>{for(const popup of document.querySelectorAll('.dropdown-menu.show,details[open] > .dropdown-menu'))menu(popup,popup.closest('details')?.querySelector('summary') || popup.parentElement.querySelector('[data-bs-toggle="dropdown"]'),false);});
        document.addEventListener('shown.bs.dropdown',event=>{const popup=event.target.closest('.dropdown')?.querySelector('.dropdown-menu');if(popup)syncMenu(popup);});
        document.addEventListener('shown.bs.modal',event=>focusDialog(event.target));
        document.addEventListener('hidden.bs.modal',event=>returnFocus(event.target));
        new MutationObserver(records=>{
            for(const record of records){
                const node=record.target;
                if(record.type==='childList')for(const added of record.addedNodes)if(added.nodeType===1&&!added.classList.contains('suite-icon-ghost'))scan(added);
                if(record.attributeName==='aria-busy'&&!buttonStates.has(node))reflectBusy(node,node.getAttribute('aria-busy')==='true');
                if(record.attributeName==='open'&&node.tagName==='DIALOG'){if(node.open)focusDialog(node);else returnFocus(node);}
                if(record.attributeName==='class'&&node.classList.contains('dropdown-menu'))syncMenu(node);
                if(record.type==='childList'||['hidden','class','data-theme-icon'].includes(record.attributeName))updateIcon(node.closest?.(iconSelector));
            }
        }).observe(document.documentElement,{subtree:true,childList:true,attributes:true,attributeFilter:['aria-busy','open','class','hidden','data-theme-icon']});
    }
    let confirming=false;
    function confirm(message,{source=document.activeElement,label='Bestätigen'}={}) {
        if(confirming)return Promise.resolve(false);confirming=true;
        return new Promise(resolve=>{
            const dialog=document.createElement('dialog');dialog.className='suite-confirm';dialog.setAttribute('aria-labelledby','suite-confirm-title');
            dialog.innerHTML='<div class="p-3 border-bottom"><h2 id="suite-confirm-title" class="h5 m-0">Bitte bestätigen</h2></div><p class="p-3 mb-0"></p><div class="p-3 border-top d-flex justify-content-end gap-2"><button class="btn btn-outline-secondary" type="button" data-cancel autofocus>Abbrechen</button><button class="btn btn-primary" type="button" data-ok></button></div>';
            dialog.querySelector('p').textContent=message;dialog.querySelector('[data-ok]').textContent=label;
            let result=false,closing=false;
            const close=value=>{if(closing)return;closing=true;result=value;void animate(dialog,[{opacity:1,scale:'1'},{opacity:0,scale:'.99'}],{duration:100}).then(()=>dialog.close());};
            dialog.querySelector('[data-cancel]').onclick=()=>close(false);dialog.querySelector('[data-ok]').onclick=()=>close(true);
            dialog.addEventListener('cancel',event=>{event.preventDefault();close(false);});
            dialog.addEventListener('close',()=>{returnFocus(dialog);dialog.remove();confirming=false;resolve(result);},{once:true});
            document.body.append(dialog);dialog.showModal();focusDialog(dialog,source);
        });
    }
    window.PortalUI={busy,morph,menu,focusDialog,confirm};
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',start,{once:true});else start();
})();

;(() => {
    function accountDialogs() {
        document.querySelectorAll('form[data-suite-account-form]').forEach(form => {
            if(form.dataset.suiteEnhanced && form.closest('dialog'))return;
            form.dataset.suiteEnhanced = '1';
            const heading = form.querySelector('strong');
            const name = heading?.textContent.trim() || form.dataset.suiteName || 'Konto';
            const identity = heading?.nextElementSibling?.textContent.trim() || '';
            const shell = document.createElement('div'); shell.className = 'suite-account-row d-flex flex-wrap align-items-center gap-2 border-top';
            const text = document.createElement('div'); text.className = 'me-auto text-break';
            const title = document.createElement('strong'); title.textContent = name;
            const subtitle = document.createElement('div'); subtitle.className = 'small text-body-secondary';
            const role = form.querySelector('select[name=role]'); subtitle.textContent = [identity, role?.selectedOptions[0]?.textContent.trim()].filter(Boolean).join(' · ');
            text.append(title, subtitle);
            const dialog = document.createElement('dialog'); dialog.className = 'suite-account-dialog shadow'; dialog.setAttribute('aria-label', 'Konto bearbeiten: ' + name);
            const top = document.createElement('div'); top.className = 'd-flex justify-content-between align-items-center border-bottom pb-3 mb-3 gap-3';
            const label = document.createElement('h2'); label.className = 'h5 mb-0'; label.textContent = 'Konto bearbeiten';
            const close = document.createElement('button'); close.type = 'button'; close.className = 'btn-close'; close.setAttribute('aria-label', 'Schließen'); close.addEventListener('click', () => dialog.close());
            top.append(label, close);
            const button = document.createElement('button'); button.type = 'button'; button.className = 'btn btn-sm btn-outline-primary'; button.textContent = 'Bearbeiten';
            button.setAttribute('aria-haspopup', 'dialog'); button.addEventListener('click', () => { dialog.showModal(); (dialog.querySelector('select:not(:disabled),input:not([type=hidden]):not(:disabled)') || close).focus(); });
            dialog.addEventListener('close', () => { if(button.isConnected)button.focus({preventScroll:true}); });
            form.before(shell); shell.append(text, button, dialog); dialog.append(top,form);
            form.classList.remove('border-top');form.classList.add('vstack','gap-3');
        });
    }
    function ready() {
        accountDialogs();
        let scheduled=false;
        new MutationObserver(() => { if(scheduled)return; scheduled=true;queueMicrotask(() => {scheduled=false;accountDialogs();}); }).observe(document.body,{childList:true,subtree:true});
    }
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',ready,{once:true});else ready();
})();
