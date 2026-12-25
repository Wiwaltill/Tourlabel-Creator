const approved=new WeakSet(), waiting=new WeakSet();
document.addEventListener('submit',async event=>{
    const form=event.target,message=form.dataset.confirm;
    if(!message)return;
    if(approved.delete(form))return;
    event.preventDefault();if(waiting.has(form))return;
    waiting.add(form);const submitter=event.submitter;
    try {
        const accepted=window.PortalUI ? await window.PortalUI.confirm(message,{source:submitter,label:'Bestätigen'}) : window.confirm(message);
        if(accepted && form.isConnected){approved.add(form);form.requestSubmit(submitter?.isConnected?submitter:undefined);}
    } finally {waiting.delete(form);}
});
