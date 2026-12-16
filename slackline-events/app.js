document.querySelectorAll('.slpl[data-url]').forEach(root=>{
 const $=s=>root.querySelector(s), url=root.dataset.url;
 const colors={Meeting:'#B6DECB',Zawody:'#F3B4B4',Festiwal:'#D6C5EE',Warsztaty:'#F6E199'};
 const rules={day:'codziennie',week:'co tydzień',month:'co miesiąc'};
 const demo=null;
 const chosen=new Set();
 let all=[],listMode=false;
 const cityKey=c=>c.trim().replace(/ +/g,' ').toLocaleLowerCase('pl');
 const iso=d=>d.toISOString().slice(0,10);
 function expand(e){
   if(!rules[e.repeat])return [e];
   const dates=[],d=new Date(e.start+'T00:00:00Z'),day=d.getUTCDate();
   for(let i=0;i<366 && iso(d)<=e.finish;i++){
     if(e.repeat!=='month'||day===d.getUTCDate()) dates.push({...e,start:iso(d),finish:iso(d)});
     d.setUTCDate(d.getUTCDate()+(e.repeat==='week'?7:1));
   }
   return dates;
 }
 root.innerHTML=`
 <div class="sl-head"><strong aria-live="polite"></strong><button class="sl-add">＋ Dodaj wydarzenie</button></div>
 <div class="sl-nav"><button aria-label="Poprzedni miesiąc">‹</button><button>Dzisiaj</button><button aria-label="Następny miesiąc">›</button><label class="sl-isa"><input type="checkbox"> Kalendarz ISA</label><details><summary>Miasta ▾</summary><aside><input type="search" placeholder="Szukaj miasta" aria-label="Szukaj miasta"><div></div><button type="button">Wyczyść wybór</button></aside></details></div>
 <div class="sl-tools"><div class="sl-switch"><button aria-pressed="true">Kalendarz</button><button aria-pressed="false">Lista</button></div>
 <div class="sl-key">${['Warsztaty','Zawody','Festiwal','Meeting'].map(k=>'<span style="--dot:'+colors[k]+'">'+k+'</span>').join('')}</div></div><div class="sl-list" hidden></div>
 <div role="status"></div><div class="sl-grid"></div>
 <dialog aria-label="Wydarzenia"><button class="sl-x" aria-label="Zamknij">×</button><section></section></dialog>`;
 const dlg=$('dialog'), box=$('section'), status=$('[role=status]');
 let outside=false;
 function backdrop(e){
   const r=dlg.getBoundingClientRect();
   return e.target===dlg && (e.clientX<r.left||e.clientX>r.right||e.clientY<r.top||e.clientY>r.bottom);
 }
 dlg.addEventListener("pointerdown",e=>{outside=backdrop(e)});
 dlg.onclick=e=>{if(outside&&backdrop(e))dlg.close();outside=false};
 function success(){
   const toast=document.createElement('div');
   toast.className='slpl-notice';toast.setAttribute('role','status');
   document.body.append(toast);
   toast.textContent='✓ Wydarzenie wysłane do zatwierdzenia';
   setTimeout(()=>toast.remove(),4000);
 }
 $('.sl-x').onclick=()=>dlg.close();
 const format=d=>new Date(d+'T12:00:00').toLocaleDateString('pl-PL',{day:'numeric',month:'long',year:'numeric'});
 function show(day,only){
   box.replaceChildren();
   const add=(tag,txt)=>{const n=document.createElement(tag); n.textContent=txt;box.append(n);return n};
   add('h3',format(day));
   (only?[only]:cal.getEvents()).filter(e=>e.startStr<=day && day<=e.extendedProps.finish).forEach(e=>{
     const x=e.extendedProps;
     add('h4',e.title).style.borderLeft='6px solid '+colors[x.kind];
     add('div',(x.isa?'ISA · ':'')+x.kind+(x.repeat?' · '+rules[x.repeat]+' · '+x.begin+'–'+x.until:''));
     add('b',x.city+' · '+format(e.startStr)+(e.startStr===x.finish?'':' – '+format(x.finish)));
     if(x.description)add('p',x.description);
     if(/^https:\/\//.test(x.link)){
       const a=add('a','Strona wydarzenia ↗');a.href=x.link;a.target='_blank';a.rel='noopener noreferrer nofollow ugc';
     }
   });
   add('button','Dodaj wydarzenie').onclick=()=>form(day);
   dlg.showModal();dlg.scrollTop=0;
 }
 function form(day){
   box.innerHTML=`<h3>Dodaj wydarzenie</h3><form>
   <label>Nazwa wydarzenia<input name="title" required maxlength="90"></label>
   <label>Kategoria<select name="kind" required>${Object.keys(colors).map(k=>'<option>'+k+'</option>').join('')}</select></label>
   <label>Miejscowość<input name="city" required maxlength="60"></label>
   <div class="sl-dates"><label>Od<input type="date" name="start" required></label><label>Do (włącznie)<input type="date" name="finish" required></label></div>
   <label class="sl-check"><input type="checkbox" name="series"> Wydarzenie cykliczne</label>
   <fieldset hidden disabled><label>Powtarzaj<select name="repeat"><option value="day">Codziennie</option><option value="week" selected>Co tydzień</option><option value="month">Co miesiąc</option></select></label>
   <div class="sl-dates"><label>Godzina od<input type="time" required name="begin"></label><label>Godzina do<input type="time" required name="until"></label></div>
   <small>Daty powyżej wyznaczają zakres serii (do 366 dni). Czas polski. Miesiące bez wybranego dnia są pomijane.</small></fieldset>
   <label>Opis (opcjonalny)<textarea name="description" rows="3" maxlength="600" placeholder="Godzina, miejsce zbiórki i inne szczegóły"></textarea></label>
   <label>Link (opcjonalny)<input type="text" inputmode="url" name="link" maxlength="250" placeholder="np. Facebook, Instagram"></label>
   <input type="hidden" name="website"><small>Po zatwierdzeniu wszystkie podane informacje będą publiczne.</small>
   <div role="alert"></div><button>Wyślij do zatwierdzenia</button></form>`;
   const f=$('form'),{start,finish}=f.elements;
   finish.value=start.value=day;
   start.onchange=()=>{finish.min=start.value;if(finish.value<start.value)finish.value=start.value};
   start.onchange();
   const fields=f.elements,alert=f.querySelector('[role=alert]');
   fields.series.onchange=()=>{
     const rule=f.querySelector('fieldset');
     rule.hidden=rule.disabled=!fields.series.checked;
   };
   f.onsubmit=async ev=>{
     ev.preventDefault();const btn=f.querySelector('button:last-child:not([type])')||f.lastElementChild;
     const dataIn=Object.fromEntries(new FormData(f));
     if(dataIn.link.trim()){
       try{
         const link=new URL('https://'+dataIn.link.trim().replace(/^https?:\/\//i,''));
         if(!link.hostname.includes('.')||link.username||link.password)throw Error();
         dataIn.link=link.href;
       }catch{alert.textContent='Sprawdź adres strony.';return}
     }
     if(dataIn.repeat){
       if(dataIn.until<=dataIn.begin){alert.textContent='Sprawdź godziny.';return}
       if(Date.parse(dataIn.finish)-Date.parse(dataIn.start)>365*86400000){alert.textContent='Seria może obejmować najwyżej 366 dni.';return}
     }
     if(demo){
       demo.push(dataIn);dlg.close();chosen.clear();cal.gotoDate(dataIn.start);cal.refetchEvents();
       success();return;
     }
     btn.disabled=true;
     try{
       const res=await fetch(url,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(dataIn)});
       const data=await res.json();
       if(!res.ok||!data.ok){f.querySelector('[role=alert]').textContent=data.message||'Nie udało się zapisać.';return}
       if(f.isConnected&&dlg.open)dlg.close();
       success();
     }catch{f.querySelector('[role=alert]').textContent='Brak potwierdzenia zapisu. Sprawdź połączenie.'}
     finally{btn.disabled=false}
   };
   dlg.showModal();dlg.scrollTop=0;
 }
 const today=()=>new Intl.DateTimeFormat('sv-SE',{timeZone:'Europe/Warsaw'}).format(new Date());
 $('.sl-add').onclick=()=>form(today());
 const isa=$('.sl-isa input');
 isa.onchange=()=>cal.refetchEvents();
 const visible=()=>all.filter(e=>e.isa?isa.checked:!chosen.size||chosen.has(cityKey(e.city)));
 const details=$('details'),search=$('aside input'),options=$('aside div'),list=$('.sl-list');
 function cities(){
   const counts=new Map();
   for(const e of all){
     if(e.isa)continue;
     const key=cityKey(e.city);
     if(!counts.has(key))counts.set(key,{name:e.city,count:0});
     counts.get(key).count++;
   }
   for(const k of chosen)if(!counts.has(k))chosen.delete(k);
   options.replaceChildren();
   $('summary').textContent=(chosen.size?'Miasta ('+chosen.size+')':'Miasta')+' ▾';
   for(const [key,{name,count}] of [...counts].sort((a,b)=>b[1].count-a[1].count||a[0].localeCompare(b[0],'pl'))){
     if(!key.includes(cityKey(search.value)))continue;
     const l=document.createElement('label'),input=document.createElement('input');
     input.type='checkbox';input.checked=chosen.has(key);
     input.onchange=()=>{if(input.checked)chosen.add(key);else chosen.delete(key);cal.refetchEvents()};
     l.append(input,name+' ('+count+')');options.append(l);
   }
   if(!options.children.length)options.textContent='Brak miast';
 }
 search.oninput=cities;
 $('aside button').onclick=()=>{chosen.clear();search.value='';cal.refetchEvents()};
 document.addEventListener('click',e=>{if(!details.contains(e.target))details.open=false});
 details.onkeydown=e=>{if(e.key==='Escape')details.open=false};
 function drawList(view){
   const month=view.currentStart.toLocaleDateString('sv-SE').slice(0,7);
   list.replaceChildren();
   const rows=visible().filter(e=>e.start.slice(0,7)<=month&&e.finish.slice(0,7)>=month)
     .sort((a,b)=>(a.start+(a.begin||'')).localeCompare(b.start+(b.begin||'')));
   for(const e of rows){
     const card=document.createElement('button'),title=document.createElement('b'),sub=document.createElement('small');
     card.style.backgroundColor=colors[e.kind];title.textContent=(e.isa?'ISA · ':'')+e.title;
     sub.textContent=e.city+' · '+format(e.start)+(e.finish!==e.start?' – '+format(e.finish):'')+(e.repeat?' · '+e.begin+'–'+e.until:'')+' · '+e.kind;
     card.append(title,sub);card.onclick=()=>show(e.start,{startStr:e.start,title:e.title,extendedProps:e});list.append(card);
   }
   if(!rows.length)list.textContent='Brak wydarzeń w tym miesiącu.';
 }
 const switches=root.querySelectorAll('.sl-switch button');
 switches.forEach((b,i)=>b.onclick=()=>{
   listMode=!!i;list.hidden=!listMode;$('.sl-grid').hidden=listMode;
   switches.forEach(x=>x.setAttribute('aria-pressed',String(x===b)));
   if(!listMode)cal.updateSize();
 });

 const cal=new FullCalendar.Calendar($('.sl-grid'),{
   locale:'pl',firstDay:1,initialDate:today(),now:today(),headerToolbar:false,height:'auto',fixedWeekCount:false,
   datesSet:i=>{$('strong').textContent=i.view.title;drawList(i.view)},
   events:async()=>{
     let rows=await Promise.resolve(demo);
     if(!rows){const r=await fetch(url,{cache:'no-store'});if(!r.ok)throw Error();rows=await r.json()}
     all=rows.filter(e=>e.start&&e.finish).flatMap(expand).map(e=>({...e,kind:colors[e.kind]?e.kind:'Meeting'}));
     cities();drawList(cal.view);
     return visible().map(e=>{
       const end=new Date(e.finish+'T00:00:00Z');end.setUTCDate(end.getUTCDate()+1);
       return {...e,backgroundColor:colors[e.kind],end:end.toISOString().slice(0,10),allDay:true};
     });
   },
   eventSourceFailure:err=>{console.error(err);status.textContent='Nie udało się pobrać wydarzeń. Odśwież stronę.'},
   dateClick:i=>show(i.dateStr),
   eventContent:i=>({domNodes:[document.createTextNode((i.event.extendedProps.isa?'ISA · ':'')+i.event.title)]}),
   eventDidMount:i=>{
     const el=i.el;el.tabIndex=0;el.setAttribute('role','button');el.title=i.event.title+' · '+i.event.extendedProps.city;
     el.onkeydown=e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();show(i.event.startStr,i.event)}};
   },
   eventClick:i=>{const cell=document.elementsFromPoint(i.jsEvent.clientX,i.jsEvent.clientY).find(n=>n.dataset.date);show(cell?.dataset.date||i.event.startStr,i.event)}
 });
 root.querySelectorAll('.sl-nav > button').forEach((b,i)=>b.onclick=()=>[()=>cal.prev(),()=>cal.gotoDate(today()),()=>cal.next()][i]());
 cal.render();
});