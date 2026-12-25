import fs from 'node:fs';
import assert from 'node:assert/strict';
import {pathToFileURL} from 'node:url';
import {resolve} from 'node:path';
const {Window}=await import(process.argv[2]?pathToFileURL(resolve(process.argv[2])).href:'happy-dom');
const script=['public/suite-ui.js','assets/js/suite-ui.js','public/assets/suite-ui.js','public/assets/js/suite-ui.js'].find(path=>fs.existsSync(path));
const source=fs.readFileSync(script,'utf8');
const pause=ms=>new Promise(r=>setTimeout(r,ms));
function fixture(reduced=false){
 const w=new Window({url:'https://portal.example.org/'});
 w.matchMedia=()=>({matches:reduced});
 w.document.body.innerHTML='<button id="trigger">Öffnen</button><main><form><input id="draft" name="draft" value="Entwurf"><button type="submit">Speichern</button></form></main>';
 const animations=[];w.HTMLElement.prototype.animate=function(frames,options){animations.push({node:this,frames,options});return{finished:Promise.resolve()};};
 w.eval(source);w.document.dispatchEvent(new w.Event('DOMContentLoaded'));
 return {w,ui:w.PortalUI,animations};
}
{
 const {w,ui}=fixture(),main=w.document.querySelector('main'),button=main.querySelector('button');
 const done=ui.busy(main,{initial:true,shape:'cards'});
 assert.equal(main.getAttribute('aria-busy'),'true');assert.equal(main.querySelector('.suite-skeleton'),null);
 await pause(150);assert(main.querySelector('.suite-skeleton-cards[aria-hidden=true]'));assert(w.document.querySelector('[role=status]'));
 done();await pause(5);assert(!main.hasAttribute('aria-busy'));assert(!main.querySelector('.suite-skeleton'));assert(!w.document.querySelector('[role=status]'));
 const refresh=ui.busy(main);await pause(150);assert(!main.querySelector('.suite-skeleton'));refresh();
 const old=ui.busy(main,{initial:true}),latest=ui.busy(main);old();assert(main.hasAttribute('aria-busy'));latest();await pause(5);assert(!main.hasAttribute('aria-busy'));
 const send=ui.busy(button);await pause(5);assert.equal(button.querySelectorAll('.suite-action-indicator').length,1);send();await pause(5);assert.equal(button.querySelectorAll('.suite-action-indicator').length,0);assert(!button.hasAttribute('aria-busy'));
 const form=main.querySelector('form');form.setAttribute('aria-busy','true');await pause(5);assert(button.querySelector('.suite-action-indicator'));form.removeAttribute('aria-busy');await pause(5);assert(!button.querySelector('.suite-action-indicator'));
 w.close();console.log('PASS delayed first-load skeleton, refresh, superseded request, button and external busy cleanup');
}
{
 const {w,ui}=fixture(),main=w.document.querySelector('main'),draft=w.document.querySelector('#draft');draft.focus();
 const next=w.document.createElement('main');next.innerHTML='<h1>Aktualisiert</h1>';next.append(draft.closest('form'));
 ui.morph(main,next);assert.equal(w.document.querySelector('main'),main);assert.equal(w.document.querySelector('#draft'),draft);assert.equal(draft.value,'Entwurf');
 draft.focus();const replacement=w.document.createElement('main');replacement.innerHTML='<input id="draft" name="draft" value="Gespeichert">';ui.morph(main,replacement);
 assert.equal(w.document.activeElement.id,'draft');
 const source=w.document.querySelector('#trigger');source.focus();ui.morph(main,w.document.createElement('main'));assert(w.document.activeElement===source);
 w.close();console.log('PASS stable host, retained draft nodes and predictable focus after region updates');
}
{
 const {w,ui,animations}=fixture(),source=w.document.querySelector('#trigger'),popup=w.document.createElement('div');popup.className='dropdown-menu';w.document.body.append(popup);
 source.getBoundingClientRect=()=>({left:310,right:350,top:50,bottom:80,width:40,height:30});
 popup.getBoundingClientRect=()=>({left:250,right:450,top:82,bottom:282,width:200,height:200});w.innerWidth=393;w.innerHeight=800;
 ui.menu(popup,source);assert.equal(popup.style.translate,'-65px 0px');assert(popup.style.transformOrigin);assert(animations.some(a=>a.node===popup));
 Object.defineProperty(w.document.documentElement,'clientWidth',{value:320,configurable:true});w.innerWidth=375;ui.menu(popup,source);assert.equal(popup.style.translate,'-138px 0px');
 source.dataset.bsToggle='dropdown';ui.menu(popup,source);assert.equal(popup.style.translate,'0px 0px');
 popup.classList.add('show');popup.parentElement.append(source);w.dispatchEvent(new w.Event('resize'));assert.equal(popup.style.translate,'0px 0px');
 const button=w.document.createElement('button');button.dataset.bsToggle='dropdown';button.innerHTML='<i class="bi bi-circle-half" data-theme-current-icon></i>';w.document.body.append(button);await pause(5);
 const count=animations.length;button.querySelector('i').className='bi bi-sun';await pause(10);assert(animations.length>count);assert(!button.querySelector('.suite-icon-ghost'));
 // A navigated page must still be observed after the body is replaced.
 const body=w.document.createElement('body');body.innerHTML='<form aria-busy="true"><button>Neu</button></form>';w.document.body.replaceWith(body);await pause(5);assert(body.querySelector('.suite-action-indicator'));
 w.close();console.log('PASS menu origin and viewport correction, Bootstrap icon crossfade and dynamic navigation');
}
for(const reduced of [false,true]){
 const {w,ui,animations}=fixture(reduced),source=w.document.querySelector('#trigger');source.focus();
 const promise=ui.confirm('Test <script>unsafe</script>',{source,label:'Löschen'});await pause(5);
 const dialog=w.document.querySelector('dialog');assert(dialog.open);assert(!dialog.querySelector('script'));assert(w.document.activeElement===dialog.querySelector('[data-cancel]'));assert.equal(await ui.confirm('Doppelt'),false);
 dialog.dispatchEvent(new w.Event('cancel',{cancelable:true}));assert.equal(await promise,false);assert(w.document.activeElement===source);assert(!w.document.querySelector('dialog'));
 const second=ui.confirm('Bestätigen',{source});await pause(5);w.document.querySelector('[data-ok]').click();assert.equal(await second,true);
 if(reduced)assert.equal(animations.length,0);
 w.close();console.log('PASS safe confirmation, Escape, duplicate protection, focus return'+(reduced?' and reduced motion':''));
}
