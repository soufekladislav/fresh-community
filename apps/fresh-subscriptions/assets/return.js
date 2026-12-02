(()=>{'use strict';
function boot(){
 const root=document.querySelector('[data-fs-return]');if(!root)return;
 const message=root.querySelector('[data-fs-message]'),retry=root.querySelector('[data-fs-retry]'),spinner=root.querySelector('.fs-spinner');
 let running=false;
 const sleep=ms=>new Promise(resolve=>setTimeout(resolve,ms));
 async function verify(){
  if(running)return;running=true;retry.hidden=true;spinner.hidden=false;
  message.textContent='Ověřujeme úhradu a připravujeme přístup do Premium. Neplať znovu.';
  try{
   for(let i=0;i<6;i++){
    try{
     const r=await fetch(root.dataset.endpoint,{method:'POST',credentials:'same-origin',cache:'no-store',headers:{'Content-Type':'application/json','X-WP-Nonce':root.dataset.nonce},body:JSON.stringify({session_id:root.dataset.session})});
     if(r.status===401||r.status===403){message.textContent='Přihlášení vypršelo. Přihlas se znovu a otevři Premium.';return;}
     if(r.ok){
      const d=await r.json();
      if(d.state==='active'){message.textContent='Premium je aktivní.';location.replace(root.dataset.target);return;}
      if(d.state==='unpaid'||d.state==='invalid'){location.replace(root.dataset.target);return;}
     }
    }catch(_){}
    if(i<5)await sleep(8500);
   }
   message.textContent='Potvrzení zatím nemáme. Aktivace proběhne automaticky po ověření. Pokud jsi zaplatil/a, neplať znovu. Můžeš ověřit stav znovu.';
  }finally{running=false;spinner.hidden=true;retry.hidden=false;}
 }
 retry.addEventListener('click',verify);verify();
}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',boot,{once:true});else boot();
})();