/* بوم کاربران واقعی؛ مسیر، نقش و چیدمان در یک ذخیرهٔ اتمی. */
document.addEventListener('tk:ready', () => {
  const root = TK.qs('#workflow'), data = TK.boot().workflow;
  if (!root || !data || root.dataset.initialized) return;
  root.dataset.initialized = '1';
  const E=TK.esc, clone=v=>JSON.parse(JSON.stringify(v)), canvas=root.querySelector('[data-wf-canvas]'), viewport=root.querySelector('.wf-viewport'), nodeHost=root.querySelector('[data-wf-nodes]'), svg=root.querySelector('[data-wf-svg]'), menu=root.querySelector('[data-wf-menu]'), save=root.querySelector('[data-wf-save]');
  const fullscreen=root.querySelector('[data-wf-fullscreen]'), layout=root.querySelector('.wf-layout'), launch=root.querySelector('[data-wf-open]');
  const layoutHome=document.createComment('جای بوم'), menuHome=document.createComment('جای تنظیمات'), saveHome=document.createComment('جای ذخیره');
  layout.before(layoutHome);menu.before(menuHome);if(save)save.before(saveHome);
  function openFullscreen(){
    if(fullscreen.open)return;
    root.querySelector('[data-wf-fullscreen-body]').append(layout,menu);
    if(save)root.querySelector('[data-wf-save-slot]').append(save);
    viewport.inert=false;fullscreen.showModal();document.documentElement.classList.add('wf-fullscreen-open');
    requestAnimationFrame(()=>{geometry();draw();});
  }
  function restoreFullscreen(focus=true){
    gesture=null;temporary=null;clearTimeout(timer);menu.hidden=true;selected='';
    layoutHome.after(layout);menuHome.after(menu);if(save)saveHome.after(save);
    viewport.inert=true;document.documentElement.classList.remove('wf-fullscreen-open');
    if(focus&&root.isConnected)launch.focus({preventScroll:true});
    geometry();draw();
  }
  function closeFullscreen(){if(!fullscreen.open)return;fullscreen.close();restoreFullscreen();}
  const onFullscreenClose=()=>{if(!fullscreen.open)restoreFullscreen();};
  fullscreen.addEventListener('close',onFullscreenClose);
  fullscreen.addEventListener('cancel',e=>{e.preventDefault();if(!menu.hidden)closeMenu();else closeFullscreen();});
  const people=Object.fromEntries(data.people.map(p=>[p.id,p])), labels=data.role_labels, ns='http://www.w3.org/2000/svg';
  let nodes=clone(data.graph.nodes), saved=clone(nodes), revision=data.revision, roster=data.roster, saving=false, selected='', gesture=null, timer=0, temporary=null, returnFocus=null, edgeSelection='', zoom=1;
  const dirty=()=>JSON.stringify(nodes)!==JSON.stringify(saved), name=id=>id==='done'?'تکمیل‌شده':people[id]?.name || 'عضو پیشین', reviewer=id=>{const n=nodes[id];return n && (['supervisor','unit_manager','admin'].includes(n.role)||(n.role==='custom'&&people[id].can_review));};
  TK.leaveGuard=dirty;
  const trace=id=>{const out=[],seen=new Set();while(id!=='done'){if(!nodes[id]||seen.has(id)||nodes[id].role==='none')return null;seen.add(id);out.push(id);id=nodes[id].next;if(!id)return null;}return [...out,'done'];};
  const isValid=()=>Object.keys(nodes).every(id=>nodes[id].role==='none' ? nodes[id].next===null : trace(id) && (nodes[id].next==='done'||reviewer(nodes[id].next)));
  function position(el,x,y){el.style.left=x+'px';el.style.top=y+'px';}
  function geometry(){const maxX=Math.max(780,...Object.values(nodes).map(n=>n.x+310)),maxY=Math.max(520,...Object.values(nodes).map(n=>n.y+390));canvas.style.width=maxX+'px';canvas.style.height=maxY+'px';position(root.querySelector('.wf-finish'),Math.max(60,(maxX-224)/2),maxY-150);svg.setAttribute('viewBox',`0 0 ${maxX} ${maxY}`);svg.setAttribute('width',maxX);svg.setAttribute('height',maxY);}
  function draw(){
    const markerId='wf-arrow';svg.replaceChildren();
    const defs=document.createElementNS(ns,'defs'),marker=document.createElementNS(ns,'marker'),arrow=document.createElementNS(ns,'path');
    Object.entries({id:markerId,viewBox:'0 0 10 10',refX:'9',refY:'5',markerWidth:'8',markerHeight:'8',orient:'auto-start-reverse'}).forEach(([k,v])=>marker.setAttribute(k,v));arrow.setAttribute('d','M 1 1 L 9 5 L 1 9 Z');marker.append(arrow);defs.append(marker);svg.append(defs);
    const rect=id=>{const el=root.querySelector(`[data-wf-node="${id}"]`);return el?{x:el.offsetLeft,y:el.offsetTop,w:el.offsetWidth,h:el.offsetHeight}:null;};
    function edge(from,to,ghost=false){const a=rect(from),b=typeof to==='string'?rect(to):null;if(!a||(!b&&typeof to==='string'))return;const start={x:a.x+a.w/2,y:a.y+a.h+7},end=b?{x:b.x+b.w/2,y:b.y-9}:to;
      // مرز کارت مقصد و فاصلهٔ نوک فلش از آن؛ مسیرهای رو به بالا از کنار کارت دور می‌زنند.
      let d;if(end.y>start.y){const dy=Math.max(45,(end.y-start.y)*.5);d=`M${start.x},${start.y} C${start.x},${start.y+dy} ${end.x},${end.y-dy} ${end.x},${end.y}`;}
      else {const side=Math.max(start.x+(a.w/2)+45,end.x+(b?.w||224)/2+45);d=`M${start.x},${start.y} C${start.x},${start.y+40} ${side},${start.y+40} ${side},${start.y+10} L${side},${end.y-35} Q${side},${end.y-55} ${end.x},${end.y-55} Q${end.x},${end.y-55} ${end.x},${end.y}`;}
      const line=document.createElementNS(ns,'path');line.setAttribute('d',d);line.setAttribute('class','wf-edge'+(ghost?' is-ghost':'')+(edgeSelection===from?' is-selected':''));line.setAttribute('marker-end',`url(#${markerId})`);svg.append(line);
      if(!ghost){const hit=document.createElementNS(ns,'path');hit.setAttribute('d',d);hit.setAttribute('class','wf-edge-hit');hit.dataset.wfEdge=from;hit.setAttribute('tabindex','0');hit.setAttribute('role','button');hit.setAttribute('aria-label',`تنظیم اتصال ${name(from)} به ${name(to)}`);svg.append(hit);}
    }
    Object.keys(nodes).forEach(id=>{if(nodes[id].next)edge(id,nodes[id].next);});if(temporary)edge(temporary.from,temporary.to,true);
  }
  function update(){
    const path=trace(root.querySelector('[data-wf-start]').value), start=nodes[root.querySelector('[data-wf-start]').value];
    root.querySelector('[data-wf-preview]').innerHTML=start?.role==='none'?'<p class="wf-note">این نقش در فرآیند اقدام نمی‌کند.</p>':`<ol class="wf-timeline">${(path||[root.querySelector('[data-wf-start]').value]).map((id,i)=>`<li class="${id==='done'?'is-final':''}"><span>${id==='done'?'✓':TK.fa(i+1)}</span><div><b>${E(name(id))}</b><small>${id==='done'?E(data.board.done):E(labels[nodes[id]?.role]||'')+' · '+(i===0?'تحویل کار':'بررسی و تأیید')}</small></div></li>`).join('')}</ol>`;
    const valid=isValid(),status=root.querySelector('[data-wf-validation]');status.classList.toggle('is-error',!valid);status.textContent=valid?'همهٔ مسیرهای فعال به تکمیل‌شده می‌رسند.':'مسیر ناقص، حلقه‌ای یا مقصد فاقد دسترسی بررسی است؛ اتصال‌ها را اصلاح کنید.';
    root.querySelector('[data-wf-state]').textContent=dirty()?'تغییرات ذخیره‌نشده':data.graph_stale?'اعضا تغییر کرده‌اند؛ مسیر را بازبینی کنید':data.enabled?'نسخهٔ ذخیره‌شده':'پیشنهاد اولیه؛ هنوز فعال نشده';
    const feedback=root.querySelector('[data-wf-save-feedback]');feedback.classList.remove('is-error');feedback.textContent=saving?'در حال ذخیره…':dirty()?'تغییرات ذخیره‌نشده':data.enabled?'نسخهٔ ذخیره‌شده':'پیشنهاد اولیه؛ برای فعال‌سازی ذخیره کنید.';
    if(save)save.disabled=saving||!valid;
    root.querySelectorAll('[data-wf-node]').forEach(el=>el.classList.toggle('is-active',!!path?.includes(el.dataset.wfNode)));
    draw();
  }
  function render(){
    nodeHost.innerHTML=data.people.map(p=>{const n=nodes[p.id];return `<article class="wf-node${n.role==='none'?' is-observer':''}" data-wf-node="${p.id}" tabindex="0" aria-label="${E(p.name+'، '+labels[n.role])}"><div class="wf-node-top"><span class="avatar">${p.avatar?`<img src="${E(p.avatar)}" alt="">`:E(p.initial)}</span><div><b>${E(p.name)}</b><span class="wf-role-badge">${E(labels[n.role])}${p.creator?' · سازنده':''}</span></div><button type="button" data-wf-options="${p.id}" aria-label="تنظیم ${E(p.name)}">⋮</button></div><div class="wf-node-next"><small>پس از انجام یا تأیید</small><b>${n.role==='none'?'بدون اقدام':n.next?E(name(n.next)):'اتصال مشخص نشده'}</b></div><span class="wf-input-dot" aria-hidden="true"></span>${data.can_edit&&n.role!=='none'?`<button type="button" class="wf-port" data-wf-port="${p.id}" aria-label="کشیدن اتصال از ${E(p.name)}؛ برای انتخاب با صفحه‌کلید کلیک کنید">+</button>`:''}</article>`;}).join('');
    Object.entries(nodes).forEach(([id,n])=>position(root.querySelector(`[data-wf-node="${id}"]`),n.x,n.y));geometry();update();
  }
  function closeMenu(){menu.hidden=true;selected='';edgeSelection='';draw();returnFocus?.focus({preventScroll:true});}
  function openMenu(id,point){
    if(!people[id])return;selected=id;returnFocus=root.querySelector(`[data-wf-options="${id}"]`);root.querySelector('#wf-menu-title').textContent=name(id);const p=people[id],n=nodes[id],role=root.querySelector('[data-wf-role-select]'),dest=root.querySelector('[data-wf-destination]');
    role.innerHTML=p.roles.map(r=>`<option value="${r}">${E(labels[r])}</option>`).join('');role.value=n.role;role.disabled=!data.can_edit||p.roles.length<2;
    root.querySelector('[data-wf-role-hint]').textContent=p.creator?'سازنده همیشه مدیر کل پروژه است.':p.roles.length<2?'این نقش فقط توسط فردی با دسترسی بالاتر قابل تغییر است.':'تغییر نقش، دسترسی واقعی این کاربر در همین پروژه را تغییر می‌دهد.';
    dest.innerHTML='<option value="">بدون اتصال</option><option value="done">تکمیل‌شده</option>'+Object.keys(nodes).filter(other=>other!==id&&reviewer(other)).map(other=>`<option value="${other}">${E(name(other)+' · '+labels[nodes[other].role])}</option>`).join('');dest.value=n.next||'';root.querySelector('[data-wf-transfer]').textContent=n.role==='none'?'این نقش در فرآیند اقدامی ندارد.':n.next==='done'?`تسک در «${data.board.done}» نهایی می‌شود.`:n.next?`تسک وارد «${data.board.review}» و صندوق «${name(n.next)}» می‌شود.`:'اتصال را از فهرست یا با کشیدن پیکان مشخص کنید.';dest.disabled=!data.can_edit||n.role==='none';root.querySelector('[data-wf-unlink]').disabled=!data.can_edit||!n.next;
    menu.hidden=false;const r=returnFocus.getBoundingClientRect(),x=point?.x??r.left,y=point?.y??r.bottom;menu.style.left=Math.max(12,Math.min(x,innerWidth-menu.offsetWidth-12))+'px';menu.style.top=Math.max(12,Math.min(y,innerHeight-menu.offsetHeight-12))+'px';role.focus({preventScroll:true});
  }
  function arrange(){const pending=Object.keys(nodes),depth=id=>{const path=trace(id);return path?Math.max(0,path.length-2):0;},levels=Math.max(0,...pending.map(depth));const slots={};pending.forEach(id=>{const level=levels-depth(id),col=slots[level]||0;slots[level]=col+1;nodes[id].x=70+col*290;nodes[id].y=65+level*190;});render();}
  function connect(from,to){if(!to||from===to||nodes[from].role==='none')return;if(to!=='done'&&!reviewer(to)){TK.toast('مقصد باید دسترسی بررسی و تکمیل داشته باشد.','error');return;}const before=nodes[from].next;nodes[from].next=to;if(!trace(from)){nodes[from].next=before;TK.toast('این اتصال مسیر حلقه‌ای یا بدون پایان می‌سازد.','error');}render();}
  root.addEventListener('change',e=>{if(saving)return;if(e.target.matches('[data-wf-start]'))update();if(!selected||!data.can_edit)return;if(e.target.matches('[data-wf-role-select]')){nodes[selected].role=e.target.value;if(e.target.value==='none')nodes[selected].next=null;else if(!nodes[selected].next)nodes[selected].next='done';render();openMenu(selected);}if(e.target.matches('[data-wf-destination]')){if(!e.target.value){nodes[selected].next=null;render();}else connect(selected,e.target.value);openMenu(selected);}});
  root.addEventListener('contextmenu',e=>{const edge=e.target.closest('[data-wf-edge]'),node=e.target.closest('[data-wf-node]');const id=edge?.dataset.wfEdge||node?.dataset.wfNode;if(people[id]){e.preventDefault();clearTimeout(timer);openMenu(id,{x:e.clientX,y:e.clientY});}});
  root.addEventListener('keydown',e=>{if(e.key==='Escape'){e.preventDefault();gesture=null;temporary=null;if(!menu.hidden)closeMenu();else if(fullscreen.open)closeFullscreen();update();return;}if(saving)return;if((e.key==='ContextMenu'||e.key==='F10'&&e.shiftKey)&&e.target.closest('[data-wf-node]')){e.preventDefault();openMenu(e.target.closest('[data-wf-node]').dataset.wfNode);}if(e.target.matches('[data-wf-edge]')&&['Enter',' '].includes(e.key)){e.preventDefault();openMenu(e.target.dataset.wfEdge);}if(data.can_edit&&['ArrowUp','ArrowDown','ArrowLeft','ArrowRight'].includes(e.key)&&e.target.matches('.wf-node:not(.wf-finish)')){e.preventDefault();const n=nodes[e.target.dataset.wfNode];n.x=Math.min(24000,Math.max(0,n.x+(e.key==='ArrowRight'?20:e.key==='ArrowLeft'?-20:0)));n.y=Math.min(24000,Math.max(0,n.y+(e.key==='ArrowDown'?20:e.key==='ArrowUp'?-20:0)));position(e.target,n.x,n.y);geometry();update();}});
  function at(e){const r=canvas.getBoundingClientRect();return{x:(e.clientX-r.left)/zoom,y:(e.clientY-r.top)/zoom};}
  root.addEventListener('pointerdown',e=>{if(saving)return;if(e.button!==0||!menu.hidden||e.target.closest('[data-wf-options]'))return;const card=e.target.closest('.wf-node:not(.wf-finish)'),port=e.target.closest('[data-wf-port]');if(!card)return;const id=card.dataset.wfNode;if(e.pointerType==='touch'){timer=setTimeout(()=>{gesture=null;temporary=null;openMenu(id,{x:e.clientX,y:e.clientY});},550);}if(!data.can_edit)return;gesture={id,type:port?'edge':'move',start:at(e),x:nodes[id].x,y:nodes[id].y,moved:false,pointer:e.pointerId};card.setPointerCapture(e.pointerId);});
  root.addEventListener('pointermove',e=>{if(!gesture)return;const p=at(e),g=gesture;if(Math.hypot(p.x-g.start.x,p.y-g.start.y)>5){g.moved=true;clearTimeout(timer);}if(!g.moved)return;e.preventDefault();if(g.type==='move'){nodes[g.id].x=Math.min(24000,Math.max(0,Math.round(g.x+p.x-g.start.x)));nodes[g.id].y=Math.min(24000,Math.max(0,Math.round(g.y+p.y-g.start.y)));position(root.querySelector(`[data-wf-node="${g.id}"]`),nodes[g.id].x,nodes[g.id].y);geometry();}else temporary={from:g.id,to:p};draw();});
  root.addEventListener('pointerup',e=>{clearTimeout(timer);const g=gesture;gesture=null;temporary=null;if(!g)return;if(g.type==='edge'&&g.moved){const hit=document.elementFromPoint(e.clientX,e.clientY)?.closest('[data-wf-node]');connect(g.id,hit?.dataset.wfNode);}else if(g.type==='edge')openMenu(g.id);update();});
  root.addEventListener('pointercancel',()=>{clearTimeout(timer);gesture=null;temporary=null;update();});
  root.addEventListener('click',async e=>{
    if(e.target.closest('[data-wf-open]')){openFullscreen();return;}
    if(e.target.closest('[data-wf-exit]')){closeFullscreen();return;}
    if(saving)return;
    const options=e.target.closest('[data-wf-options]'),edge=e.target.closest('[data-wf-edge]'),preset=e.target.closest('[data-wf-preset]');
    if(options)openMenu(options.dataset.wfOptions);if(edge){edgeSelection=edge.dataset.wfEdge;openMenu(edgeSelection,{x:e.clientX,y:e.clientY});}if(e.target.closest('[data-wf-close]'))closeMenu();
    const zoomButton=e.target.closest('[data-wf-zoom]');
    if(zoomButton){const v=zoomButton.dataset.wfZoom;zoom=v==='fit'?Math.max(.35,Math.min(1,(viewport.clientWidth-20)/canvas.offsetWidth,(viewport.clientHeight-20)/canvas.offsetHeight)):Math.max(.35,Math.min(1.5,zoom+(v==='in'?.1:-.1)));canvas.style.zoom=String(zoom);root.querySelector('[data-wf-scale]').textContent=TK.fa(Math.round(zoom*100))+'٪';viewport.scrollTo(0,0);}
    if(!data.can_edit)return;
    if(e.target.closest('[data-wf-unlink]')&&selected){nodes[selected].next=null;render();openMenu(selected);}
    if(preset){const plan=data.suggestions.find(p=>p.id===preset.dataset.wfPreset);if(plan){Object.keys(nodes).forEach(id=>{nodes[id].next=nodes[id].role==='none'?null:plan.nodes[id].next;});arrange();}}
    if(e.target.closest('[data-wf-arrange]'))arrange();
    if(e.target.closest('[data-wf-reset]')){nodes=clone(saved);closeMenu();render();}
    if(!e.target.closest('[data-wf-save]')||saving||!isValid())return;
    const submitted=clone(nodes),payload={revision,roster};Object.entries(submitted).forEach(([id,n])=>{for(const field of ['role','next','x','y'])payload[`graph[nodes][${id}][${field}]`]=n[field]??'';});
    saving=true;root.classList.add('is-saving');save.disabled=true;TK.busy(save,true);root.querySelector('[data-wf-save-feedback]').textContent='در حال ذخیره…';let response;
    try{const r=await TK.post(root.dataset.endpoint,payload);response=r;if(TK.ok(r)){const cfg=r.data||r;revision=cfg.revision;roster=cfg.editor.roster;data.people=cfg.editor.people;data.people.forEach(p=>people[p.id]=p);data.suggestions=cfg.editor.suggestions;nodes=clone(cfg.graph.nodes);saved=clone(nodes);data.enabled=true;data.graph_stale=false;}TK.toast(r.message,TK.ok(r)?'success':'error');}finally{saving=false;root.classList.remove('is-saving');TK.busy(save,false);render();if(response){const feedback=root.querySelector('[data-wf-save-feedback]');feedback.textContent=response.message;feedback.classList.toggle('is-error',!TK.ok(response));}}
  });
  const outside=e=>{if(root.isConnected&&!menu.hidden&&!menu.contains(e.target)&&!e.target.closest('[data-wf-options]'))closeMenu();};
  document.addEventListener('pointerdown',outside);
  const resize=()=>{if(root.isConnected){geometry();draw();}else observer.disconnect();},observer=new ResizeObserver(resize);observer.observe(viewport);
  // ناوبری نرم شنونده‌های document را زودتر حذف می‌کند؛ آزادسازی قفل اسکرول به عمر خود صفحه متصل است.
  const lifecycle=new MutationObserver(()=>{
    if(root.isConnected)return;
    fullscreen.removeEventListener('close',onFullscreenClose);if(fullscreen.open)fullscreen.close();
    document.documentElement.classList.remove('wf-fullscreen-open');observer.disconnect();lifecycle.disconnect();document.removeEventListener('pointerdown',outside);clearTimeout(timer);
  });
  lifecycle.observe(document.body,{childList:true});
  render();launch.disabled=false;
});
