(function () {
  'use strict';

  const STATUS = {
    open: {label: 'V provozu', css: 'open', color: '#58b96b'},
    partial: {label: 'Částečný provoz', css: 'partial', color: '#e5aa3d'},
    closed: {label: 'Mimo provoz', css: 'closed', color: '#cf6b63'},
    unknown: {label: 'Stav neověřen', css: 'unknown', color: '#8b959f'}
  };
  const COUNTRIES = {CZ:'Česko',SK:'Slovensko',AT:'Rakousko',DE:'Německo',PL:'Polsko',CH:'Švýcarsko',FR:'Francie'};
  const $ = (root, selector) => root.querySelector(selector);

  function element(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = String(text);
    return node;
  }
  function link(text, href, className) {
    if (!href || !/^https:\/\//i.test(href)) return null;
    const a = element('a', className || 'arh-link', text);
    a.href = href; a.target = '_blank'; a.rel = 'noopener noreferrer';
    return a;
  }
  function normalize(s) { return String(s||'').normalize('NFD').replace(/[̀-ͯ]/g,'').toLowerCase(); }
  function stateFor(resort) { const f=freshness(resort);return f.known&&!f.stale?(STATUS[resort.status] || STATUS.unknown):STATUS.unknown; }
  function fmtDt(value) {
    const t = Date.parse(value);
    return Number.isFinite(t) ? new Intl.DateTimeFormat('cs-CZ',{day:'numeric',month:'numeric',hour:'2-digit',minute:'2-digit'}).format(new Date(t)) : '';
  }
  function freshness(resort) {
    if (!resort.report_updated_at) return {known:false,stale:false,label: resort.checked_at ? 'Bez času hlášení' : 'Bez datového hlášení'};
    const time = Date.parse(resort.report_updated_at);
    if (!Number.isFinite(time)) return {known:false,stale:true,label:'Čas hlášení je neplatný'};
    const age = Date.now() - time;
    return {known:true,stale:age > 48*3600000,label:'Hlášení areálu: ' + fmtDt(resort.report_updated_at)};
  }
  function statusBadge(resort) {
    const age = freshness(resort); const source = stateFor(resort);
    if (age.stale) return element('span','arh-pill arh-pill-stale','Starší hlášení');
    if (!age.known) return element('span','arh-pill arh-pill-unknown','Veřejné zdroje');
    return element('span','arh-pill arh-pill-' + source.css, source.label);
  }
  function metric(label, value, note, accent) {
    const box = element('div','arh-metric' + (accent ? ' is-accent' : ''));
    box.append(element('span','arh-metric-label',label));
    box.append(element('strong','', value === null || value === undefined || value === '' ? '—' : value));
    if (note) box.append(element('span','arh-metric-note',note));
    return box;
  }
  function verifiedChip(label, ok) {
    return element('span','arh-chip ' + (ok ? 'is-ok' : 'is-muted'), label);
  }
  function hasWeather(r) {
    const w=r.weather;
    return !!(w && w.source === 'MET Norway – modelová předpověď' && w.valid_at && Date.parse(w.valid_at) > Date.now() - 12*3600000 && Date.parse(w.valid_at) < Date.now()+3*3600000);
  }
  function weatherLabel(r) {
    if (!hasWeather(r)) return 'Počasí bez dat';
    const t = (r.weather.temperature ?? '—') + ' °C';
    return t + ' · model';
  }

  function photoValid(p){return p&&/^https:\/\/(?:upload|thumb)\.wikimedia\.org\/wikipedia\/commons\//i.test(p.image||'')&&/^https:\/\/commons\.wikimedia\.org\/wiki\/File:/i.test(p.source||'')&&p.author&&p.license;}
  function priceFor(r){
    if(r.skipass_price&&r.skipass_price_date)return {text:r.skipass_price,note:'Platnost: '+r.skipass_price_date,url:r.price_url||r.skipass_url};
    const data=r.auto_price;if(!data||!data.text)return null;
    const now=new Date(), y=now.getFullYear()-(now.getMonth()<6?1:0), season=y+'/'+String(y+1).slice(-2);
    if(data.season&&data.season!==season&&data.season!==y+'/'+(y+1))return null;
    return data;
  }
  function start(root) {
    const dataTag = $(root,'[data-arh-data]');
    let records = [];
    try { records = JSON.parse(dataTag.textContent); } catch (e) { records = []; }
    if (!Array.isArray(records)) records = [];
    const resorts = records.filter(r => Number.isFinite(r.lat) && Number.isFinite(r.lng));
    const search = $(root,'[data-arh-search]');
    const region = $(root,'[data-arh-region]');
    const country = $(root,'[data-arh-country]');
    const list = $(root,'[data-arh-list]');
    const detail = $(root,'[data-arh-detail]');
    const count = $(root,'[data-arh-count]');
    const mapNode = $(root,'[data-arh-map]');
    const fallback = $(root,'[data-arh-map-fallback]');
    let selected = null; let map = null; let pisteMap = null; let pisteObserver = null; const marks = new Map(); let matches = resorts;

    Object.entries(COUNTRIES).forEach(([code,name])=>{ const opt=element('option','',name); opt.value=code; country.append(opt); });
    function updateRegions() {
      const previous=region.value;
      const names=[...new Set(resorts.filter(r=>!country.value||r.country===country.value).map(r=>r.region).filter(Boolean))].sort((a,b)=>a.localeCompare(b,'cs'));
      region.replaceChildren();const all=element('option','','Všechna pohoří');all.value='';region.append(all);
      names.forEach(name=>{const opt=element('option','',name);opt.value=name;region.append(opt);});
      region.value=names.includes(previous)?previous:'';
    }
    updateRegions();

    function updateDetails(r) {
      if(pisteObserver){pisteObserver.disconnect();pisteObserver=null;} if(pisteMap){pisteMap.remove();pisteMap=null;}
      detail.replaceChildren();
      if (!r) { detail.append(element('p','arh-empty','Vyber areál v mapě nebo v seznamu.')); return; }

      const hero = element('div','arh-detail-hero');
      const head = element('div','arh-detail-head');
      const headings = element('div');
      headings.append(element('div','arh-detail-overline', (COUNTRIES[r.country] || r.country) + ' / ' + (r.region || 'Lyžování')));
      headings.append(element('h2','',r.name));
      const chips = element('div','arh-chips');
      chips.append(statusBadge(r));
      
      
      if (hasWeather(r)) chips.append(verifiedChip(weatherLabel(r), true));
      headings.append(chips); if(r.intro) headings.append(element('p','arh-intro',r.intro));
      head.append(headings);
      hero.append(head);

      const topMetrics = element('div','arh-top-metrics');
      const station=r.station_snow; const freshStation=station&&Number.isFinite(Number(station.cm))&&station.cm!==null&&Date.parse(station.observed_at)>Date.now()-72*3600000&&Date.parse(station.observed_at)<Date.now()+300000;
      if(freshStation){topMetrics.append(metric('Přírodní sníh v okolí',station.cm+' cm',station.station+' · '+fmtDt(station.observed_at),true));}
      topMetrics.append(
        metric('Sníh na sjezdovkách', r.snow_cm !== null && freshness(r).known && !freshness(r).stale ? r.snow_cm + ' cm' : '—', 'hlášení areálu', true),
        metric('Sjezdovky', r.slopes_open !== null && freshness(r).known && !freshness(r).stale ? (r.slopes_total !== null ? r.slopes_open + ' / ' + r.slopes_total : String(r.slopes_open)) : '—', 'v provozu'),
        metric('Lanovky a vleky', r.lifts_open !== null && freshness(r).known && !freshness(r).stale ? (r.lifts_total !== null ? r.lifts_open + ' / ' + r.lifts_total : String(r.lifts_open)) : '—', 'v provozu')
      );
      Array.from(topMetrics.children).forEach(n=>{if(n.querySelector('strong').textContent==='—')n.remove();});if(topMetrics.childNodes.length)hero.append(topMetrics);
      detail.append(hero);

      const info = element('div','arh-info-panels');
      if(freshStation){const snow=element('section','arh-panel');snow.append(element('h3','arh-section-title','Naměřený sníh · ČHMÚ'));const grid=element('div','arh-report');grid.append(metric('Přírodní sníh',station.cm+' cm',null,true));if(station.new_cm!=null)grid.append(metric('Nový sníh',station.new_cm+' cm',null));snow.append(grid,element('p','arh-panel-copy',station.station+' · '+(station.elevation??'—')+' m n. m. · '+station.distance_km+' km od areálu · '+fmtDt(station.observed_at)));const credit=link('ČHMÚ · CC BY 4.0',station.source_url);if(credit)snow.append(credit);snow.append(element('p','arh-panel-copy','Měření v okolí, nikoli výška sněhu na upravené sjezdovce.'));info.append(snow);}
      const reportCard = element('section','arh-panel');
      reportCard.append(element('h3','arh-section-title','Sněhové zpravodajství'));
      reportCard.append(element('p','arh-panel-copy', freshness(r).label + (r.source_name ? ' · Zdroj: ' + r.source_name : '')));
      if (r.snow_cm !== null || r.slopes_open !== null || r.lifts_open !== null || (r.status && r.status !== 'unknown')) {
        const reportGrid = element('div','arh-report');
        reportGrid.append(
          metric('Stav areálu', stateFor(r).label, null),
          metric('Sníh', r.snow_cm !== null ? r.snow_cm + ' cm' : '—', null),
          metric('Sjezdovky', r.slopes_open !== null ? (r.slopes_total !== null ? r.slopes_open + ' / ' + r.slopes_total : String(r.slopes_open)) : '—', null),
          metric('Lanovky', r.lifts_open !== null ? (r.lifts_total !== null ? r.lifts_open + ' / ' + r.lifts_total : String(r.lifts_open)) : '—', null)
        );
        Array.from(reportGrid.children).forEach(n=>{if(n.querySelector('strong').textContent==='—')n.remove();}); reportCard.append(reportGrid);
      } else {
        reportCard.append(element('p','arh-empty','Aktuální provozní hlášení zatím není připojené. Použij oficiální sněhové zpravodajství areálu.'));
      }
      if (freshness(r).stale) reportCard.append(element('p','arh-warning','Poslední hlášení areálu je starší než 48 hodin. Před odjezdem vše ověř na webu provozovatele.'));
      if(r.snow_cm!==null||r.slopes_open!==null||r.lifts_open!==null||stateFor(r)!==STATUS.unknown)info.append(reportCard);

      const weatherCard = element('section','arh-panel');
      weatherCard.append(element('h3','arh-section-title','Počasí – modelová předpověď'));
      if (hasWeather(r)) {
        const w = r.weather;
        const source = w.source || 'Model počasí';
        weatherCard.append(element('p','arh-panel-copy', source + ' · platnost ' + fmtDt(w.valid_at)));
        const weatherGrid = element('div','arh-report');
        weatherGrid.append(
          metric('Teplota', w.temperature != null ? w.temperature + ' °C' : '—', null, true),
          metric('Vítr', w.wind != null ? w.wind + ' km/h' : '—', null),
          metric('Srážky nyní', w.precipitation != null ? w.precipitation + ' mm' : '—', null),
          metric('Pravd. srážek', w.precipitation_probability != null ? w.precipitation_probability + ' %' : '—', null)
        );
        Array.from(weatherGrid.children).forEach(n=>{if(n.querySelector('strong').textContent==='—')n.remove();}); weatherCard.append(weatherGrid);
      } else {
        weatherCard.append(element('p','arh-empty','Předpověď momentálně není k dispozici.'));
      }
      if(hasWeather(r)) info.append(weatherCard);
      if(info.childNodes.length)detail.append(info);
      const piste=element('section','arh-panel arh-panel-links');
      const terrain=r.terrain && typeof r.terrain==='object' ? r.terrain : null;
      const trail=element('div','arh-trails');
      const len=terrain?.length || {};
      const n=v=>Number.isFinite(Number(v))&&v!==null&&v!==''&&v!==undefined?Number(v).toLocaleString('cs-CZ',{maximumFractionDigits:2}):null;
      [['Celkem',r.piste_km || terrain?.total_km,'total'],['Zelené',len.green,'green'],['Modré',r.blue_km || len.blue,'blue'],['Červené',r.red_km || len.red,'red'],['Černé',r.black_km || len.black,'black'],['Freeride / extrémní',len.orange,'orange'],['Bez klasifikace',len.other,'other']].forEach(([label,v,c])=>{
        if(n(v)!==null&&Number(v)>0){const tile=element('div','arh-trail '+c);tile.append(element('span','',label),element('strong','',n(v)+' km'));trail.append(tile);}
      });
      if(trail.childNodes.length){
        piste.append(element('h3','arh-section-title','Sjezdovky'),trail);
        if(terrain){
          const extra=element('div','arh-trails arh-terrain-extra');
          if(terrain.min_elevation!=null&&terrain.max_elevation!=null)extra.append(element('span','',n(terrain.min_elevation)+'–'+n(terrain.max_elevation)+' m n. m.'));
          if(terrain.lifts!=null)extra.append(element('span','',n(terrain.lifts)+' lanovek a vleků v mapě'));
          if(extra.childNodes.length)piste.append(extra);
          const credit=element('p','arh-panel-copy','Mapované délky, nikoli aktuálně otevřené tratě. Zdroj: OpenSkiData / OpenSkiMap.org, © OpenStreetMap contributors (ODbL), Skimap.org, Who’s On First, © Mapterhorn. ');
          const source=link('Mapová data',terrain.source_url), exp=link('Otevřený export',r.terrain_export);if(source)credit.append(source);if(exp){credit.append(document.createTextNode(' · '),exp);}piste.append(credit);
        }
        detail.append(piste);
      }
      const visual=element('section','arh-panel arh-panel-links arh-visual');visual.append(element('h3','arh-section-title','Živé snímky z webkamer'));
      const cams=Array.isArray(r.live_cameras)?r.live_cameras:[];
      const gallery=element('div','arh-live-gallery');
      cams.forEach(c=>{if(!c||!/^https:\/\/www\.foto-webcam\.eu\/webcam\/[a-z0-9_-]+\/$/.test(c.url)||c.image!==c.url+'current/720.jpg')return;const fig=element('figure','arh-live-figure');const a=link('',c.url);const im=element('img','arh-live-img');im.src=c.image;im.alt=c.name;im.loading='lazy';im.addEventListener('error',()=>fig.remove(),{once:true});a.append(im);fig.append(a,element('figcaption','',c.name+' · '+c.distance_km+' km od polohy areálu'));const credit=link('www.foto-webcam.eu',c.url);fig.append(credit);gallery.append(fig);});
      if(r.camera_image_url&&r.camera_url&&/^https:\/\//i.test(r.camera_image_url)){const fig=element('figure','arh-live-figure');const a=link('',r.camera_url);if(a){const im=element('img','arh-live-img');im.src=r.camera_image_url;im.loading='lazy';im.alt='Webkamera '+r.name;im.addEventListener('error',()=>fig.remove(),{once:true});a.append(im);fig.append(a,element('figcaption','','Webkamera · čas snímku podle zdroje'));gallery.append(fig);}}
      if(gallery.childNodes.length){visual.append(gallery,element('p','arh-panel-copy','Poslední snímky poskytovatele, čas pořízení je uveden u zdroje.'));detail.append(visual);}
      if(r.photo_url&&/^https:\/\//i.test(r.photo_url)){const fig=element('figure','arh-panel arh-panel-links');const img=element('img','arh-resort-photo');img.src=r.photo_url;img.alt=r.name;img.loading='lazy';img.referrerPolicy='no-referrer';fig.append(img,element('figcaption','arh-panel-copy','Fotografie areálu · datum pořízení není známo'));img.addEventListener('error',()=>fig.remove(),{once:true});detail.append(fig);}
      const photos=Array.isArray(r.gallery)?r.gallery.slice(0,5):[];
      if(photos.length){
        const panel=element('section','arh-panel arh-panel-links arh-photo-panel');
        panel.append(element('h3','arh-section-title','Fotogalerie areálu a okolí'),element('p','arh-panel-copy','Fotografie z různých období – nejedná se o aktuální sněhové zpravodajství.'));
        const rail=element('div','arh-photo-rail');
        photos.forEach(photo=>{
          if(!photo||!/^https:\/\/(?:upload|thumb)\.wikimedia\.org\/wikipedia\/commons\//i.test(photo.image)||!/^https:\/\/commons\.wikimedia\.org\/wiki\/File:/i.test(photo.source)||!photo.author||!photo.license) return;
          const fig=element('figure','arh-photo-card');const a=link('',photo.source);const img=element('img','arh-photo-image');img.alt=photo.title||r.name;img.loading='lazy';img.decoding='async';img.referrerPolicy='no-referrer';
          img.addEventListener('error',()=>{fig.remove();if(!rail.childElementCount)panel.remove();},{once:true});img.src=photo.image;a.append(img);fig.append(a);
          const cap=element('figcaption','arh-photo-caption');cap.append(element('strong','',photo.title||r.name));const d=String(photo.date||'').match(/^\d{4}(?:-\d{2})?(?:-\d{2})?/);if(d)cap.append(element('small','',d[0]));
          const credit=element('small','',photo.author+' · ');const lic=link(photo.license,photo.license_url);if(lic)credit.append(lic);else credit.append(document.createTextNode(photo.license));credit.append(document.createTextNode(' · '));const src=link('Wikimedia Commons',photo.source);if(src)credit.append(src);cap.append(credit);if(photo.credit&&photo.credit!==photo.author&&photo.credit.toLowerCase()!=='own work')cap.append(element('small','',photo.credit));fig.append(cap);rail.append(fig);
        });
        if(rail.childElementCount){panel.append(rail);detail.append(panel);}
      }
      const mapPanel=element('section','arh-panel arh-panel-links');mapPanel.append(element('h3','arh-section-title','Mapa sjezdovek'));const pisteNode=element('div','arh-piste-map');mapPanel.append(pisteNode,element('p','arh-panel-copy','Mapované tratě a lanovky; barvy označují obtížnost, nikoli otevřenost.'));const original=link('Oficiální plán sjezdovek',r.piste_url,'arh-action');if(original)mapPanel.append(original);detail.append(mapPanel);
      const drawPistes=()=>{if(!pisteNode.isConnected||typeof window.L==='undefined')return;pisteMap=L.map(pisteNode,{scrollWheelZoom:true,zoomControl:true,attributionControl:true,minZoom:11,maxZoom:17,maxBounds:[[r.lat-.18,r.lng-.25],[r.lat+.18,r.lng+.25]]}).setView([r.lat,r.lng],13);pisteMap.attributionControl.setPrefix(false);L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png',{maxZoom:17,attribution:'© OpenStreetMap contributors'}).addTo(pisteMap);L.tileLayer('https://tiles.opensnowmap.org/pistes/{z}/{x}/{y}.png',{maxZoom:17,attribution:'© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a> (ODbL) · <a href="https://www.opensnowmap.org/">OpenSnowMap</a> (CC BY-SA)'}).addTo(pisteMap);L.circleMarker([r.lat,r.lng],{radius:5,color:'#e40058'}).addTo(pisteMap);};
      if('IntersectionObserver' in window){pisteObserver=new IntersectionObserver(entries=>{if(pisteNode.isConnected&&entries.some(e=>e.isIntersecting)){pisteObserver.disconnect();pisteObserver=null;drawPistes();}},{rootMargin:'100px'});pisteObserver.observe(pisteNode);}else requestAnimationFrame(drawPistes);
      const priceData=priceFor(r);
      if(priceData&&priceData.text){
        const price=element('section','arh-panel arh-panel-links arh-price');price.append(element('h3','arh-section-title','Orientační cena skipasu'),element('strong','arh-price-value',priceData.text));
        if(Array.isArray(priceData.rows)&&priceData.rows.length){
          const table=element('table','arh-price-table');const head=element('thead');const tr=element('tr');['Skipas / tarif','Dospělý','Mládež','Dítě','Senior'].forEach(x=>tr.append(element('th','',x)));head.append(tr);table.append(head);
          const body=element('tbody');priceData.rows.slice(0,20).forEach(row=>{const line=element('tr');const label=element('td','',row.duration||'');if(row.context)label.append(element('small','',row.context));line.append(label);['adult','youth','child','senior'].forEach(k=>line.append(element('td','',row[k]||'—')));body.append(line);});table.append(body);const wrap=element('div','arh-price-scroll');wrap.append(table);price.append(wrap);
        }
        if(priceData.note)price.append(element('p','arh-panel-copy',priceData.note));
        if(priceData.checked_at){const checked=Date.parse(priceData.checked_at);price.append(element('p','arh-panel-copy','Kontrola ceníku: '+fmtDt(priceData.checked_at)+(Date.now()-checked>7*86400000?' · Před nákupem ověř aktuální cenu.':'')));}
        const a=link('Otevřít aktuální ceník',priceData.url||r.price_url||r.skipass_url,'arh-action arh-action-primary');if(a)price.append(a);detail.append(price);
      }
      const news=Array.isArray(r.news)?r.news.filter(item=>item&&item.title&&item.url&&item.published_at&&Date.parse(item.published_at)>Date.now()-90*86400000).slice(0,1):[];
      if(r.facebook_url || r.instagram_url || news.length){
        const social=element('section','arh-panel arh-panel-links arh-social');social.append(element('h3','arh-section-title','Aktuálně z areálu'));
        if(news.length){social.append(element('p','arh-panel-copy','Poslední zpráva z webu areálu'));const items=element('div','arh-news');news.forEach(item=>{const a=link(item.title,item.url,'arh-news-item');if(a){a.append(element('small','',fmtDt(item.published_at)));items.append(a);}});social.append(items);}
        const socials=element('div','arh-detail-links');[link('Facebook',r.facebook_url,'arh-action'),link('Instagram',r.instagram_url,'arh-action')].filter(Boolean).forEach(a=>socials.append(a));social.append(socials);detail.append(social);
      }
      if(r.rating_text&&r.rating_source_url){const rating=element('section','arh-panel arh-panel-links');rating.append(element('h3','arh-section-title','Hodnocení'),element('p','',r.rating_text));const a=link('Zdroj hodnocení',r.rating_source_url);if(a)rating.append(a);detail.append(rating);}

      const linkPanel = element('section','arh-panel arh-panel-links');
      linkPanel.append(element('h3','arh-section-title','Kam dál'));
      const linkCopy = [];
      if (r.links_checked_at) linkCopy.push('Odkazy ověřeny ' + fmtDt(r.links_checked_at));
      linkPanel.append(element('p','arh-panel-copy', linkCopy.join(' · ') || 'Přechody na externí zdroje a mapy.'));
      const links = element('div','arh-detail-links');
      [
        link('Zobrazit webkamery', r.camera_url, 'arh-action arh-action-primary'),
        link('Sněhové zpravodajství', r.report_url, 'arh-action'),
        link('Web areálu', r.official_url, 'arh-action'),
        link('Google Maps a recenze', r.google_maps_url, 'arh-action'), link('Skipasy',r.skipass_url,'arh-action'), link('Ceník',r.price_url,'arh-action'), link('Mapa sjezdovek',r.piste_url,'arh-action'), link('Ubytování – Booking.com',r.booking_url,'arh-action')
      ].filter(Boolean).forEach(a => {const norm=u=>u.replace(/\/$/,'');if(!Array.from(detail.querySelectorAll('a[href]')).some(x=>norm(x.href)===norm(a.href))&&!Array.from(links.children).some(x=>norm(x.href)===norm(a.href)))links.append(a);});
      linkPanel.append(links);
      detail.append(linkPanel);
    }

    function selectResort(r, zoom, scroll = false) {
      selected = r; updateDetails(r); renderList();
      if (map && marks.has(r.id)) {
        if(scroll){map.closePopup();}else{map.panTo([r.lat,r.lng]); if (zoom && map.getZoom() < 10) map.setZoom(10); marks.get(r.id).openPopup();}
      }
      if(scroll){requestAnimationFrame(()=>{detail.setAttribute('tabindex','-1');detail.focus({preventScroll:true});detail.scrollIntoView({behavior:window.matchMedia('(prefers-reduced-motion: reduce)').matches?'auto':'smooth',block:'start'});});}
    }

    function renderList() {
      list.replaceChildren(); count.textContent = matches.length + ' areálů';
      if (!matches.length) { list.append(element('p','arh-empty','Tomuto filtru neodpovídá žádný areál.')); return; }
      const frag = document.createDocumentFragment();
      matches.forEach(r => {
        const card = element('button','arh-item' + (selected && selected.id === r.id ? ' is-active' : ''));
        card.type='button'; card.dataset.id=r.id;card.setAttribute('aria-pressed',String(!!selected&&selected.id===r.id));
        const photo=(Array.isArray(r.gallery)?r.gallery:[]).find(photoValid);
        const manual=/^https:\/\//i.test(r.photo_url||'')?r.photo_url:null;
        if(manual||photo){const cover=element('span','arh-item-cover');const img=element('img','arh-item-photo');img.alt='';img.loading='lazy';img.decoding='async';img.referrerPolicy='no-referrer';img.addEventListener('error',()=>{if(manual&&photo&&img.src!==photo.image){img.src=photo.image;credit.textContent=photo.author+' · '+photo.license+' · Wikimedia Commons';}else cover.remove();});const credit=element('small','arh-item-credit',manual?'Fotografie areálu':photo.author+' · '+photo.license+' · Wikimedia Commons');cover.append(img,credit);img.src=manual||photo.image;card.append(cover);}

        const top = element('div','arh-item-top');
        top.append(element('span','arh-item-name',r.name), statusBadge(r));
        const meta = element('div','arh-item-region',[COUNTRIES[r.country],r.region].filter(Boolean).join(' · '));
        const chips = element('div','arh-item-chips');
        if (r.snow_cm !== null && freshness(r).known && !freshness(r).stale) chips.append(verifiedChip(r.snow_cm + ' cm sněhu', true));
        const listedPrice=priceFor(r);if(listedPrice)chips.append(verifiedChip(listedPrice.text,true));
        if(r.piste_km || r.terrain?.total_km)chips.append(verifiedChip((r.piste_km || r.terrain.total_km)+' km tratí',true));
        if (hasWeather(r)) chips.append(verifiedChip((r.weather.temperature ?? '—') + ' °C', true));
        if (r.station_snow && Date.parse(r.station_snow.observed_at)>Date.now()-72*3600000) chips.append(verifiedChip(r.station_snow.cm+' cm v okolí',true));
        const foot = element('div','arh-item-bottom');
        foot.append(meta);
        if (chips.childNodes.length) foot.append(chips);
        card.append(top, foot);
        card.addEventListener('click', () => selectResort(r,true,true));
        frag.append(card);
      });
      list.append(frag);
    }

    function renderMap() {
      if (!map) return;
      marks.forEach(marker => map.removeLayer(marker)); marks.clear();
      matches.forEach(r => {
        const style = stateFor(r);
        const marker = L.circleMarker([r.lat,r.lng], {color:'#ffffff',weight:2,fillColor:style.color,fillOpacity:0.98,radius:selected && selected.id===r.id ? 12 : 9});
        const popup = element('div','arh-popup');
        popup.append(element('strong','',r.name),element('span','', [COUNTRIES[r.country],r.region].filter(Boolean).join(' · ')));
        const pick = element('button','arh-popup-select','Zobrazit informace'); pick.type='button'; pick.addEventListener('click', (e) => {e.stopPropagation();selectResort(r,false,true);}); popup.append(pick);
        marker.bindPopup(popup);
        marker.on('click', () => selectResort(r,false,true)); marker.addTo(map); marks.set(r.id,marker);
      });
      if (!matches.length) return;
      const bounds = L.latLngBounds(matches.map(r => [r.lat,r.lng]));
      if (matches.length === 1) map.setView(bounds.getCenter(),11);
      else map.fitBounds(bounds,{paddingTopLeft:[28,28],paddingBottomRight:[mapNode.clientWidth>740?Math.round(mapNode.clientWidth*.36):28,28],maxZoom:9});
    }

    function filter() {
      const text = normalize(search.value.trim()); const reg = region.value; const c = country.value;
      matches = resorts.filter(r => (!text || normalize(r.name + ' ' + r.region + ' ' + (COUNTRIES[r.country] || '')).includes(text)) && (!c || c===r.country) && (!reg || r.region===reg));
      if (!selected || !matches.some(x => x.id === selected.id)) selected = matches[0] || null;
      renderList(); renderMap(); updateDetails(selected);
    }

    search.addEventListener('input',filter);region.addEventListener('change',filter);country.addEventListener('change',()=>{updateRegions();filter();});
    selected = resorts[0] || null; renderList(); updateDetails(selected);
    if (typeof window.L === 'undefined') { mapNode.hidden = true; fallback.hidden = false; return; }
    try {
      map = L.map(mapNode,{scrollWheelZoom:true,zoomControl:true}).setView([49.85,15.25],7);
      map.attributionControl.setPrefix(false);
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{ maxZoom:18, attribution:'© <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap contributors</a>' }).addTo(map);
      renderMap(); requestAnimationFrame(() => map.invalidateSize());
    } catch (e) { mapNode.hidden = true; fallback.hidden = false; }
  }

  function initialize() { document.querySelectorAll('[data-arh-app="1"]').forEach(start); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize, {once:true}); else initialize();
})();
