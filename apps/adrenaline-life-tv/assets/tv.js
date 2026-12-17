/* Adrenaline Life TV — one standard YouTube embed per player, loaded on click. */
(() => {
  'use strict';
  function sourceURL(channel) {
    return channel.kind === 'playlist'
      ? 'https://www.youtube.com/playlist?list=' + encodeURIComponent(channel.ids[0])
      : 'https://www.youtube.com/watch?v=' + encodeURIComponent(channel.ids[0]);
  }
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
    const link = root.querySelector('.altv-source');
    const picker = root.querySelector('.altv-select');
    const buttons = Array.from(root.querySelectorAll('.altv-channel'));
    let current = 0;
    function play(index) {
      const channel = channels[index];
      if (!channel || !Array.isArray(channel.ids) || !channel.ids.length) return;
      current = index;
      if (picker) picker.value = String(index);
      buttons.forEach((b, n) => b.setAttribute('aria-pressed',String(n === index)));
      title.textContent = channel.title;
      credit.textContent = channel.credit || '';
      link.href = sourceURL(channel);
      const iframe = document.createElement('iframe');
      iframe.title = channel.title + ' – YouTube';
      iframe.src = embedURL(channel);
      iframe.setAttribute('allow','accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share; fullscreen');
      iframe.setAttribute('allowfullscreen','');
      iframe.referrerPolicy = 'strict-origin-when-cross-origin';
      screen.replaceChildren(iframe);
      if (document.activeElement === document.body) iframe.focus();
      status.textContent = 'Pokud se video nespustí automaticky, stiskněte přehrát v přehrávači.';
    }
    if (picker) picker.addEventListener('change', () => {
      const index = Number(picker.value);
      if (Number.isInteger(index) && (index !== current || !screen.querySelector('iframe'))) play(index);
    });
    start.addEventListener('click', () => play(current));
    buttons.forEach((button,index) => button.addEventListener('click', () => {
      if (index !== current || !screen.querySelector('iframe')) play(index);
    }));
  }
  function init() { document.querySelectorAll('.altv').forEach(setup); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded',init,{once:true}); else init();
})();
