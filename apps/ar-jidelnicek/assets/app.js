(()=>{'use strict';
 function boot(){
  const root=document.querySelector('[data-bf]');if(!root)return;
  root.querySelector('[data-bf-reset]')?.addEventListener('submit',e=>{if(!confirm('Vypnout Buď FIT a odstranit aktuální plán a preference?'))e.preventDefault();});
  if(root.dataset.wait!=='1')return;
  let attempts=0,uncertain=0;async function poll(){
   if(document.visibilityState==='hidden'){setTimeout(poll,12000);return;}
   if(++attempts>35){const s=root.querySelector('[data-bf-status]');if(s)s.textContent='Příprava probíhá. Jídelníček bude dostupný po dokončení.';return;}
   try{
    const r=await fetch(root.dataset.endpoint,{credentials:'same-origin',cache:'no-store',headers:{'X-WP-Nonce':root.dataset.nonce}});
    if(r.status===401||r.status===403){location.reload();return;}
    if(r.ok){const d=await r.json();const s=root.querySelector('[data-bf-status]');if(s)s.textContent=!d.paid?'Premium není aktivní.':(d.status==='generating'?'AI právě připravuje jídelníček.':d.queued?'Čekáme na dokončení dřívější AI úlohy.':(!d.last_tick||Date.now()/1000-d.last_tick>180?'Čeká na CRON – správce musí ověřit serverovou úlohu.':'Čekáme na serverové zpracování.'))+' Připraveno '+d.count+' ze 7 dní.';uncertain=d.status==='uncertain'?uncertain+1:0;if(!d.paid||Number(d.count)!==Number(root.dataset.count)||uncertain>=3||['error','invalid','limit','missing_key'].includes(d.status)){location.reload();return;}}
   }catch(_){}
   setTimeout(poll,10000);
  }
  setTimeout(poll,10000);
 }
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',boot,{once:true});else boot();
})();
