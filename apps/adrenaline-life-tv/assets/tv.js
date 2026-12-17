/* Adrenaline Life TV — randomized start, consent gate and one visible autoplay. */
(() => {
  'use strict';
  let autoplayClaimed = false;
  let apiPromise;
  function sourceURL(channel) {
    return channel.kind === 'playlist'
      ? 'https://www.youtube.com/playlist?list=' + encodeURIComponent(channel.ids[0])
      : 'https://www.youtube.com/watch?v=' + encodeURIComponent(channel.ids[0]);
  }
  function embedURL(channel, auto) {
    const params = new URLSearchParams({autoplay:auto?'0':'1',playsinline:'1',loop:'1',rel:'0'});
    if (auto) {
      params.set('enablejsapi','1');
      params.set('origin',window.location.origin);
    }
    const base = 'https://www.youtube-nocookie.com/embed/';
    if (channel.kind === 'playlist') {
      params.set('listType','playlist');
      params.set('list',channel.ids[0]);
      return base + 'videoseries?' + params;
    }
    params.set('playlist',channel.ids.length === 1 ? channel.ids[0] : channel.ids.slice(1).join(','));
    return base + encodeURIComponent(channel.ids[0]) + '?' + params;
  }
  function loadAPI() {
    if (window.YT && typeof window.YT.Player === 'function') return Promise.resolve(window.YT);
    if (!apiPromise) apiPromise = new Promise((resolve,reject) => {
      // Do not replace another plugin's global onYouTubeIframeAPIReady callback.
      if (!document.querySelector('script[src*="youtube.com/iframe_api"]')) {
        const script = document.createElement('script');
        script.src = 'https://www.youtube.com/iframe_api';
        script.async = true;
        document.head.appendChild(script);
      }
      let tries = 0;
      const timer = window.setInterval(() => {
        if (window.YT && typeof window.YT.Player === 'function') { window.clearInterval(timer); resolve(window.YT); }
        else if (++tries >= 100) { window.clearInterval(timer); reject(new Error('YouTube API unavailable')); }
      },100);
    }).catch(error => { apiPromise = undefined; throw error; });
    return apiPromise;
  }
  function setup(root) {
    if (root.dataset.altvReady) return;
    const data = root.querySelector('.altv-data');
    if (!data) return;
    let channels;
    try { channels = JSON.parse(data.textContent); } catch { return; }
    if (!Array.isArray(channels) || !channels.length) return;
    root.dataset.altvReady = '1';
    const screen = root.querySelector('.altv-screen');
    const welcome = root.querySelector('.altv-welcome');
    const welcomeTitle = root.querySelector('.altv-welcome-title');
    const start = root.querySelector('.altv-start');
    const title = root.querySelector('.altv-now');
    const credit = root.querySelector('.altv-credit');
    const status = root.querySelector('.altv-status');
    const link = root.querySelector('.altv-source');
    const picker = root.querySelector('.altv-select');
    const buttons = Array.from(root.querySelectorAll('.altv-channel'));
    let current = Math.floor(Math.random() * channels.length), visible = false, autoDone = false;
    let pending = null, frame = null, player = null, explicit = false;
    function hasCMP() { return root.dataset.cmplz === '1' || typeof window.cmplz_cookie_data !== 'undefined' || typeof window.cmplz_has_consent === 'function'; }
    function hasConsent() {
      if (!hasCMP()) return true;
      if (typeof window.cmplz_has_consent !== 'function') return false;
      try {
        if (typeof window.cmplz_has_service_consent === 'function')
          return window.cmplz_has_service_consent('youtube','marketing') === true;
        return window.cmplz_has_consent('marketing') === true;
      }
      catch { return false; }
    }
    function select(index) {
      const channel = channels[index];
      if (!channel || !Array.isArray(channel.ids) || !channel.ids.length) return false;
      current = index;
      if (picker) picker.value = String(index);
      buttons.forEach(b => b.setAttribute('aria-pressed',String(Number(b.dataset.index) === index)));
      title.textContent = channel.title;
      if (welcomeTitle) welcomeTitle.textContent = channel.title;
      credit.textContent = channel.credit || '';
      if (link) link.href = sourceURL(channel);
      return true;
    }
    function clearPlayer() {
      if (player) { try { player.destroy(); } catch {} }
      pending = null;
      player = null;
      frame = null;
      if (welcome) screen.replaceChildren(welcome);
    }
    function play(index, auto = false) {
      if (!select(index)) return;
      if (hasCMP() && !hasConsent()) {
        clearPlayer();
        status.textContent = 'Povol přehrávání z YouTube v nastavení cookies. Přihlášení k účtu AR není potřeba.';
        const manage = document.querySelector && document.querySelector('button.cmplz-manage-consent, .cmplz-manage-consent');
        if (manage) manage.click();
        return;
      }
      if (auto && !hasConsent()) return;
      if (!auto) explicit = true;
      autoDone = true;
      autoplayClaimed = true;
      clearPlayer();
      const iframe = document.createElement('iframe');
      frame = iframe;
      iframe.title = channels[index].title + ' – YouTube';
      iframe.src = embedURL(channels[index],auto);
      iframe.setAttribute('allow','accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share; fullscreen');
      iframe.setAttribute('allowfullscreen','');
      iframe.setAttribute('data-category','marketing');
      iframe.setAttribute('data-service','youtube');
      iframe.referrerPolicy = 'strict-origin-when-cross-origin';
      screen.replaceChildren(iframe);
      if (auto) {
        status.textContent = 'Náhodný kanál · zvuk zapnete v přehrávači.';
        loadAPI().then(YT => {
          if (frame !== iframe || !hasConsent()) return;
          player = new YT.Player(iframe,{events:{
            onReady(e) {
              if (frame !== iframe || !hasConsent()) return;
              // Never start with sound, and re-check visibility after async API load.
              if (!visible || document.visibilityState === 'hidden') {
                pending = e.target;
                return;
              }
              e.target.mute();
              e.target.playVideo();
            },
            onAutoplayBlocked() {
              if (frame === iframe) status.textContent = 'Automatické přehrávání blokuje prohlížeč. Klepněte na přehrát.';
            },
            onError() {
              if (frame === iframe) status.textContent = 'Video není dostupné. Zkuste jiný kanál nebo YouTube.';
            }
          }});
        }).catch(() => {
          if (frame === iframe) status.textContent = 'Spusťte video přímo v přehrávači.';
        });
      } else {
        status.textContent = 'Pokud se video nespustí, klepněte na přehrát.';
      }
    }
    function maybeAuto() {
      if (pending && visible && document.visibilityState !== 'hidden' && hasConsent()) {
        const ready = pending;
        pending = null;
        ready.mute();
        ready.playVideo();
        return;
      }
      if (autoDone || autoplayClaimed || !visible || document.visibilityState === 'hidden' || !hasConsent()) return;
      play(current,true);
    }
    function syncLabel() {
      start.textContent = hasCMP() && !hasConsent() ? 'Nastavit souhlas pro YouTube' : 'Spustit přehrávání';
    }
    function consentChanged() {
      syncLabel();
      if (hasCMP() && !hasConsent()) {
        if (frame) { clearPlayer(); autoDone = false; autoplayClaimed = false; status.textContent = 'YouTube je vypnutý. Povolte jej v nastavení cookies.'; }
        explicit = false;
        return;
      }
      if (!explicit) maybeAuto();
    }
    function choose(index) {
      if (Number.isInteger(index) && (index !== current || !frame)) play(index);
    }
    select(current);
    syncLabel();
    if (hasCMP() && !hasConsent()) status.textContent = 'Pro automatické přehrávání povolte YouTube v nastavení cookies.';
    if (picker) picker.addEventListener('change', () => choose(Number(picker.value)));
    start.addEventListener('click', () => play(current));
    buttons.forEach(button => button.addEventListener('click', () => choose(Number(button.dataset.index))));
    // YouTube requires >50% visible before automatic playback; no IO means click-only.
    if ('IntersectionObserver' in window) {
      const observer = new window.IntersectionObserver(entries => {
        visible = entries.some(entry => entry.isIntersecting && entry.intersectionRatio > 0.5);
        maybeAuto();
      },{threshold:[0,0.51,1]});
      observer.observe(screen);
    }
    ['cmplz_cookie_banner_data','cmplz_enable_category','cmplz_cookie_warning_loaded','cmplz_status_change','cmplz_status_change_service','cmplz_revoke','visibilitychange'].forEach(event => document.addEventListener(event,consentChanged));
    window.addEventListener('load',consentChanged,{once:true});
  }
  function init() { document.querySelectorAll('.altv').forEach(setup); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded',init,{once:true}); else init();
})();
