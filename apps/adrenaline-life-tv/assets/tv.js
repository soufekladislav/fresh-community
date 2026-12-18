/* Adrenaline Life TV — one standard YouTube embed per player, loaded on click. */
(() => {
  'use strict';
  function embedURL(channel) {
    const params = new URLSearchParams({autoplay:'1', playsinline:'1', loop:'1', rel:'0'});
    const base = 'https://www.youtube-nocookie.com/embed/';
    if (channel.kind === 'playlist') {
      params.set('listType','playlist');
      params.set('list',channel.ids[0]);
      return base + 'videoseries?' + params;
    }
    // A native YouTube video queue, not a server-side retransmission.
    params.set('playlist',channel.ids.length === 1 ? channel.ids[0] : channel.ids.slice(1).join(','));
    return base + encodeURIComponent(channel.ids[0]) + '?' + params;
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
    const start = root.querySelector('.altv-start');
    const title = root.querySelector('.altv-now');
    const credit = root.querySelector('.altv-credit');
    const status = root.querySelector('.altv-status');
    const welcome = root.querySelector('.altv-welcome');
    const buttons = Array.from(root.querySelectorAll('.altv-channel'));
    let current = 0;
    function play(index) {
      const channel = channels[index];
      if (!channel || !Array.isArray(channel.ids) || !channel.ids.length) return;
      current = index;
      buttons.forEach((b, n) => b.setAttribute('aria-pressed',String(Number(b.dataset.index) === index)));
      title.textContent = channel.title;
      credit.textContent = channel.credit || '';

      const iframe = document.createElement('iframe');
      iframe.title = channel.title + ' – YouTube';
      iframe.src = embedURL(channel);
      iframe.setAttribute('allow','accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share; fullscreen');
      iframe.setAttribute('allowfullscreen','');
      iframe.referrerPolicy = 'strict-origin-when-cross-origin';
      screen.replaceChildren(iframe);
      
      status.textContent = 'Pokud se video nespustí automaticky, stiskněte přehrát v přehrávači.';
    }
    start.addEventListener('click', () => play(current));
    document.addEventListener('cmplz_revoke', () => {
      if (welcome) {
        screen.replaceChildren(welcome);
        root.querySelector('.altv-welcome-title').textContent = channels[current].title;
        status.textContent = '';
      }
    });
    buttons.forEach(button => button.addEventListener('click', () => {
      const index = Number(button.dataset.index);
      play(index);
    }));
  }
  function init() { document.querySelectorAll('.altv').forEach(setup); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded',init,{once:true}); else init();
})();
