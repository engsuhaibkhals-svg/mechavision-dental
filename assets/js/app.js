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

/* ===== v3: toast helper, Ctrl+K search, drag & drop, PWA ===== */
window.mvToast=function(msg,ok){
  var toast=document.createElement('div');toast.className='toast';
  if(ok===false)toast.style.background='linear-gradient(135deg,#8f0c1a,#e11d2e)';
  toast.textContent=msg;document.body.appendChild(toast);
  requestAnimationFrame(function(){toast.classList.add('show');});
  setTimeout(function(){toast.classList.remove('show');setTimeout(function(){toast.remove();},400);},3400);
};
document.addEventListener('DOMContentLoaded',function(){
  // PWA service worker (static assets only)
  if('serviceWorker' in navigator && (location.protocol==='https:'||location.hostname==='localhost'||location.hostname==='127.0.0.1')){
    navigator.serviceWorker.register('service-worker.js').catch(function(){});
  }
  // ---- Ctrl+K global search ----
  var modal=document.getElementById('searchModal'), input=document.getElementById('searchInput'),
      box=document.getElementById('searchResults'), openBtn=document.getElementById('searchOpen');
  if(modal&&input&&box){
    var items=[], sel=0, timer=null;
    function open(){modal.classList.add('open');input.value='';box.innerHTML='';items=[];setTimeout(function(){input.focus();},30);}
    function close(){modal.classList.remove('open');}
    function render(){
      if(!items.length){box.innerHTML='<div class="empty" style="padding:18px">'+box.dataset.noResults+'</div>';return;}
      box.innerHTML=items.map(function(r,i){
        return '<a class="search-item'+(i===sel?' sel':'')+'" href="'+r.url+'"><span style="font-size:20px">'+r.icon+'</span><span><b></b><small></small></span></a>';
      }).join('');
      box.querySelectorAll('.search-item').forEach(function(el,i){
        el.querySelector('b').textContent=items[i].label;
        el.querySelector('small').textContent=items[i].sub||'';
        el.addEventListener('mouseenter',function(){sel=i;render();});
      });
    }
    document.addEventListener('keydown',function(ev){
      if((ev.ctrlKey||ev.metaKey)&&ev.key.toLowerCase()==='k'){ev.preventDefault();open();}
      if(!modal.classList.contains('open'))return;
      if(ev.key==='Escape')close();
      if(ev.key==='ArrowDown'){ev.preventDefault();sel=Math.min(items.length-1,sel+1);render();}
      if(ev.key==='ArrowUp'){ev.preventDefault();sel=Math.max(0,sel-1);render();}
      if(ev.key==='Enter'&&items[sel]){location.href=items[sel].url;}
    });
    if(openBtn)openBtn.addEventListener('click',open);
    input.addEventListener('input',function(){
      clearTimeout(timer);
      timer=setTimeout(async function(){
        var q=input.value.trim();
        if(q.length<2){items=[];box.innerHTML='';return;}
        try{
          var r=await fetch('api-search.php?q='+encodeURIComponent(q));
          var data=await r.json(); items=data.results||[]; sel=0; render();
        }catch(e){items=[];render();}
      },160);
    });
  }
  // ---- Drag & drop rescheduling (week calendar days + day time rows) ----
  var dragId=null;
  document.querySelectorAll('[data-appt-id]').forEach(function(el){
    el.setAttribute('draggable','true');
    el.addEventListener('dragstart',function(ev){
      dragId=el.dataset.apptId; el.classList.add('dragging');
      ev.dataTransfer.setData('text/plain',dragId); ev.dataTransfer.effectAllowed='move';
    });
    el.addEventListener('dragend',function(){el.classList.remove('dragging');});
  });
  document.querySelectorAll('[data-drop-date]').forEach(function(zone){
    zone.addEventListener('dragover',function(ev){ev.preventDefault();zone.classList.add('drop-over');});
    zone.addEventListener('dragleave',function(){zone.classList.remove('drop-over');});
    zone.addEventListener('drop',async function(ev){
      ev.preventDefault(); zone.classList.remove('drop-over');
      var id=dragId||ev.dataTransfer.getData('text/plain'); if(!id)return;
      var fd=new FormData();
      fd.append('_csrf',document.querySelector('meta[name=csrf]').content);
      fd.append('id',id); fd.append('date',zone.dataset.dropDate);
      if(zone.dataset.dropTime)fd.append('time',zone.dataset.dropTime);
      try{
        var r=await fetch('api-reschedule.php',{method:'POST',body:fd});
        var data=await r.json();
        window.mvToast(data.message||'',!!data.ok);
        if(data.ok)setTimeout(function(){location.reload();},700);
      }catch(e){window.mvToast('Error',false);}
    });
  });
});
