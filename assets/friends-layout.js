/* Keep the existing app navigation outside transformed Elementor wrappers on friends only. */
(()=>{'use strict';
 function boot(){
  if(!document.querySelector('.arc-social-friends'))return;
  const mobile=window.matchMedia('(max-width: 850px)');
  function anchor(){
   if(!mobile.matches)return;
   const nav=document.querySelector('.arc-floating-nav');
   if(!nav||!document.body)return;
   document.body.classList.add('arc-friends-layout');
   if(nav.parentElement!==document.body)document.body.appendChild(nav);
  }
  anchor();
  if(mobile.addEventListener)mobile.addEventListener('change',anchor);
  else if(mobile.addListener)mobile.addListener(anchor);
  window.addEventListener('pageshow',anchor);
 }
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',boot,{once:true});else boot();
})();
