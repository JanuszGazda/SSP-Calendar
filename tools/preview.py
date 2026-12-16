from pathlib import Path
import json
import os
os.chdir(Path(__file__).resolve().parents[1])
read=lambda x:Path('slackline-events/'+x).read_text(encoding='utf-8')
events=[dict(title=t,city=c,start=f'2027-06-{a:02}',finish=f'2027-06-{b:02}',description=d,link='') for a,b,t,c,d in [
(2,2,'Parkowanie','Warszawa','17:30 · Pole Mokotowskie. Zapraszamy początkujących!'),
(4,6,'Highline Weekend','Sokoliki','Trzy dni w Sokolikach. Spotkanie w piątek o 10:00.'),
(10,10,'Longline','Poznań','18:00 · Park Cytadela.'),
(12,12,'Jam na Błoniach','Kraków','15:00 · Spotykamy się przy wejściu od al. 3 Maja.'),
(12,12,'Warsztaty','Gdańsk','11:00 · Park Reagana. Pierwsze kroki na taśmie.'),
(17,20,'Festiwal Slackline Polska','Wrocław','Cztery dni warsztatów i wspólnego chodzenia po taśmach.'),
(22,22,'Parkowanie','Łódź','17:00 · Park na Zdrowiu.'),
(26,27,'Waterline Jam','Giżycko','Start o 10:00 przy plaży miejskiej.')]]
for e,k in zip(events,['Meeting','Meeting','Zawody','Meeting','Warsztaty','Festiwal','Meeting','Zawody']): e['kind']=k
events[0].update(repeat='week',begin='17:30',until='20:00',finish='2027-06-30')
events[1].update(begin='10:00',until='16:00',description='Trzy dni w Sokolikach.')
events[2].update(begin='18:00',until='20:30',description='Spotkanie w Parku Cytadela.')
venues=['Pole Mokotowskie, wejście od ul. Batorego, Warszawa','Schronisko Szwajcarka, Janowice Wielkie','Park Cytadela, Poznań','Błonia, wejście od al. 3 Maja, Kraków','Park Reagana, Gdańsk','Park Szczytnicki, Wrocław','Park na Zdrowiu, Łódź','Plaża Miejska, Giżycko']
for i,e in enumerate(events): e.update(venue=venues[i],id=f'demo-{i}')
events[0]['description']='Zapraszamy początkujących!'
events.extend(e for e in json.load(open('preview/isa.json',encoding='utf-8')) if e['isa'])
import base64
js=read('app.js').replace('const demo=null','const demo='+json.dumps(events)).replace("const today=()=>new Intl.DateTimeFormat('sv-SE',{timeZone:'Europe/Warsaw'}).format(new Date());","const today=()=>'2027-06-16';")
html='<!doctype html><meta charset=utf-8><meta name=viewport content="width=device-width,initial-scale=1"><title>Slackline Polska • Podgląd</title><style>body{margin:0 auto;padding:0 16px;max-width:1080px}'+read('style.css')+'</style><div class="slpl" data-url="demo"></div>'+''.join('<script>'+s.replace('</script','<\\/script')+'</script>' for s in [read('calendar.js'),read('pl.js'),js])
for path in Path('slackline-events').glob('*.woff2'):
 html=html.replace('./'+path.name,'data:font/woff2;base64,'+base64.b64encode(path.read_bytes()).decode())
Path('preview/index.html').write_text(html,encoding='utf-8')
