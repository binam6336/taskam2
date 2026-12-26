document.addEventListener('tk:ready',()=>{
  if(TK.checklistEditor)return;
  const editors=new WeakMap(), selector='#f-task textarea[name="description"],#f-note textarea,.note-edit textarea';
  const parse=text=>String(text||'').split(/\r\n|\n|\r/).map(line=>{const m=line.match(/^\s*[-*] \[([ xX])\] ?(.*)$/);return m?{check:true,done:m[1].toLowerCase()==='x',text:m[2]}:{check:false,text:line};});
  const serialize=rows=>rows.map(row=>row.check?'- ['+(row.done?'x':' ')+'] '+row.text:row.text).join('\n');
  const mount=(ta,force=false)=>{
    let state=editors.get(ta);
    if(!force&&!parse(ta.value).some(row=>row.check)){if(state){state.box.remove();editors.delete(ta);}ta.hidden=false;return;}
    if(state&&state.last===ta.value){
      // ریست فرم، کنترل‌های دیداری را هم پاک می‌کند؛ مقدارشان از متن اصلی بازگردانده شود.
      state.box.querySelectorAll('.checklist-compose-row').forEach((line,index)=>{const row=state.rows[index],input=line.querySelector('input[type=text]'),check=line.querySelector('input[type=checkbox]');if(input.value!==row.text)input.value=row.text;if(check)check.checked=!!row.done;line.classList.toggle('is-checked',!!row.done);});
      state.box.querySelectorAll('input,button').forEach(el=>el.disabled=ta.disabled||ta.readOnly);return;
    }
    if(!state){const box=document.createElement('div');box.className='checklist-composer';box.setAttribute('role','group');box.setAttribute('aria-label','ویرایش متن و چک‌لیست');ta.after(box);state={box,rows:[],last:null};editors.set(ta,state);}
    state.rows=parse(ta.value);ta.hidden=true;
    const save=()=>{state.last=serialize(state.rows);ta.value=state.last;ta.dispatchEvent(new Event('input',{bubbles:true}));};
    const paint=focus=>{
      state.box.replaceChildren();
      state.rows.forEach((row,index)=>{
        const line=document.createElement('div');line.className='checklist-compose-row'+(row.done?' is-checked':'');
        if(row.check){const check=document.createElement('input');check.type='checkbox';check.checked=!!row.done;check.disabled=ta.disabled||ta.readOnly;check.setAttribute('aria-label','انجام‌شدن مورد '+(index+1));check.addEventListener('change',()=>{row.done=check.checked;line.classList.toggle('is-checked',row.done);save();});line.append(check);}
        const input=document.createElement('input');input.type='text';input.className='input';if(ta.hasAttribute('data-mention-ta'))input.setAttribute('data-mention-ta','');input.value=row.text;input.placeholder=row.check?'متن مورد چک‌لیست':'متن';input.setAttribute('aria-label',row.check?'متن مورد چک‌لیست':'متن');input.disabled=ta.disabled||ta.readOnly;
        input.addEventListener('input',()=>{row.text=input.value;save();});
        input.addEventListener('keydown',e=>{
          if(e.key==='Enter'&&!e.ctrlKey&&!e.metaKey&&document.querySelector('#mn-pop:not([hidden])'))return;
          if(e.key==='Enter'&&(e.ctrlKey||e.metaKey)){e.preventDefault();ta.form?.requestSubmit();return;}
          if(e.key==='Enter'){e.preventDefault();const pos=input.selectionStart, tail=input.value.slice(pos);row.text=input.value.slice(0,pos);if(row.check&&!row.text&&!tail){row.check=false;save();if(!state.rows.some(r=>r.check)){mount(ta);ta.focus();}else paint(index);return;}state.rows.splice(index+1,0,{check:row.check,done:false,text:tail});save();paint(index+1);}
          if(e.key==='Backspace'&&!input.value&&state.rows.length>1){e.preventDefault();state.rows.splice(index,1);save();paint(Math.max(0,index-1));}
        });
        input.addEventListener('paste',e=>{const text=e.clipboardData?.getData('text/plain');if(!text?.includes('\n'))return;e.preventDefault();const lines=(input.value.slice(0,input.selectionStart)+text+input.value.slice(input.selectionEnd)).split(/\r?\n/);state.rows.splice(index,1,...lines.map(text=>({check:row.check,done:false,text})));save();paint(index+lines.length-1);});
        line.append(input);const remove=document.createElement('button');remove.type='button';remove.className='btn btn-ghost btn-xs';remove.textContent='×';remove.setAttribute('aria-label','حذف این خط');remove.disabled=ta.disabled||ta.readOnly;remove.addEventListener('click',()=>{state.rows.splice(index,1);if(!state.rows.length)state.rows.push({check:false,text:''});save();if(!state.rows.some(r=>r.check)){mount(ta);ta.focus();}else paint(Math.min(index,state.rows.length-1));});line.append(remove);state.box.append(line);
      });
      const add=document.createElement('button');add.type='button';add.className='checklist-compose-add';add.disabled=ta.disabled||ta.readOnly;add.setAttribute('aria-label','افزودن مورد چک‌لیست');add.innerHTML='<i class="fa-solid fa-plus" aria-hidden="true"></i><span>چک‌لیست: افزودن مورد جدید…</span>';add.addEventListener('click',()=>TK.checklistEditor.add(ta));state.box.append(add);
      if(focus!==undefined){const input=state.box.children[focus]?.querySelector('input[type=text]');input?.focus();input?.setSelectionRange(input.value.length,input.value.length);}
    };
    state.last=ta.value;state.paint=paint;paint();
  };
  TK.checklistEditor={syncAll:()=>document.querySelectorAll(selector).forEach(ta=>mount(ta)),add:ta=>{
    if(!ta||ta.disabled||ta.readOnly)return;const state=editors.get(ta);
    if(state){state.rows.push({check:true,done:false,text:''});ta.value=serialize(state.rows);state.last=null;}else{const selected=ta.value.slice(ta.selectionStart,ta.selectionEnd);if(selected){ta.setRangeText(selected.split('\n').map(line=>'- [ ] '+line).join('\n'),ta.selectionStart,ta.selectionEnd,'end');}else ta.value+=(ta.value?'\n':'')+'- [ ] ';}
    mount(ta,true);const next=editors.get(ta);next.paint(next.rows.length-1);ta.dispatchEvent(new Event('input',{bubbles:true}));
  }};
  new MutationObserver(()=>TK.checklistEditor.syncAll()).observe(document.body,{childList:true,subtree:true});
  TK.checklistEditor.syncAll();
});
