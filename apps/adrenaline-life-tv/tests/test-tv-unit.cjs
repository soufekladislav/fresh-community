const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const code = fs.readFileSync(path.join(__dirname,'../assets/tv.js'),'utf8');
class Element {
  constructor(){this.dataset={};this.children=[];this.attrs={};this.handlers={};this.textContent='';}
  setAttribute(k,v){this.attrs[k]=v;}
  addEventListener(k,v){this.handlers[k]=v;}
  click(){this.handlers.click();}
  replaceChildren(...children){this.children=children;}
}
const channels=[
  {title:'Cestování',credit:'Tomík',kind:'playlist',ids:['PLTEd1C6fN50xwhBvMoGlqZibdRxcrwko3']},
  {title:'Ferraty',credit:'Peťo',kind:'videos',ids:['T0Q1qKXPFw4']},
  {title:'Výběr',credit:'Autoři',kind:'videos',ids:['T0Q1qKXPFw4','rcI37c1yj-Y','xLBeqVo8L2c']}
];
for(let i=3;i<50;i++) channels.push({title:'Kanál '+(i+1),credit:'Autor '+i,kind:'videos',ids:['T0Q1qKXPFw4']});
function setup({cmp=false,granted=false,random=0,roots=1}={}) {
  const handlers={},observers=[],sequence=[],instances=[];
  let consent=granted;
  function rootFixture(){
    const root=new Element(),data=new Element(),screen=new Element(),welcome=new Element(),welcomeTitle=new Element(),start=new Element(),title=new Element(),credit=new Element(),status=new Element(),link=new Element(),picker=new Element();
    root.dataset.cmplz=cmp?'1':'0';
    data.textContent=JSON.stringify(channels);screen.replaceChildren(welcome);
    const buttons=channels.map((_,i)=>{const b=new Element();b.dataset.index=String(i);return b;});
    // Grouped visual ordering intentionally differs from channel index.
    const map={'.altv-select':picker,'.altv-data':data,'.altv-screen':screen,'.altv-start':start,'.altv-now':title,'.altv-credit':credit,'.altv-status':status,'.altv-source':link,'.altv-welcome':welcome,'.altv-welcome-title':welcomeTitle};
    root.querySelector=q=>map[q];root.querySelectorAll=()=>buttons.slice().reverse();
    return {root,screen,welcome,welcomeTitle,start,title,credit,status,link,picker,buttons};
  }
  const fixtures=Array.from({length:roots},rootFixture);
  const document={readyState:'complete',visibilityState:'visible',querySelectorAll:()=>fixtures.map(f=>f.root),createElement:()=>new Element(),
    addEventListener(k,fn){(handlers[k]??=[]).push(fn);}};
  const window={location:{origin:'https://test.example'},addEventListener(){},IntersectionObserver:class{
    constructor(cb){this.cb=cb;observers.push(cb);} observe(){}
  },YT:{Player:class {
    constructor(frame,cfg){this.frame=frame;this.events=cfg.events;instances.push(this);}
    mute(){sequence.push('mute');}
    playVideo(){sequence.push('play');}
    destroy(){sequence.push('destroy');}
  }}};
  if(cmp)window.cmplz_has_consent=()=>consent;
  const math=Object.create(Math);math.random=()=>random;
  vm.runInNewContext(code,{document,window,URLSearchParams,encodeURIComponent,Math:math});
  return {fixtures,observers,sequence,instances,document,consent(v){consent=v;(handlers.cmplz_status_change||[]).forEach(fn=>fn());}};
}
function visibility(fn,ratio){fn([{isIntersecting:ratio>0,intersectionRatio:ratio}]);}
function frame(f){return f.screen.children[0]===f.welcome?null:f.screen.children[0];}
(async()=>{
  const manual=setup({random:0.98}),f=manual.fixtures[0];
  assert.equal(f.title.textContent,'Kanál 50');assert.equal(f.picker.value,'49');
  assert.equal(f.welcomeTitle.textContent,'Kanál 50');
  visibility(manual.observers[0],1);assert.ok(frame(f));
  f.buttons[0].click();let url=new URL(frame(f).src);
  assert.equal(url.hostname,'www.youtube-nocookie.com');assert.equal(url.pathname,'/embed/videoseries');assert.equal(url.searchParams.get('list'),channels[0].ids[0]);assert.equal(url.searchParams.get('loop'),'1');
  f.buttons[1].click();url=new URL(frame(f).src);
  assert.equal(url.pathname,'/embed/T0Q1qKXPFw4');assert.equal(url.searchParams.get('playlist'),'T0Q1qKXPFw4');assert.equal(f.title.textContent,'Ferraty');assert.equal(f.buttons[1].attrs['aria-pressed'],'true');assert.equal(f.buttons[0].attrs['aria-pressed'],'false');
  f.buttons[2].click();assert.equal(new URL(frame(f).src).searchParams.get('playlist'),'rcI37c1yj-Y,xLBeqVo8L2c');
  f.picker.value='49';f.picker.handlers.change();assert.equal(f.title.textContent,'Kanál 50');assert.equal(f.credit.textContent,'Autor 49');
  const same=frame(f);f.picker.handlers.change();assert.equal(frame(f),same);
  f.picker.value='999';f.picker.handlers.change();assert.equal(frame(f),same);
  const auto=setup({cmp:true,granted:false,random:0.02,roots:2}),a=auto.fixtures[0],b=auto.fixtures[1];
  a.start.click();assert.equal(frame(a),null);assert.match(a.status.textContent,/Povol přehrávání z YouTube/);
  visibility(auto.observers[0],0.5);auto.consent(true);assert.equal(frame(a),null);
  visibility(auto.observers[0],0.75);assert.ok(frame(a));assert.equal(new URL(frame(a).src).searchParams.get('autoplay'),'0');
  await new Promise(resolve=>setImmediate(resolve));
  assert.equal(auto.instances.length,1);const api=auto.instances[0];api.events.onReady({target:api});
  assert.deepEqual(auto.sequence,['mute','play']);
  visibility(auto.observers[1],1);assert.equal(frame(b),null);
  auto.consent(false);assert.equal(frame(a),null);assert.deepEqual(auto.sequence,['mute','play','destroy']);
  api.events.onReady({target:api});assert.deepEqual(auto.sequence,['mute','play','destroy']);
  const hidden=setup({cmp:true,granted:true});visibility(hidden.observers[0],0.8);
  await new Promise(resolve=>setImmediate(resolve));visibility(hidden.observers[0],0.2);
  hidden.instances[0].events.onReady({target:hidden.instances[0]});assert.deepEqual(hidden.sequence,[]);
  visibility(hidden.observers[0],0.9);assert.deepEqual(hidden.sequence,['mute','play']);
  console.log('PASS: random source, grouped indices, 50 channels, explicit play, no load without consent, consent/visibility-gated autoplay, mute before play, single automatic player, revoke and late callbacks.');
})().catch(err=>{console.error(err);process.exit(1);});
