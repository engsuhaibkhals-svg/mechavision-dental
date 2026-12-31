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
  // Tooth chart: click cycles status, saves via fetch
  const order=['healthy','caries','filled','crown','root_canal','implant','extracted','missing'];
  document.querySelectorAll('.tooth').forEach(btn=>btn.addEventListener('click',async()=>{
    const cur=btn.dataset.status||'healthy';
    const next=order[(order.indexOf(cur)+1)%order.length];
    btn.className='tooth '+next; btn.dataset.status=next; btn.title=next;
    const fd=new FormData();
    fd.append('_csrf',document.querySelector('meta[name=csrf]').content);
    fd.append('patient_id',btn.dataset.patient); fd.append('tooth',btn.dataset.tooth); fd.append('status',next);
    const r=await fetch('tooth-save.php',{method:'POST',body:fd});
    if(!r.ok){btn.className='tooth '+cur;btn.dataset.status=cur;alert('Save failed');}
  }));
});
