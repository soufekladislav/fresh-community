/* Keep the existing shortcode content and layout; escape transformed Elementor ancestors. */
(function(){
'use strict';
function init(){
  const bar=Array.from(document.querySelectorAll('.arc-userbar')).find(el=>el.getClientRects().length&&getComputedStyle(el).visibility!=='hidden');
  if(!bar||bar.classList.contains('arc-fixed-topbar'))return;
  const slot=document.createElement('div');
  slot.className='arc-fixed-topbar-slot';slot.setAttribute('aria-hidden','true');
  slot.style.height=bar.getBoundingClientRect().height+'px';
  bar.before(slot);
  document.body.append(bar);
  bar.classList.add('arc-fixed-topbar');
  document.body.classList.add('arc-fixed-topbar-present');
  let scheduled=false;
  function update(){
    scheduled=false;
    const admin=document.getElementById('wpadminbar');
    const offset=admin?Math.max(0,admin.getBoundingClientRect().bottom):0;
    const height=bar.getBoundingClientRect().height;
    document.body.style.setProperty('--arc-fixed-admin-offset',offset+'px');
    document.body.style.setProperty('--arc-fixed-bar-height',height+'px');
    slot.style.height=height+'px';
  }
  function schedule(){if(!scheduled){scheduled=true;requestAnimationFrame(update);}}
  update();
  if(typeof ResizeObserver==='function'){const observer=new ResizeObserver(schedule);observer.observe(bar);}
  window.addEventListener('resize',schedule,{passive:true});
  window.addEventListener('scroll',schedule,{passive:true});
}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init,{once:true});else init();
})();
