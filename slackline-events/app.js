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
   if(toast.showPopover){
     toast.setAttribute('popover','manual');
     toast.showPopover();
   }
   setTimeout(()=>toast.remove(),4000);
 }
 $('.sl-x').onclick=()=>dlg.close();
 const format=d=>new Date(d+'T12:00:00').toLocaleDateString('pl-PL',{day:'numeric',month:'long',year:'numeric'});
 // A single occurrence, never an RRULE. All-day end dates are exclusive.
 const stamp=date=>date.toISOString().replace(/[-:]/g,'').replace(/\.\d{3}/,'');
 function warsaw(day,time){
   const fmt=new Intl.DateTimeFormat('sv-SE',{timeZone:'Europe/Warsaw',hour:'2-digit',minute:'2-digit',hourCycle:'h23'});
   const wall=Date.parse(day+'T'+time+':00Z');
   for(const hours of [1,2]){
     const instant=new Date(wall-hours*3600000);
     if(fmt.format(instant)===time)return instant;
   }
   return new Date(wall-3600000);
 }
 function calendarData(e){
   let a,b;
   if(e.begin&&e.until){
     a=warsaw(e.start,e.begin);b=warsaw(e.repeat?e.start:e.finish,e.until);
   }else if(e.isa){
     if(e.startsAt&&e.endsAt){a=new Date(e.startsAt);b=new Date(e.endsAt)}
     else{
       // Older imports stored the original UTC offset in the first description line.
       const m=/^(\d\d:\d\d)–(\d\d:\d\d) \(UTC([+-]\d\d:\d\d)\)/.exec(e.description);
       if(m){a=new Date(e.start+'T'+m[1]+m[3]);b=new Date(e.finish+'T'+m[2]+m[3]);if(b<=a)b.setUTCDate(b.getUTCDate()+1)}
     }
   }
   const timed=b>a;
   const start=timed?stamp(a):e.start.replaceAll('-','');
   const end=timed?stamp(b):iso(new Date(Date.parse(e.finish+'T00:00:00Z')+86400000)).replaceAll('-','');
   const details=[e.description,e.link].filter(Boolean).join('\n\n');
   const location=e.venue||'';
   const params=new URLSearchParams({action:'TEMPLATE',text:e.title,dates:start+'/'+end,details,location});
   const google='https://calendar.google.com/calendar/r/eventedit?'+params;
   const esc=s=>s.replace(/\\/g,'\\\\').replace(/\r\n?|\n/g,'\\n').replace(/[,;]/g,'\\$&');
   const encoder=new TextEncoder();
   function fold(line){
     let bytes=0,out='';
     for(const ch of line){
       const n=encoder.encode(ch).length;
       if(bytes+n>75){out+='\r\n ';bytes=1}
       out+=ch;bytes+=n;
     }
     return out;
   }
   const type=timed?':':';VALUE=DATE:';
   const uid=encodeURIComponent(e.id||e.title)+'-'+e.start+'@slackline.org.pl';
   const ics=['BEGIN:VCALENDAR','VERSION:2.0','PRODID:-//Slackline Polska//Events//PL',
     'CALSCALE:GREGORIAN','BEGIN:VEVENT','UID:'+uid,'DTSTAMP:'+stamp(new Date()),
     'DTSTART'+type+start,'DTEND'+type+end,'SUMMARY:'+esc(e.title),
     location&&'LOCATION:'+esc(location),details&&'DESCRIPTION:'+esc(details),
     'END:VEVENT','END:VCALENDAR'].filter(Boolean).map(fold).join('\r\n')+'\r\n';
   return {google,ics};
 }
 const icons={
   google:'<svg aria-hidden="true" viewBox="0 0 24 24"><path fill="#4285f4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92a5.06 5.06 0 0 1-2.2 3.32v2.76h3.57c2.09-1.92 3.27-4.75 3.27-8.09Z"/><path fill="#34a853" d="M12 23c2.97 0 5.46-.98 7.29-2.66l-3.57-2.76c-.99.66-2.25 1.05-3.72 1.05-2.86 0-5.29-1.93-6.16-4.53H2.15v2.84A11 11 0 0 0 12 23Z"/><path fill="#fbbc05" d="M5.84 14.1a6.6 6.6 0 0 1 0-4.2V7.06H2.15a11 11 0 0 0 0 9.88Z"/><path fill="#ea4335" d="M12 5.37c1.62 0 3.07.56 4.21 1.65l3.15-3.15A10.58 10.58 0 0 0 12 1a11 11 0 0 0-9.85 6.06L5.84 9.9C6.71 7.3 9.14 5.37 12 5.37Z"/></svg>',
   apple:'<svg aria-hidden="true" viewBox="0 0 24 24"><path fill="currentColor" d="M17.1.6c.2 2.8-2.2 5.5-5 5.4-.3-2.7 2.2-5.1 5-5.4ZM21.3 8.3c-3.8 2.2-3.4 7.6.7 9.1-1 2.6-3 6.1-5.3 6.1-1.6 0-2.3-1-4.3-1s-2.9 1-4.3 1C5.4 23.5 2 17.4 2 12.8 2 8.9 4.7 6 8 6c1.7 0 3.1 1.1 4.3 1.1S15.1 6 17 6c1.8 0 3.3.8 4.3 2.3Z"/></svg>'
 };
 function exportLinks(e){
   const data=calendarData(e);
   const area=document.createElement('div');
   area.className='sl-export';
   const label=document.createElement('strong');
   label.textContent=e.repeat?'Dodaj ten termin do kalendarza':'Dodaj do kalendarza';
   area.append(label);
   const google=document.createElement('a'),apple=document.createElement('a');
   google.innerHTML=icons.google+'Google Calendar';
   google.href=data.google;google.target='_blank';google.rel='noopener noreferrer';
   apple.innerHTML=icons.apple+'Apple Calendar';
   if(root.dataset.ics){
     const link=new URL(root.dataset.ics);
     link.searchParams.set('slpl_ics',e.id);
     link.searchParams.set('slpl_day',e.start);
     apple.href=link.href;
   }else{
     apple.href=URL.createObjectURL(new Blob([data.ics],{type:'text/calendar;charset=utf-8'}));
     dlg.addEventListener('close',()=>URL.revokeObjectURL(apple.href),{once:true});
   }
   apple.title='Otwórz wydarzenie w kalendarzu Apple';
   area.append(google,apple);box.append(area);
 }
 function when(start,e){
   const timed=e.begin&&e.until;
   if(start===e.finish)return format(start)+(timed?' · '+e.begin+'–'+e.until:'');
   return format(start)+(timed?', '+e.begin:'')+' – '+format(e.finish)+(timed?', '+e.until:'');
 }
 function show(day,only){
   box.replaceChildren();
   const add=(tag,txt)=>{const n=document.createElement(tag); n.textContent=txt;box.append(n);return n};
   add('h3',format(day));
   (only?[only]:cal.getEvents()).filter(e=>e.startStr<=day && day<=e.extendedProps.finish).forEach(e=>{
     const x=e.extendedProps;
     add('h4',e.title).style.borderLeft='6px solid '+colors[x.kind];
     add('div',(x.isa?'ISA · ':'')+x.kind+(x.repeat?' · '+rules[x.repeat]:''));
     add('b',when(e.startStr,x));
     if(x.venue)add('p','Miejsce: '+x.venue).className='sl-place';
     if(x.description)add('p',x.description);
     if(/^https:\/\//.test(x.link)){
       const a=add('a','Strona wydarzenia ↗');a.href=x.link;a.target='_blank';a.rel='noopener noreferrer nofollow ugc';
     }
     exportLinks({...x,title:e.title,start:e.startStr,id:e.id||x.id});
   });
   if(!box.querySelector('h4'))add('p','Brak wydarzeń w tym dniu.');
   dlg.showModal();dlg.scrollTop=0;
 }
 function form(day){
   box.innerHTML=`<h3>Dodaj wydarzenie</h3><form>
   <label>Nazwa wydarzenia<input name="title" required maxlength="90"></label>
   <label>Kategoria<select name="kind" required>${Object.keys(colors).map(k=>'<option>'+k+'</option>').join('')}</select></label>
   <label>Miejscowość<input name="city" required maxlength="60"><small>Do filtrowania wydarzeń</small></label>
   <label>Dokładne miejsce wydarzenia<input name="venue" maxlength="200" placeholder="np. Park Skaryszewski, wejście od ronda Waszyngtona, Warszawa"><small>Opcjonalnie. Podaj pełny adres z miejscowością. Trafi do kalendarza Google lub Apple.</small></label>
   <div class="sl-dates"><label>Od<input type="date" name="start" required></label><label>Godzina rozpoczęcia<input type="time" name="begin"></label></div>
   <div class="sl-dates"><label>Do (włącznie)<input type="date" name="finish" required></label><label>Godzina zakończenia<input type="time" name="until"></label></div>
   <small class="sl-time-help">Czas polski. Dla wydarzenia całodniowego zostaw obie godziny puste.</small>
   <label class="sl-check"><input type="checkbox" name="series"> Wydarzenie cykliczne</label>
   <fieldset hidden disabled><label>Powtarzaj<select name="repeat"><option value="day">Codziennie</option><option value="week" selected>Co tydzień</option><option value="month">Co miesiąc</option></select></label>
   <small>Daty powyżej wyznaczają zakres serii (do 366 dni). Czas polski. Miesiące bez wybranego dnia są pomijane.</small></fieldset>
   <label>Opis (opcjonalny)<textarea name="description" rows="3" maxlength="600" placeholder="Dodatkowe informacje o wydarzeniu"></textarea></label>
   <label>Link (opcjonalny)<input type="text" inputmode="url" name="link" maxlength="250" placeholder="np. Facebook, Instagram"></label>
   <input type="hidden" name="website"><small>Po zatwierdzeniu wszystkie podane informacje będą publiczne.</small>
   <div role="alert"></div><button type="button">Wyślij do zatwierdzenia</button></form>`;
   const f=$('form'),{start,finish}=f.elements;
   finish.value=start.value=day;
   start.onchange=()=>{finish.min=start.value;if(finish.value<start.value)finish.value=start.value};
   start.onchange();
   const fields=f.elements,alert=f.querySelector('[role=alert]');
   fields.series.onchange=()=>{
     const rule=f.querySelector('fieldset');
     rule.hidden=rule.disabled=!fields.series.checked;
     fields.begin.required=fields.until.required=fields.series.checked;
     f.querySelector('.sl-time-help').hidden=fields.series.checked;
   };
   const btn=f.querySelector('button');
   const controls=[...f.querySelectorAll('input:not([type=hidden]),select,textarea,button')];
   for(const input of controls){
     if(input.matches('input:not([type=checkbox])'))input.setAttribute('enterkeyhint','next');
   }
   f.onkeydown=ev=>{
     if(ev.key!=='Enter'||ev.isComposing||!ev.target.matches('input'))return;
     ev.preventDefault();
     const next=controls.slice(controls.indexOf(ev.target)+1).find(el=>!el.matches(':disabled'));
     next?.focus();
   };
   // Only explicit button activation may send the form, including on iOS.
   f.onsubmit=ev=>ev.preventDefault();
   btn.onclick=async ()=>{
     if(btn.disabled||!f.reportValidity())return;
     const dataIn=Object.fromEntries(new FormData(f));
     if(dataIn.link.trim()){
       try{
         const link=new URL('https://'+dataIn.link.trim().replace(/^https?:\/\//i,''));
         if(!link.hostname.includes('.')||link.username||link.password)throw Error();
         dataIn.link=link.href;
       }catch{alert.textContent='Sprawdź adres strony.';return}
     }
     if(!!dataIn.begin!==!!dataIn.until){alert.textContent='Podaj obie godziny lub zostaw obie puste.';return}
     if(dataIn.begin&&(dataIn.repeat||dataIn.start===dataIn.finish)&&dataIn.until<=dataIn.begin){
       alert.textContent='Godzina zakończenia musi być późniejsza niż godzina rozpoczęcia.';return
     }
     if(dataIn.repeat){
       if(Date.parse(dataIn.finish)-Date.parse(dataIn.start)>365*86400000){alert.textContent='Seria może obejmować najwyżej 366 dni.';return}
     }
     if(demo){
       dataIn.id='demo-'+demo.length;demo.push(dataIn);dlg.close();chosen.clear();cal.gotoDate(dataIn.start);cal.refetchEvents();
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
     sub.textContent=(e.venue?e.venue+' · ':'')+when(e.start,e)+' · '+e.kind;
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
     all=rows.filter(e=>e.start&&e.finish).flatMap(expand).map(e=>({...e,venue:e.venue||(e.isa&&e.city!=='Lokalizacja niepodana'?e.city:''),kind:colors[e.kind]?e.kind:'Meeting'}));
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
     const el=i.el;el.tabIndex=0;el.setAttribute('role','button');el.title=[i.event.title,i.event.extendedProps.venue].filter(Boolean).join(' · ');
     el.onkeydown=e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();show(i.event.startStr,i.event)}};
   },
   eventClick:i=>{const cell=document.elementsFromPoint(i.jsEvent.clientX,i.jsEvent.clientY).find(n=>n.dataset.date);show(cell?.dataset.date||i.event.startStr,i.event)}
 });
 root.querySelectorAll('.sl-nav > button').forEach((b,i)=>b.onclick=()=>[()=>cal.prev(),()=>cal.gotoDate(today()),()=>cal.next()][i]());
 cal.render();
});