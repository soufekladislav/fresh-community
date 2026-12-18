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

const test=setup({cmp:true,roots:2}),f=test.fixtures[0];
assert.equal(frame(f),null);test.consent(true);assert.equal(frame(f),null);
f.start.click();assert.equal(new URL(frame(f).src).searchParams.get('list'),channels[0].ids[0]);
assert.equal(frame(test.fixtures[1]),null);
for(const i of [1,2,49]){
 f.buttons[i].click();const url=new URL(frame(f).src);
 assert.equal(url.hostname,'www.youtube-nocookie.com');assert.equal(url.searchParams.get('autoplay'),'1');
 assert.equal(url.searchParams.has('enablejsapi'),false);assert.equal(f.title.textContent,channels[i].title);
 assert.equal(f.buttons[i].attrs['aria-pressed'],'true');assert.equal(f.screen.children.length,1);
}
console.log('PASS manual playback, grouped channels and no preloading');
