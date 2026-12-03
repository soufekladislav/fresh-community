(()=>{'use strict';
 function boot(){
  const root=document.querySelector('[data-bf]');if(!root)return;
  root.querySelector('[data-bf-reset]')?.addEventListener('submit',e=>{if(!confirm('Vypnout Buď FIT a odstranit aktuální plán a preference?'))e.preventDefault();});
  root.querySelector('[data-bf-energy-link]')?.addEventListener('click',()=>{const settings=root.querySelector('.bf-settings'),energy=root.querySelector('#bf-energy-settings');if(settings)settings.open=true;if(energy)energy.open=true;});
  if(root.dataset.wait!=='1')return;
  let delay=10000,failures=0;
  async function poll(){
   if(document.visibilityState==='hidden'){setTimeout(poll,15000);return;}
   const ctrl=new AbortController(),timer=setTimeout(()=>ctrl.abort(),12000);
   try{
    const r=await fetch(root.dataset.endpoint,{credentials:'same-origin',cache:'no-store',signal:ctrl.signal,headers:{'X-WP-Nonce':root.dataset.nonce}});
    if(r.status===401||r.status===403){location.reload();return;}
    if(!r.ok)throw Error('status');
    const d=await r.json();failures=0;delay=10000;
    if(!d.paid||d.stamp!==root.dataset.stamp||['attention','limit','ready'].includes(d.status)){location.reload();return;}
    const status=root.querySelector('[data-bf-status]');if(status)status.textContent=Number(d.count)>0?'Připravujeme aktualizaci jídelníčku.':'Připravujeme tvůj jídelníček.';
   }catch(_){failures++;delay=Math.min(60000,10000*2**Math.min(failures,3));}
   finally{clearTimeout(timer);}
   setTimeout(poll,delay);
  }
  setTimeout(poll,delay);
 }
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',boot,{once:true});else boot();
})();
