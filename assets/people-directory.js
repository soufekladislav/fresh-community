(()=>{'use strict';
 function init(root){
  const grid=root.querySelector('[data-arc-people-cards]'),more=root.querySelector('[data-arc-people-more]'),status=root.querySelector('[data-arc-people-status]'),sentinel=root.querySelector('[data-arc-people-sentinel]');
  if(!grid||!more||!status||!sentinel)return;
  let cursor=Number(root.dataset.next)||0,busy=false,observer=null,failed=false;
  async function load(){
   if(busy||!cursor)return;
   busy=true;failed=false;more.setAttribute('aria-busy','true');status.textContent='Načítám další profily…';
   try{
    const url=new URL(root.dataset.endpoint,location.href);url.searchParams.set('before',String(cursor));
    const headers={'Accept':'application/json'};if(root.dataset.nonce)headers['X-WP-Nonce']=root.dataset.nonce;
    const response=await fetch(url,{credentials:'same-origin',cache:'no-store',headers});
    if(!response.ok)throw Error('Profily se nepodařilo načíst.');
    const data=await response.json(),next=Number(data.next)||0;
    if(typeof data.html!=='string'||(next&&next>=cursor))throw Error('Neplatná odpověď.');
    const fragment=document.createElement('template');fragment.innerHTML=data.html;
    const ids=new Set(Array.from(grid.querySelectorAll('[data-arc-person]'),el=>el.dataset.arcPerson));
    fragment.content.querySelectorAll('[data-arc-person]').forEach(el=>{if(ids.has(el.dataset.arcPerson))el.remove();else ids.add(el.dataset.arcPerson);});
    grid.append(fragment.content);cursor=next;
    status.textContent=cursor?'':'Zobrazeny všechny dostupné veřejné profily.';
    if(cursor){const href=new URL(more.href,location.href);href.searchParams.set('arc_people_before',String(cursor));more.href=href.toString();}
    else{more.hidden=true;sentinel.hidden=true;observer?.disconnect();}
   }catch(_){failed=true;status.textContent='Další profily se nepodařilo načíst. Zkus to znovu tlačítkem.';}
   finally{busy=false;more.removeAttribute('aria-busy');if(cursor&&!failed&&observer){observer.unobserve(sentinel);observer.observe(sentinel);}}
  }
  more.addEventListener('click',e=>{e.preventDefault();load();});
  if('IntersectionObserver' in window){observer=new IntersectionObserver(entries=>{if(!failed&&entries.some(e=>e.isIntersecting))load();},{rootMargin:'0px 0px 280px 0px'});observer.observe(sentinel);}
 }
 function boot(){document.querySelectorAll('[data-arc-people-directory]').forEach(init);}
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',boot,{once:true});else boot();
})();
