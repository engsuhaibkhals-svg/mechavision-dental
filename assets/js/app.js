document.addEventListener('DOMContentLoaded',()=>{
  const saved=localStorage.getItem('mv-theme');
  if(saved==='dark')document.body.classList.add('dark');
  document.querySelectorAll('[data-theme-toggle]').forEach(b=>b.addEventListener('click',()=>{
    document.body.classList.toggle('dark');
    localStorage.setItem('mv-theme',document.body.classList.contains('dark')?'dark':'light');
  }));
  document.querySelectorAll('[data-confirm]').forEach(el=>el.addEventListener('click',ev=>{
    if(!confirm(el.dataset.confirm))ev.preventDefault();
  }));
  // Toast for flash messages
  const flash=document.querySelector('.flash');
  if(flash){
    const toast=document.createElement('div');toast.className='toast';toast.textContent=flash.textContent.trim();
    document.body.appendChild(toast);
    requestAnimationFrame(()=>toast.classList.add('show'));
    setTimeout(()=>toast.classList.remove('show'),3400);
  }
  // Modals: [data-open-modal="id"] opens #id, [data-close-modal] closes
  document.querySelectorAll('[data-open-modal]').forEach(b=>b.addEventListener('click',()=>{
    const m=document.getElementById(b.dataset.openModal); if(m)m.classList.add('open');
  }));
  document.querySelectorAll('.modal-back').forEach(m=>{
    m.addEventListener('click',ev=>{ if(ev.target===m||ev.target.closest('[data-close-modal]')) m.classList.remove('open'); });
  });
  // Live table search: input[data-search-table="tableId"]
  document.querySelectorAll('[data-search-table]').forEach(inp=>inp.addEventListener('input',()=>{
    const q=inp.value.trim().toLowerCase();
    document.querySelectorAll('#'+inp.dataset.searchTable+' tbody tr, #'+inp.dataset.searchTable+' tr[data-row]').forEach(tr=>{
      tr.style.display=tr.textContent.toLowerCase().includes(q)?'':'none';
    });
  }));
  // Tooth chart: click cycles status, saves via fetch, toast feedback
  const order=['healthy','caries','filled','crown','root_canal','implant','extracted','missing'];
  document.querySelectorAll('.tooth').forEach(btn=>btn.addEventListener('click',async()=>{
    const cur=btn.dataset.status||'healthy';
    const next=order[(order.indexOf(cur)+1)%order.length];
    btn.className='tooth '+next; btn.dataset.status=next; btn.title=btn.dataset.tooth+' · '+next;
    const fd=new FormData();
    fd.append('_csrf',document.querySelector('meta[name=csrf]').content);
    fd.append('patient_id',btn.dataset.patient); fd.append('tooth',btn.dataset.tooth); fd.append('status',next);
    try{
      const r=await fetch('tooth-save.php',{method:'POST',body:fd});
      if(!r.ok)throw new Error('save');
    }catch(e){btn.className='tooth '+cur;btn.dataset.status=cur;alert('Save failed');}
  }));
});
