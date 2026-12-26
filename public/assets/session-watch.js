(() => {
    if (!document.querySelector('meta[name="portal-session-watch"]')) return;
    let busy=false, stopped=false, last=-Infinity;
    async function check() {
        if(stopped||busy||document.visibilityState==='hidden'||Date.now()-last<10000)return;
        busy=true;last=Date.now();
        try {
            const response=await fetch(location.href,{credentials:'same-origin',cache:'no-store',redirect:'error',headers:{'X-Portal-Session-Check':'1','Accept':'application/json'}});
            if(!response.ok||!response.headers.get('content-type')?.includes('application/json'))return;
            const state=await response.json();
            if(state.active===false)location.reload();
            else if(state.sso===false){stopped=true;clearInterval(timer);}
        } catch { /* Retry after a transient local connection failure. */ }
        finally {busy=false;}
    }
    const timer=setInterval(check,30000);
    document.addEventListener('visibilitychange',check);
    window.addEventListener('focus',check);
    window.addEventListener('pageshow',event=>{if(event.persisted){last=-Infinity;check();}});
})();
