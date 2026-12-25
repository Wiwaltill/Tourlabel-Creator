(() => {
    const busy = new WeakSet();
    function messages(root=document) {
        for(const notice of root.querySelectorAll('[data-suite-message]')) {
            if(window.PortalToast)window.PortalToast(notice.textContent,notice.dataset.suiteMessage);
            else {
                const toast=document.createElement('div');toast.className=`toast show align-items-center border-0 shadow text-bg-${notice.dataset.suiteMessage} position-fixed top-0 start-50 translate-middle-x mt-3`;
                toast.style.zIndex='2000';toast.setAttribute('role',notice.dataset.suiteMessage==='danger'?'alert':'status');
                const row=document.createElement('div');row.className='d-flex';
                const text=document.createElement('div');text.className='toast-body fw-semibold';text.textContent=notice.textContent;
                const close=document.createElement('button');close.type='button';close.className='btn-close btn-close-white me-2 m-auto';close.setAttribute('aria-label','Schließen');
                let timer;const hide=()=>{clearTimeout(timer);toast.remove();};close.onclick=hide;row.append(text,close);toast.append(row);document.body.append(toast);timer=setTimeout(hide,notice.dataset.suiteMessage==='danger'?7000:3500);
            }
            notice.remove();
        }
    }
    messages();
    async function confirmUpdate(message) {
        const dialog=document.createElement('dialog');
        dialog.className='border-0 rounded-3 shadow p-0';
        dialog.style.width='min(32rem, calc(100vw - 2rem))';
        dialog.style.background='var(--bs-body-bg)';dialog.style.color='var(--bs-body-color)';
        dialog.setAttribute('aria-labelledby','suite-update-confirm-title');
        dialog.innerHTML='<div class="p-3 border-bottom"><h2 id="suite-update-confirm-title" class="h5 m-0">Bitte bestätigen</h2></div><p class="p-3 mb-0"></p><div class="p-3 border-top d-flex justify-content-end gap-2"><button class="btn btn-outline-secondary" type="button" data-cancel>Abbrechen</button><button class="btn btn-primary" type="button" data-ok>Bestätigen</button></div>';
        dialog.querySelector('p').textContent=message;
        document.body.append(dialog);
        return new Promise(resolve=>{
            let done=false;const finish=value=>{if(done)return;done=true;dialog.close();dialog.remove();resolve(value);};
            dialog.querySelector('[data-cancel]').onclick=()=>finish(false);dialog.querySelector('[data-ok]').onclick=()=>finish(true);
            dialog.addEventListener('cancel',e=>{e.preventDefault();finish(false);});dialog.showModal();dialog.querySelector('[data-cancel]').focus();
        });
    }
    document.addEventListener('submit',async event=>{
        const form=event.target;
        if(!form.closest('[data-suite-updater]'))return;
        event.preventDefault();event.stopImmediatePropagation();
        if(busy.has(form))return;busy.add(form);
        const button=event.submitter;
        try {
            if(form.dataset.suiteConfirm && !await confirmUpdate(form.dataset.suiteConfirm))return;
            const data=new FormData(form);if(button?.name)data.set(button.name,button.value);
            if(form.dataset.suiteConfirm)data.set('confirmed','1');
            if(form.hasAttribute('data-suite-download')) {
                const old=form.querySelector('input[name="suite_action"]');
                if(!old){const action=document.createElement('input');action.type='hidden';action.name='suite_action';action.value='download';form.append(action);}
                HTMLFormElement.prototype.submit.call(form);return;
            }
            form.setAttribute('aria-busy','true');if(button)button.disabled=true;
            const status=document.createElement('p');status.className='small text-body-secondary mt-2';status.setAttribute('role','status');status.textContent='Wird verarbeitet. Bitte die Seite nicht schließen.';form.append(status);
            try {
                const response=await fetch(form.action,{method:'POST',body:data,credentials:'same-origin',headers:{'X-Suite-Updater':'1'}});
                if(!(response.headers.get('content-type')||'').includes('application/json'))throw Error('Unerwartete Antwort. Bitte den Updater neu öffnen und den Status prüfen.');
                const result=await response.json();
                if(result.ok && result.reload){location.assign(form.action);return;}
                const parsed=new DOMParser().parseFromString(result.html,'text/html');const updated=parsed.querySelector('[data-suite-updater]');
                if(!updated)throw Error('Der Updaterstatus konnte nicht aktualisiert werden.');
                const host=form.closest('[data-suite-updater]');if(window.PortalUI)window.PortalUI.morph(host,updated);else host.replaceWith(updated);messages(window.PortalUI?host:updated);
            } catch(error) {status.className='alert alert-danger mt-2';status.textContent=error.message;}
        } finally {busy.delete(form);form.removeAttribute('aria-busy');if(button)button.disabled=false;}
    },true);
})();
