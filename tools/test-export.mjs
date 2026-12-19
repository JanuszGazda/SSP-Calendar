import {readFileSync} from 'node:fs';
import assert from 'node:assert/strict';
import vm from 'node:vm';
const js=readFileSync(new URL('../slackline-events/app.js',import.meta.url),'utf8');
const run=vm.runInNewContext(js.slice(js.indexOf(' const iso='),js.indexOf(' function expand('))+js.slice(js.indexOf(' const stamp='),js.indexOf(' const icons='))+'calendarData',{URLSearchParams,TextEncoder});
const event={title:'Próba, test',city:'FILTERONLY',venue:'Łąka, ul. Żółta 2; Kraków',description:'ż'.repeat(100)+'\nDruga linia',start:'2027-06-02',finish:'2027-06-04'};
for(const [extra,dates] of [
 [{},'20270602/20270605'],
 [{finish:event.start,begin:'18:00',until:'20:30'},'20270602T160000Z/20270602T183000Z'],
 [{begin:'21:30',until:'08:15'},'20270602T193000Z/20270604T061500Z'],
 [{start:'2027-03-27',finish:'2027-03-28',begin:'20:00',until:'10:00'},'20270327T190000Z/20270328T080000Z'],
 [{repeat:'week',begin:'17:30',until:'19:00'},'20270602T153000Z/20270602T170000Z'],
 [{start:'2027-01-02',repeat:'month',begin:'17:30',until:'19:00'},'20270102T163000Z/20270102T180000Z'],
 [{isa:true,description:'19:00–21:00 (UTC+02:00)',finish:event.start},'20270602T170000Z/20270602T190000Z'],
 [{isa:true,startsAt:'2027-06-02T18:00:00+02:00',endsAt:'2027-06-02T19:00:00+02:00'},'20270602T160000Z/20270602T170000Z']
]){
 const {ics,google}=run({...event,...extra});
 const params=new URL(google).searchParams;
 assert.equal(params.get('dates'),dates);
 assert.equal(params.get('location'),event.venue);
 assert(!ics.includes('FILTERONLY')&&!google.includes('FILTERONLY')&&!ics.includes('RRULE'));
 assert(ics.includes('LOCATION:Łąka\\, ul. Żółta 2\\; Kraków'));
 assert(ics.split('\r\n').every(l=>Buffer.byteLength(l)<=75));
 for(const date of dates.split('/'))assert(ics.includes(':'+date+'\r\n'));
}
assert(!run({...event,venue:''}).ics.includes('LOCATION:'));
console.log('OK');
