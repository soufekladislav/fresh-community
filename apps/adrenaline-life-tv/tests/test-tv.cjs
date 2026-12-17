const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync }=require('node:child_process');
(async()=>{
 const dir = path.join(__dirname,'..','assets');
 const browser = await chromium.launch({...(process.env.CHROMIUM_PATH ? {executablePath:process.env.CHROMIUM_PATH} : {}),args:['--no-sandbox']});
 const fixture=execFileSync('php',[path.join(__dirname,'test-adrenaline-life-tv.php'),'--fixture'],{encoding:'utf8'});
 const html='<!DOCTYPE html><html><head><meta name="viewport" content="width=device-width, initial-scale=1"><style>body{margin:0;padding:16px;font-family:Arial}'+fs.readFileSync(path.join(dir,'tv.css'),'utf8').replace(/fonts\/([a-z-]+\.woff)/g,(_,name)=>'data:font/woff;base64,'+fs.readFileSync(path.join(dir,'fonts',name)).toString('base64'))+'</style></head><body>'+fixture+'</body></html>';
 let requests=0;
 const page=await browser.newPage({viewport:{width:1250,height:850}});
 await page.route('https://www.youtube-nocookie.com/**',r=>{requests++;return r.fulfill({status:200,body:'<p>Mock player</p>',contentType:'text/html'});});
 await page.setContent(html);
 await page.evaluate(()=>{Math.random=()=>0.98;delete window.IntersectionObserver;});
 await page.addScriptTag({path:path.join(dir,'tv.js')});
 assert.equal(await page.locator('iframe').count(),0);
 assert.equal(requests,0);
 assert.equal(await page.locator('.altv-now').textContent(),'Kanál 50');
 assert.equal(await page.locator('.altv-creator').count(),0);
 await page.locator('.altv-channel[data-index="0"]').click();
 await page.locator('iframe').waitFor();
 let src = new URL(await page.locator('iframe').getAttribute('src'));
 assert.equal(src.hostname,'www.youtube-nocookie.com');assert.equal(src.pathname,'/embed/videoseries');assert.equal(src.searchParams.get('list'),'PLTEd1C6fN50xwhBvMoGlqZibdRxcrwko3');
 await page.locator('.altv-channel[data-index="4"]').click();
 assert.equal(await page.locator('iframe').count(),1);
 assert.equal(await page.locator('.altv-now').textContent(),'Outdoor a survival');
 assert.equal(await page.locator('.altv-channel[data-index="4"]').getAttribute('aria-pressed'),'true');
 assert.equal(new URL(await page.locator('iframe').getAttribute('src')).searchParams.get('playlist'),'AY18GcgunJg,oT9on7NiRnA');
 await page.addStyleTag({content:'button{white-space:nowrap} pre,code,p{font-family:monospace!important}'});
 assert.ok(await page.locator('.altv-channel-list').first().evaluate(el=>el.scrollWidth<=el.clientWidth+1));
 assert.ok(await page.locator('.altv-info p').first().evaluate(el=>getComputedStyle(el).fontFamily.includes('Poppins')));
 await page.screenshot({path:path.join(__dirname,'desktop.png'),fullPage:true});
 for(const width of [375,320,390,430,768]){
   await page.setViewportSize({width,height:812});
   await page.evaluate(()=>document.fonts.ready);
   assert.ok(await page.evaluate(()=>Array.from(document.fonts).some(f=>f.family.includes("Poppins")&&f.status==="loaded")));
   assert.ok(await page.locator('.altv-channel').first().evaluate(e=>e.getBoundingClientRect().height>=44));
   const layout=await page.evaluate(()=>({width:window.innerWidth,scrollWidth:document.documentElement.scrollWidth,offenders:Array.from(document.querySelectorAll('.altv, .altv *')).map(el=>({class:el.className?.baseVal||el.className,tag:el.tagName,right:el.getBoundingClientRect().right,width:el.getBoundingClientRect().width})).filter(el=>el.right>window.innerWidth+1&&el.width>0).slice(0,12)}));
   assert.ok(layout.scrollWidth<=layout.width,JSON.stringify(layout));
   assert.equal(await page.evaluate(()=>document.querySelector('.altv-screen').getBoundingClientRect().height >= 200),true);
   assert.equal(await page.locator('.altv-select').count(),0);assert.equal(await page.locator('.altv-sidebar').isVisible(),true);
   assert.ok(await page.evaluate(()=>document.querySelector('.altv-sidebar').getBoundingClientRect().top>=document.querySelector('.altv-screen').getBoundingClientRect().bottom)); await page.locator('.altv-channel[data-index="49"]').click();
   assert.equal(await page.locator('.altv-now').textContent(),'Kanál 50');
   assert.equal(await page.locator('iframe').count(),1);
   if(width===375)await page.screenshot({path:path.join(__dirname,'mobile.png'),fullPage:true});
 }
 await page.setViewportSize({width:1250,height:850});
 assert.equal(await page.locator('.altv-sidebar').isVisible(),true);
 assert.equal(await page.locator('.altv-channel[data-index="49"]').getAttribute('aria-pressed'),'true');
 await page.locator('.altv').evaluate(el=>el.style.width='450px');
 assert.equal(await page.locator('.altv-select').count(),0);
 assert.equal(await page.locator('.altv-sidebar').isVisible(),true);
 // Consent and actual IntersectionObserver; YouTube API mocked, no real network.
 const auto=await browser.newPage({viewport:{width:1250,height:850}});
 await auto.route('https://www.youtube-nocookie.com/**',r=>r.fulfill({status:200,body:'<p>Mock player</p>',contentType:'text/html'}));
 await auto.setContent(html);
 await auto.evaluate(()=>{
   window.testConsent=false;window.playSequence=[];
   window.cmplz_has_consent=()=>true;
   window.cmplz_has_service_consent=(service,category)=>service==='youtube' && category==='marketing' && window.testConsent;
   const manage=document.createElement('button');manage.className='cmplz-manage-consent';manage.onclick=()=>window.opened=true;document.body.appendChild(manage);
   window.YT={Player:class {
     constructor(frame,opts){this.frame=frame;setTimeout(()=>opts.events.onReady({target:this}),10);}
     mute(){window.playSequence.push('mute');}
     playVideo(){window.playSequence.push('play');}
     destroy(){window.playSequence.push('destroy');}
   }};
   Math.random=()=>0;
 });
 await auto.addScriptTag({path:path.join(dir,'tv.js')});
 assert.equal(await auto.locator('iframe').count(),0);
 await auto.getByRole('button',{name:'Nastavit souhlas pro YouTube'}).click();
 assert.equal(await auto.locator('iframe').count(),0);
 assert.ok(await auto.evaluate(()=>window.opened));
 await auto.evaluate(()=>{window.testConsent=true;document.dispatchEvent(new Event('cmplz_status_change'));});
 await auto.waitForFunction(()=>window.playSequence.join(',')==='mute,play');
 assert.equal(await auto.locator('iframe').count(),1);
 await auto.evaluate(()=>{window.testConsent=false;document.dispatchEvent(new Event('cmplz_status_change'));});
 assert.equal(await auto.locator('iframe').count(),0);
 assert.equal(await auto.getByRole('button',{name:'Nastavit souhlas pro YouTube'}).isVisible(),true);
 await browser.close();
 console.log('PASS: PHP-rendered shortcode, 320/375/768px and narrow container, 50 channels, creator cards, consent-gated muted autoplay and revoke. YouTube mocked.');
})().catch(err=>{console.error(err);process.exit(1)});
