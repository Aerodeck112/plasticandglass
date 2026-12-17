
(function(){
  const root=document.querySelector('.pgcrm-wrap'); if(!root) return;
  const nonce=root.dataset.nonce;
  const board=root.querySelector('.pgcrm-board');
  const search=root.querySelector('.pgcrm-search');
  const filter=root.querySelector('.pgcrm-filter');
  const refreshBtn=root.querySelector('.pgcrm-refresh');
  const drawer=root.querySelector('[data-drawer]');
  const closeBtn=root.querySelector('[data-close]');
  const dtitle=root.querySelector('[data-dtitle]');
  const dmeta=root.querySelector('[data-dmeta]');
  const timelineBox=root.querySelector('[data-timeline]');
  const noteInput=root.querySelector('[data-note]');
  const saveNoteBtn=root.querySelector('[data-save-note]');
  const callBtn=root.querySelector('[data-call]');
  const waBtn=root.querySelector('[data-wa]');
  const adminLinkBtn=root.querySelector('[data-adminlink]');
  const deleteBtn=root.querySelector('[data-delete]');
  const fields={
    status: root.querySelector('[data-field="status"]'),
    assignee: root.querySelector('[data-field="assignee"]'),
    followup: root.querySelector('[data-field="followup"]'),
    appointment: root.querySelector('[data-field="appointment"]'),
  };
  let items=[]; let active=null;

  function esc(s){return (s||'').replace(/[&<>"']/g,m=>({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[m]));}
  function fmtMeta(it){
    const parts=[];
    if(it.phone) parts.push('<span>'+esc(it.phone)+'</span>');
    if(it.plate) parts.push('<span>Nr: '+esc(it.plate)+'</span>');
    if(it.vin) parts.push('<span>VIN: '+esc(it.vin)+'</span>');
    return parts.join('');
  }
  function makeCard(it){
    const el=document.createElement('div');
    el.className='pgcrm-carditem'; el.draggable=true; el.dataset.id=it.id;
    el.innerHTML=`<div class="pgcrm-row1"><div class="pgcrm-name">${esc(it.name)}</div><div class="pgcrm-pill">${esc(it.crm_type)}</div></div>
      <div class="pgcrm-sub">${esc(it.subtitle||'')}</div>
      <div class="pgcrm-meta">${fmtMeta(it)}</div>`;
    el.addEventListener('click',()=>{ if(el.classList.contains('is-dragging')) return; openDrawer(it.id); });
    el.addEventListener('dragstart',(e)=>{ el.classList.add('is-dragging'); e.dataTransfer.setData('text/plain', String(it.id)); e.dataTransfer.effectAllowed='move'; });
    el.addEventListener('dragend',()=>el.classList.remove('is-dragging'));
    return el;
  }
  function clearBoard(){
    board.querySelectorAll('[data-drop]').forEach(d=>d.innerHTML='');
    board.querySelectorAll('[data-count]').forEach(c=>c.textContent='0');
  }
  function render(){
    clearBoard();
    const groups={}; items.forEach(it=>{ (groups[it.status] ||= []).push(it); });
    board.querySelectorAll('.pgcrm-col').forEach(col=>{
      const st=col.dataset.status;
      const drop=col.querySelector('[data-drop]');
      const count=col.querySelector('[data-count]');
      const list=groups[st]||[];
      count.textContent=String(list.length);
      list.forEach(it=>drop.appendChild(makeCard(it)));
    });
  }
  function fetchList(){
    const q=(search.value||'').trim(); const t=(filter.value||'').trim();
    const url=new URL('https://plasticandglass.ro/glass/admin-ajax.php', window.location.origin);
    url.searchParams.set('action','pag_crm_list'); url.searchParams.set('nonce', nonce);
    if(q) url.searchParams.set('q', q);
    if(t) url.searchParams.set('type', t);
    refreshBtn.disabled=true; refreshBtn.textContent='...';
    fetch(url.toString(), {credentials:'same-origin'})
      .then(r=>r.json()).then(data=>{
        if(!data || !data.success) throw new Error('fail');
        items=data.data.items||[];
        items.forEach(it=>{ if(!it.status) it.status='Nou'; });
        render();
      }).catch(()=>{}).finally(()=>{ refreshBtn.disabled=false; refreshBtn.textContent='Refresh'; });
  }
  function renderTimeline(tl){
    timelineBox.innerHTML='';
    if(!tl || !tl.length){ timelineBox.innerHTML='<div class="pgcrm-tlitem"><div class="pgcrm-tlt">Istoric</div><div class="pgcrm-tle">—</div></div>'; return; }
    tl.slice().reverse().forEach(ev=>{
      const el=document.createElement('div'); el.className='pgcrm-tlitem';
      el.innerHTML=`<div class="pgcrm-tlt">${esc(ev.t||'')}</div><div class="pgcrm-tle">${esc(ev.e||'')}</div>`;
      timelineBox.appendChild(el);
    });
  }
  function openDrawer(id){
    active=items.find(x=>x.id===id); if(!active) return;
    dtitle.textContent = active.name + ' (#' + active.id + ')';
    dmeta.innerHTML = `<div style="margin-top:6px">
      <div><strong>Tip:</strong> ${esc(active.crm_type)}</div>
      <div><strong>Data:</strong> ${esc(active.date||'')}</div>
      <div><strong>Email:</strong> ${esc(active.email||'—')}</div>
      <div><strong>Telefon:</strong> ${esc(active.phone||'—')}</div>
      <div><strong>Nr. auto:</strong> ${esc(active.plate||'—')}</div>
      <div><strong>VIN:</strong> ${esc(active.vin||'—')}</div>
      <div><strong>Detalii:</strong> ${esc(active.subtitle||'—')}</div>
    </div>`;
    fields.status.value = active.status || 'Nou';
    fields.assignee.value = active.assignee || '';
    fields.followup.value = active.followup || '';
    fields.appointment.value = active.appointment || '';
    const phone=(active.phone||'').replace(/\s+/g,'');
    callBtn.href = phone ? ('tel:' + phone) : '#';
    waBtn.href = phone ? ('https://wa.me/' + phone.replace(/^0/,'40')) : '#';
    adminLinkBtn.href = active.admin_link || '#';
    if(deleteBtn){ deleteBtn.style.display = (root.dataset.admin==='1') ? 'inline-flex' : 'none'; }
    renderTimeline(active.timeline||[]);
    drawer.classList.add('is-open'); drawer.setAttribute('aria-hidden','false');
  }
  function closeDrawer(){ drawer.classList.remove('is-open'); drawer.setAttribute('aria-hidden','true'); active=null; noteInput.value=''; }
  function saveUpdate(){
    if(!active) return;
    const body=new URLSearchParams();
    body.set('action','pag_crm_update'); body.set('nonce', nonce); body.set('id', String(active.id));
    body.set('status', fields.status.value);
    body.set('assignee', fields.assignee.value);
    body.set('followup', fields.followup.value);
    body.set('appointment', fields.appointment.value);
    fetch('https://plasticandglass.ro/glass/admin-ajax.php', {method:'POST', credentials:'same-origin', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body})
      .then(()=>fetchList()).catch(()=>fetchList());
  }
  function saveNote(){
    if(!active) return;
    const note=(noteInput.value||'').trim(); if(!note) return;
    saveNoteBtn.disabled=true;
    const body=new URLSearchParams();
    body.set('action','pag_crm_note'); body.set('nonce', nonce); body.set('id', String(active.id)); body.set('note', note);
    fetch('https://plasticandglass.ro/glass/admin-ajax.php', {method:'POST', credentials:'same-origin', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body})
      .then(()=>{ noteInput.value=''; fetchList(); }).catch(()=>{}).finally(()=>{ saveNoteBtn.disabled=false; });
  }
  board.querySelectorAll('.pgcrm-col').forEach(col=>{
    const drop=col.querySelector('[data-drop]');
    drop.addEventListener('dragover',(e)=>{ e.preventDefault(); e.dataTransfer.dropEffect='move'; });
    drop.addEventListener('drop',(e)=>{
      e.preventDefault();
      const id=parseInt(e.dataTransfer.getData('text/plain')||'0',10);
      const it=items.find(x=>x.id===id); if(!it) return;
      const newStatus=col.dataset.status; it.status=newStatus;
      const body=new URLSearchParams();
      body.set('action','pag_crm_update'); body.set('nonce', nonce); body.set('id', String(it.id)); body.set('status', newStatus);
      fetch('https://plasticandglass.ro/glass/admin-ajax.php', {method:'POST', credentials:'same-origin', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body})
        .then(()=>fetchList()).catch(()=>fetchList());
    });
  });
  refreshBtn.addEventListener('click', fetchList);
  search.addEventListener('input', ()=>{ window.clearTimeout(search._t); search._t=window.setTimeout(fetchList, 250); });
  filter.addEventListener('change', fetchList);
  closeBtn.addEventListener('click', closeDrawer);
  drawer.addEventListener('click',(e)=>{ if(e.target===drawer) closeDrawer(); });
  Object.values(fields).forEach(el=>el.addEventListener('change', saveUpdate));
  saveNoteBtn.addEventListener('click', saveNote);
  if(deleteBtn){
    deleteBtn.addEventListener('click', function(){
      if(!active) return;
      if(!window.confirm('Sigur vrei să ștergi acest lead?')) return;
      const body=new URLSearchParams();
      body.set('action','pag_crm_delete'); body.set('nonce', nonce); body.set('id', String(active.id));
      fetch('https://plasticandglass.ro/glass/admin-ajax.php', {method:'POST', credentials:'same-origin', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body})
        .then(r=>r.json()).then(data=>{
          if(!data || !data.success) throw new Error('fail');
          closeDrawer();
          fetchList();
        }).catch(()=>{ window.alert('Nu s-a putut șterge lead-ul.'); });
    });
  }

  // PWA SW register (front)
  if(root.dataset.admin==='0' && 'serviceWorker' in navigator){
    navigator.serviceWorker.register('https://plasticandglass.ro/crm-sw.js').catch(()=>{});
  }

  fetchList();
})();
//# sourceURL=pgcrm-front-js-after
