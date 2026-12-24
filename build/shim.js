/* OptiCAT · Firebase connection (replaces the Claude artifact platform) */
(function(){
 const CFG={apiKey:"AIzaSyBQArce63MdELi_WiOBx9Na1OQS6fkgqDM",authDomain:"opti-cat.firebaseapp.com",projectId:"opti-cat",storageBucket:"opti-cat.firebasestorage.app",messagingSenderId:"377467989956",appId:"1:377467989956:web:ce54069d3123d56a4ffe91"};
 const app=firebase.initializeApp(CFG),auth=app.auth(),fs=app.firestore();
 const PUB=new URLSearchParams(location.search).get('shop'),RVQ=new URLSearchParams(location.search).get('rv');
 if(RVQ){
  const [rc,rt]=String(RVQ).split('.');const code=String(rc||'').toLowerCase().replace(/[^a-z0-9]/g,''),tok=String(rt||'').replace(/[^a-z0-9]/gi,'').slice(0,40);
  window.claude={use:()=>new Promise(()=>{})};window.__fb={me:()=>({}),blob:async()=>'',blobData:async()=>null,pub:true};
  window.__rvSend=async x=>{if(!code||!tok)throw new Error('bad link');await fs.doc('rv/'+code+'/a/'+tok).set({r:x.r,msg:String(x.msg||'').slice(0,600),at:Date.now()})};
  const st=document.createElement('style');st.textContent='body>*:not(#pubpage){display:none!important}body{background:#f3f7f5!important;margin:0}';document.head.appendChild(st);
  const show=h=>{document.getElementById('ocsplash')?.remove();let d=document.getElementById('pubpage');if(!d){d=document.createElement('div');d.id='pubpage';document.body.appendChild(d)}d.innerHTML=h};
  const go=async()=>{try{const s=await fs.doc('rv/'+code).get();const d=s.exists?s.data():{};document.title=(d.name?d.name+' · ':'')+'Your feedback';show(window.__rvHTML?window.__rvHTML(d,tok):'<p>Loading…</p>')}catch(e){show(window.__rvHTML?window.__rvHTML({},tok):'<p style="font-family:sans-serif;text-align:center;padding:40px">Please check the internet and open the link again.</p>')}};
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',go);else go();
  return;
 }
 if(PUB){
  window.claude={use:()=>new Promise(()=>{})};window.__fb={me:()=>({}),blob:async()=>'',blobData:async()=>null,pub:true};
  const st=document.createElement('style');st.textContent='body>*:not(#pubpage){display:none!important}body{background:#f3f7f5!important;margin:0}';document.head.appendChild(st);
  const show=h=>{document.getElementById('ocsplash')?.remove();let d=document.getElementById('pubpage');if(!d){d=document.createElement('div');d.id='pubpage';document.body.appendChild(d)}d.innerHTML=h};
  const go=async()=>{try{const s=await fs.doc('pages/'+String(PUB).toLowerCase().replace(/[^a-z0-9]/g,'')).get();if(!s.exists)return show('<p style="font-family:sans-serif;text-align:center;padding:40px">This page is not available.</p>');const d=s.data();document.title=d.name||'Shop';show(window.__pubHTML?window.__pubHTML(d):'<p>Loading…</p>')}catch(e){show('<p style="font-family:sans-serif;text-align:center;padding:40px">Could not load this page. Check the internet and try again.</p>')}};
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',go);else go();
  return;
 }
 try{fs.enablePersistence({synchronizeTabs:true}).catch(()=>{})}catch(e){}
 let ME=null,readyRes,loginFrame=null,pendingOk=null;
 const ready=new Promise(r=>readyRes=r);
 /* server clock: plan dates follow the server's date, not the tablet's */
 const CLK=(()=>{try{return JSON.parse(localStorage.getItem('oc-clk')||'{}')}catch(e){return{}}})();
 const nowS=()=>Math.max(Date.now()+(+CLK.off||0),+CLK.seen||0);
 async function syncClock(shop){try{const r=fs.doc('shops/'+shop+'/counters/clock');const t0=Date.now();await r.set({t:firebase.firestore.FieldValue.serverTimestamp()});const d=await r.get({source:'server'});const st=d.data()?.t?.toMillis?.();if(st){CLK.off=st-Math.round((t0+Date.now())/2);CLK.seen=Math.max(+CLK.seen||0,st);localStorage.setItem('oc-clk',JSON.stringify(CLK))}}catch(e){}}
 setInterval(()=>{const n=nowS();if(n>(+CLK.seen||0)){CLK.seen=n;try{localStorage.setItem('oc-clk',JSON.stringify(CLK))}catch(e){}}},60000);
 ready.then(()=>{if(window.__ocSplashDone)window.__ocSplashDone();else document.getElementById('ocsplash')?.remove()});
 const clean=o=>JSON.parse(JSON.stringify(o??null));
 const P=p=>'shops/'+ME.shop+'/'+p;
 const low=v=>String(v||'').toLowerCase().replace(/[^a-z0-9]/g,'');
 const staffEmail=(id,code)=>low(id)+'.'+low(code)+'@staff.opticat.pk';
 const staffPw=(pin,code)=>'oc'+String(pin)+'-'+low(code);
 const ERR={'auth/invalid-credential':'Email or password is wrong.','auth/wrong-password':'Email or password is wrong.','auth/user-not-found':'No account with these details.','auth/invalid-email':'This email does not look right.','auth/email-already-in-use':'An account with this email already exists. Sign in instead.','auth/weak-password':'Password must be at least 6 letters or numbers.','auth/too-many-requests':'Too many tries. Wait a few minutes and try again.','auth/network-request-failed':'No internet. Check the connection and try again.'};
 const em=e=>ERR[e?.code]||e?.message||'Something went wrong.';
 const toastSafe=m=>{try{(window.toast||alert)(m)}catch(e){}};

 /* ---- staff logins: kept in step with Settings → Logins ---- */
 let sec=null;const secAuth=()=>(sec||(sec=firebase.initializeApp(CFG,'staffmaker'))).auth();
 async function staffSync(list){
  if(ME.role!=='owner')return list;
  const old=((await fs.doc(P('admin/accounts')).get()).data()?.list)||[];
  const out=[];const A=secAuth();
  for(const a of list){
   const o=old.find(x=>x.uid===a.uid),e1=staffEmail(a.uid,ME.code);
   let fb=o?.fbuid||a.fbuid;
   try{
    if(fb&&o&&String(o.pin)===String(a.pin)){/* unchanged */}
    else if(fb&&o){await A.signInWithEmailAndPassword(e1,staffPw(o.pin,ME.code));await A.currentUser.updatePassword(staffPw(a.pin,ME.code));await A.signOut()}
    else{try{const c=await A.createUserWithEmailAndPassword(e1,staffPw(a.pin,ME.code));fb=c.user.uid}catch(x){if(x.code==='auth/email-already-in-use'){const c=await A.signInWithEmailAndPassword(e1,staffPw(a.pin,ME.code));fb=c.user.uid}else throw x}await A.signOut()}
    await fs.doc('users/'+fb).set({shop:ME.shop,role:'staff',acc:a.uid,name:a.name||a.uid,branch:a.branch||''});
   }catch(x){toastSafe('Login for '+(a.name||a.uid)+' could not be set up online: '+em(x))}
   out.push({...a,fbuid:fb||''});
  }
  for(const o of old){if(o.fbuid&&!list.some(a=>a.uid===o.uid)){try{await A.signInWithEmailAndPassword(staffEmail(o.uid,ME.code),staffPw(o.pin,ME.code));await A.currentUser.delete()}catch(x){}try{await fs.doc('users/'+o.fbuid).delete()}catch(x){}}}
  return out;
 }

 /* ---- db: same shape the app already uses ---- */
 const db={
  collection:c=>{const r=fs.collection(P(c));return{onSnapshot:(a,b)=>r.onSnapshot(a,b)}},
  batchSet:async(list,onStep)=>{for(let i=0;i<list.length;i+=400){const b=fs.batch();for(const [p,v] of list.slice(i,i+400))b.set(fs.doc(P(p)),clean(v));await b.commit();onStep&&onStep(Math.min(list.length,i+400))}},
  doc:p=>{const r=fs.doc(P(p));return{onSnapshot:(a,b)=>r.onSnapshot(a,b),delete:()=>r.delete(),get:()=>r.get(),
   set:async o=>{let v=clean(o);if(p==='admin/accounts'&&v&&Array.isArray(v.list))v={...v,list:await staffSync(v.list)};return r.set(v)}}}
 };

 /* ---- pictures and files (kept in the database) ---- */
 const BL=new Map();
 async function shrink(file){
  if(!/^image\//.test(file.type)||/svg/.test(file.type))return file;
  const url=URL.createObjectURL(file);
  try{const im=await new Promise((r,j)=>{const i=new Image();i.onload=()=>r(i);i.onerror=j;i.src=url});
   const sc=Math.min(1,1400/Math.max(im.width,im.height)),w=Math.round(im.width*sc),h=Math.round(im.height*sc),c=document.createElement('canvas');c.width=w;c.height=h;c.getContext('2d').drawImage(im,0,0,w,h);
   const png=/png/.test(file.type);return await new Promise(r=>c.toBlob(b=>r(b?new File([b],file.name||'image',{type:png?'image/png':'image/jpeg'}):file),png?'image/png':'image/jpeg',.82))}
  catch(e){return file}finally{URL.revokeObjectURL(url)}
 }
 const toData=b=>new Promise((r,j)=>{const fr=new FileReader();fr.onload=()=>r(fr.result);fr.onerror=j;fr.readAsDataURL(b)});
 const assets={upload:async file=>{
  const f=await shrink(file);if(f.size>720*1024)throw new Error('File is too big (max about 700 KB). Use a smaller photo or file.');
  const id=Date.now().toString(36)+Math.random().toString(36).slice(2,8),data=await toData(f);
  await fs.doc(P('blobs/'+id)).set({data,type:f.type||'',name:file.name||'',size:f.size,at:Date.now()});BL.set(id,{data,type:f.type});return{id}}};
 async function blobGet(id){if(!id)return null;if(BL.has(id))return BL.get(id);try{const d=(await fs.doc(P('blobs/'+id)).get()).data();if(d){BL.set(id,d);return d}}catch(e){}return null}

 /* ---- downloads and printing ---- */
 const mobile=/Android|iPhone|iPad|Mobile/i.test(navigator.userAgent);
 function saveBlob(name,blob){const u=URL.createObjectURL(blob),a=document.createElement('a');a.href=u;a.download=name;document.body.appendChild(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(u),60000)}
 function printPdf(blob){const u=URL.createObjectURL(blob),f=document.createElement('iframe');f.style.cssText='position:fixed;right:0;bottom:0;width:1px;height:1px;border:0;opacity:0';f.src=u;f.onload=()=>{setTimeout(()=>{try{f.contentWindow.focus();f.contentWindow.print()}catch(e){window.open(u,'_blank')}},250)};document.body.appendChild(f);setTimeout(()=>{f.remove();URL.revokeObjectURL(u)},120000)}
 let PJ=null;function loadPdfJs(){return PJ||(PJ=new Promise((ok,no)=>{if(window.pdfjsLib)return ok(window.pdfjsLib);const sc=document.createElement('script');sc.src='https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js';sc.onload=()=>{try{window.pdfjsLib.GlobalWorkerOptions.workerSrc='https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';ok(window.pdfjsLib)}catch(e){no(e)}};sc.onerror=no;document.head.appendChild(sc)}).catch(e=>{PJ=null;throw e}))}
 async function printImages(blob){
  const tip=document.createElement('div');tip.textContent='Getting the print ready…';tip.style.cssText='position:fixed;left:50%;bottom:24px;transform:translateX(-50%);background:#0f1f1c;color:#fff;padding:12px 18px;border-radius:12px;z-index:70;font:15px system-ui';document.body.appendChild(tip);
  try{const lib=await loadPdfJs(),pdf=await lib.getDocument({data:new Uint8Array(await blob.arrayBuffer())}).promise;let wmm=0,hmm=0;const urls=[];
   for(let i=1;i<=pdf.numPages;i++){const pg=await pdf.getPage(i),v1=pg.getViewport({scale:1});if(i===1){wmm=v1.width*25.4/72;hmm=v1.height*25.4/72}const v=pg.getViewport({scale:2.6}),c=document.createElement('canvas');c.width=Math.round(v.width);c.height=Math.round(v.height);const g=c.getContext('2d');g.fillStyle='#fff';g.fillRect(0,0,c.width,c.height);await pg.render({canvasContext:g,viewport:v}).promise;urls.push(c.toDataURL('image/png'))}
   document.getElementById('ocprint')?.remove();document.getElementById('ocprintcss')?.remove();
   const box=document.createElement('div');box.id='ocprint';box.innerHTML=urls.map(u=>'<img src="'+u+'" alt="">').join('');document.body.appendChild(box);
   const st=document.createElement('style');st.id='ocprintcss';st.textContent='#ocprint{display:none}@media print{body>*:not(#ocprint){display:none!important}#ocprint{display:block!important}#ocprint img{display:block;width:'+wmm.toFixed(1)+'mm;height:'+hmm.toFixed(1)+'mm;break-after:page;page-break-after:always}#ocprint img:last-child{break-after:auto;page-break-after:auto}@page{size:'+wmm.toFixed(1)+'mm '+hmm.toFixed(1)+'mm;margin:0}html,body{margin:0!important;padding:0!important;background:#fff!important}}';document.head.appendChild(st);
   await Promise.all([...box.querySelectorAll('img')].map(im=>im.decode?im.decode().catch(()=>{}):0));tip.remove();
   const done=()=>{setTimeout(()=>{box.remove();st.remove()},1000);removeEventListener('afterprint',done)};addEventListener('afterprint',done);window.print();
  }catch(e){tip.remove();alert('Could not open printing here. The PDF will download instead.');saveBlob('invoice.pdf',blob)}}
 async function sharePdf(name,blob){try{const f=new File([blob],name,{type:'application/pdf'});if(navigator.canShare&&navigator.canShare({files:[f]})){await navigator.share({files:[f],title:name});return true}}catch(e){if(e&&e.name==='AbortError')return true}return false}
 function choose(name,blob){return new Promise(res=>{
  const w=document.createElement('div');w.style.cssText='position:fixed;inset:0;z-index:60;background:#0007;display:flex;align-items:flex-end;justify-content:center;padding:16px';
  w.innerHTML='<div style="background:#fff;color:#0f1f1c;border-radius:18px;padding:16px;width:100%;max-width:380px;font:15px system-ui"><b style="font-size:17px">'+name.replace(/[<>&]/g,'')+'</b><div style="display:grid;gap:8px;margin-top:12px"><button data-c="p" style="height:46px;border-radius:12px;border:0;background:#00463c;color:#fff;font-weight:700;font-size:16px">Print</button>'+(mobile&&navigator.share?'<button data-c="s" style="height:44px;border-radius:12px;border:1px solid #cdd;background:#fff;font-size:15px">Share PDF (WhatsApp…)</button>':'')+'<button data-c="d" style="height:44px;border-radius:12px;border:1px solid #cdd;background:#fff;font-size:15px">Download PDF</button><button data-c="x" style="height:40px;border:0;background:none;color:#567">Cancel</button></div></div>';
  w.onclick=e=>{const c=e.target.closest('[data-c]')?.dataset.c||(e.target===w?'x':'');if(!c)return;w.remove();if(c==='p')(mobile?printImages(blob):printPdf(blob));if(c==='s')sharePdf(name,blob).then(ok=>{if(!ok)saveBlob(name,blob)});if(c==='d')saveBlob(name,blob);res(c)};document.body.appendChild(w)})}
 const downloads={save:async({filename,data})=>{
  const blob=data instanceof Blob?data:new Blob([data],{type:/\.pdf$/i.test(filename)?'application/pdf':/\.json$/i.test(filename)?'application/json':/\.csv$/i.test(filename)?'text/csv':'application/octet-stream'});
  if(/\.pdf$/i.test(filename)){const c=await choose(filename,blob);if(c==='x')throw {code:'declined'};return{status:'saved'}}
  saveBlob(filename,blob);return{status:'saved'}}};

 window.claude={use:async n=>{await ready;if(n==='db')return db;if(n==='user')return{isOwner:async()=>ME.role==='owner'};if(n==='downloads')return downloads;if(n==='assets')return assets;return null}};
 window.__fb={me:()=>ME,now:nowS,
  adm:{list:async()=>{const q=await fs.collection('shops').get();return q.docs.map(d=>({id:d.id,...d.data()}))},set:async(id,patch)=>{await fs.doc('shops/'+id).set(patch,{merge:true})}},
  nextNo:async(br,m)=>{const r=fs.doc(P('counters/'+String(br).toLowerCase().replace(/[^a-z0-9]/g,'')));return fs.runTransaction(async t=>{const d=await t.get(r);const n=Math.max(+((d.exists&&d.data().n)||0),+m||0)+1;t.set(r,{n,at:Date.now()});return n})},
  rvPut:async d=>{if(!ME?.code)return;await fs.doc('rv/'+ME.code).set({...clean(d),shop:ME.shop,code:ME.code,updated:Date.now()})},
  rvAns:async(tok,x)=>{if(!ME?.code)return;await fs.doc('rv/'+ME.code+'/a/'+tok).set({r:x.r,msg:String(x.msg||'').slice(0,600),at:Date.now()})},
  rvWatch:async cb=>{if(!ME?.code)return;const r=fs.doc('rv/'+ME.code);try{const s=await r.get();if(!s.exists)await r.set({shop:ME.shop,code:ME.code,name:ME.shopName||'',updated:Date.now()})}catch(e){}fs.collection('rv/'+ME.code+'/a').onSnapshot(s=>cb(s.docs.map(d=>({id:d.id,...d.data()}))),()=>{})},pagePut:async d=>{if(!ME?.code)throw new Error('no code');await fs.doc('pages/'+ME.code).set({...clean(d),shop:ME.shop,code:ME.code,updated:Date.now()})},billing:async()=>{try{const d=await fs.doc('config/billing').get();return d.exists?d.data():null}catch(e){return null}},blob:async id=>(await blobGet(id))?.data||'',blobData:async id=>{const d=await blobGet(id);return d?{url:d.data,fmt:/png/.test(d.type)?'PNG':'JPEG'}:null},
  signOut:async()=>{try{localStorage.removeItem('oa-acc');Object.keys(localStorage).filter(k=>k.startsWith('oc-me-')).forEach(k=>localStorage.removeItem(k))}catch(e){}await auth.signOut();location.reload()}};

 /* ---- sign in screen ---- */
 async function loadMe(u){const d=await fs.doc('users/'+u.uid).get();if(!d.exists)return null;const m={uid:u.uid,email:u.email,...d.data()};
  try{const s=(await fs.doc('shops/'+m.shop).get()).data()||{};m.code=s.code||'';m.shopName=s.name||'';m.trialEnds=s.trialEnds||0;m.plan=s.plan||'';m.feat=s.features||{};m.shopEmail=s.email||'';m.paidUntil=s.paidUntil||0;m.blocked=!!s.blocked;m.features=m.feat;syncClock(m.shop)}catch(e){}return m}
 function post(m){try{loginFrame?.contentWindow?.postMessage(m,'*')}catch(e){}}
 function showLogin(){document.getElementById('ocsplash')?.remove();
  if(loginFrame)return;const f=document.createElement('iframe');f.id='fbauth';f.title='Sign in';f.setAttribute('allow','');f.style.cssText='position:fixed;inset:0;width:100%;height:100%;border:0;z-index:100;background:#012a24';
  f.srcdoc=window.__FB_LOGIN__||'<p>Login page missing</p>';document.body.appendChild(f);loginFrame=f;
 }
 const code6=()=>{const a='abcdefghjkmnpqrstuvwxyz23456789';let s='';for(let i=0;i<6;i++)s+=a[Math.floor(Math.random()*a.length)];return s};
 addEventListener('message',async e=>{if(!loginFrame||e.source!==loginFrame.contentWindow)return;const d=e.data||{};
  try{
   if(d.t==='done'){loginFrame.style.transition='opacity .4s';loginFrame.style.opacity='0';setTimeout(()=>{loginFrame?.remove();loginFrame=null},450);return}
   if(d.t==='reset'){await auth.sendPasswordResetEmail(d.em);post({t:'info',msg:'A password reset link has been sent to '+d.em+'. Open it, make a new password, then sign in.',back:true});return}
   if(d.t==='owner'){const c=await auth.signInWithEmailAndPassword(d.em,d.pw);const m=await loadMe(c.user);if(!m){await auth.signOut();return post({t:'err',msg:'This account has no shop yet.'})}if(m.role!=='owner'){await auth.signOut();return post({t:'err',msg:'This is not an owner account.'})}ME=m;readyRes();post({t:'ok',h:'Welcome back',p:'Opening '+(m.shopName||'your shop')+'…'});return}
   if(d.t==='staff'){const c=await auth.signInWithEmailAndPassword(staffEmail(d.id,d.code),staffPw(d.pin,d.code));const m=await loadMe(c.user);if(!m){await auth.signOut();return post({t:'err',msg:'This login is not set up yet. Ask your owner.'})}ME=m;try{localStorage.setItem('oa-acc',m.acc+':'+d.pin)}catch(x){}readyRes();post({t:'ok',h:'Welcome, '+(m.name||'back'),p:'Opening '+(m.shopName||'your shop')+'…'});return}
   if(d.t==='signup'){const c=await auth.createUserWithEmailAndPassword(d.em,d.pw);const uid=c.user.uid,code=code6(),now=Date.now();
    await fs.doc('users/'+uid).set({shop:uid,role:'owner',name:d.name||'',email:d.em,mobile:d.mob});
    await fs.doc('shops/'+uid).set({name:d.shop,owner:uid,ownerName:d.name||'',city:d.city||'',mobile:d.mob,email:d.em,code,created:now,trialEnds:now+14*864e5,plan:'trial'});
    await fs.doc('shops/'+uid+'/admin/print').set({id:'print',co:{name:d.shop,phone:d.mob,email:d.em,city:d.city||'',web:''}});
    ME=await loadMe(c.user);readyRes();post({t:'ok',h:'Welcome, '+(d.name||'owner'),p:d.shop+' is ready · 14 days free'});return}
  }catch(x){post({t:'err',msg:em(x)})}
 });
 let first=true;
 auth.onAuthStateChanged(async u=>{
  if(!first)return;first=false;
  if(!u){showLogin();return}
  const K='oc-me-'+u.uid;let cached=null;try{cached=JSON.parse(localStorage.getItem(K)||'null')}catch(e){}
  if(cached&&cached.shop){ME=cached;readyRes();loadMe(u).then(m=>{if(!m){auth.signOut().then(()=>location.reload());return}try{localStorage.setItem(K,JSON.stringify(m))}catch(e){}const ch=m.shop!==cached.shop||m.role!==cached.role;Object.assign(ME,m);if(ch)location.reload()}).catch(()=>{});return}
  try{const m=await loadMe(u);if(m){ME=m;try{localStorage.setItem(K,JSON.stringify(m))}catch(e){}readyRes();return}}catch(e){}
  await auth.signOut().catch(()=>{});showLogin();
 });
})();
