const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
class Element {
 constructor(){this.dataset={};this.children=[];this.attrs={};this.handlers={};this.textContent='';}
 setAttribute(k,v){this.attrs[k]=v;}
 addEventListener(k,v){this.handlers[k]=v;}
 click(){this.handlers.click();}
 replaceChildren(...children){this.children=children;}
 querySelector(q){return q==='iframe' && this.children.length ? this.children[0]:null;}
 focus(){}
}
const data=new Element();
const channels=[{title:'Cestování',credit:'Tomík',kind:'playlist',ids:['PLTEd1C6fN50xwhBvMoGlqZibdRxcrwko3']},{title:'Adrenaline Live',credit:'Vlastní',kind:'videos',ids:['T0Q1qKXPFw4']},{title:'Výběr',credit:'Autoři',kind:'videos',ids:['T0Q1qKXPFw4','rcI37c1yj-Y','xLBeqVo8L2c']}];
for (let i=3;i<50;i++) channels.push({title:"Kanál "+(i+1),credit:"Autor "+i,kind:"videos",ids:["T0Q1qKXPFw4"]});
data.textContent=JSON.stringify(channels);
const screen=new Element(),start=new Element(),title=new Element(),credit=new Element(),status=new Element(),link=new Element(),buttons=channels.map(()=>new Element()),root=new Element(),body=new Element();
const picker=new Element();
const map={'.altv-select':picker,'.altv-data':data,'.altv-screen':screen,'.altv-start':start,'.altv-now':title,'.altv-credit':credit,'.altv-status':status,'.altv-source':link};
root.querySelector=q=>map[q];
root.querySelectorAll=()=>buttons;
const document={readyState:'complete',body,activeElement:body,querySelectorAll:()=>[root],createElement:()=>new Element()};
const script=fs.readFileSync(path.join(__dirname,'../assets/tv.js'),'utf8');
vm.runInNewContext(script,{document,URLSearchParams,encodeURIComponent});
assert.equal(screen.children.length,0);
start.click();
assert.equal(screen.children.length,1);
let url=new URL(screen.children[0].src);
assert.equal(url.hostname,'www.youtube-nocookie.com');
assert.equal(url.pathname,'/embed/videoseries');
assert.equal(url.searchParams.get('list'),channels[0].ids[0]);
assert.equal(url.searchParams.get('loop'),'1');
buttons[1].click();
assert.equal(screen.children.length,1);
url=new URL(screen.children[0].src);
assert.equal(url.pathname,'/embed/T0Q1qKXPFw4');
assert.equal(url.searchParams.get('playlist'),'T0Q1qKXPFw4');
assert.equal(title.textContent,'Adrenaline Live');
assert.equal(buttons[1].attrs['aria-pressed'],'true');
assert.equal(buttons[0].attrs['aria-pressed'],'false');
buttons[2].click();
assert.equal(new URL(screen.children[0].src).searchParams.get('playlist'),'rcI37c1yj-Y,xLBeqVo8L2c');
assert.equal(link.href,'https://www.youtube.com/watch?v=T0Q1qKXPFw4');
assert.equal(screen.children.length,1);
assert.equal(picker.value,'2');
picker.value='49';
picker.handlers.change();
assert.equal(title.textContent,'Kanál 50');
assert.equal(buttons[49].attrs['aria-pressed'],'true');
assert.equal(buttons[2].attrs['aria-pressed'],'false');
assert.equal(credit.textContent,'Autor 49');
assert.equal(screen.children.length,1);
const same=screen.children[0];
picker.handlers.change();
assert.equal(screen.children[0],same);
picker.value='999';
picker.handlers.change();
assert.equal(screen.children[0],same);
console.log('PASS: no iframe until click; playlist, video and queue URLs; loop flag; active channel; one iframe; source link; mobile selection and 50 channels.');
