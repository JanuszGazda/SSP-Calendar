<?php
namespace SlackPL;
defined('ABSPATH') || exit;

function isa_text($value){
    return trim(html_entity_decode(wp_strip_all_tags(preg_replace('~<br\s*/?>~i',"\n",(string)$value)),ENT_QUOTES|ENT_HTML5,'UTF-8'));
}
function isa_kind($title,$description){
    foreach([$title,$description] as $v){
        if(preg_match('/world\s*cup|championship|competition|competencia|online comp|zawody|contest|mistrzostwa/i',$v))return 'Zawody';
        if(preg_match('/fest|festival/i',$v))return 'Festiwal';
        if(preg_match('/training|workshop|certification|safety event|course|warsztat|assessment/i',$v))return 'Warsztaty';
        if(preg_match('/assembly|meeting|tour|jam|slackbál/i',$v))return 'Meeting';
    }
    return 'Meeting';
}
function isa_parse($json){
    $rows=json_decode($json,true);
    if(!is_array($rows)||substr(ltrim($json),0,1)!=='[')throw new \Exception('Niepoprawna odpowiedź ISA.');
    $out=[];
    foreach($rows as $r){
        foreach(['id','title','start','end'] as $k)if(empty($r[$k])||!is_string($r[$k]))throw new \Exception('Niepełny wpis ISA.');
        $start=new \DateTimeImmutable($r['start']);
        $end=new \DateTimeImmutable($r['end']);
        if($end<$start || $start->format('Y-m-d')!==substr($r['start'],0,10) || $end->format('Y-m-d')!==substr($r['end'],0,10))throw new \Exception('Błąd daty ISA.');
        $timed=strlen($r['start'])>10;
        $last=$end>$start?$end->modify('-1 second'):$end;
        $title=isa_text($r['title']);
        $desc=isa_text($r['description']??'');
        $id='isa:'.$r['id'];
        $out[$id]=['isa'=>true,'id'=>$id,'title'=>$title,'kind'=>isa_kind($title,$desc),
          'city'=>'','venue'=>isa_text($r['location']??''),
          'startsAt'=>$timed?$start->format(DATE_ATOM):'','endsAt'=>$timed?$end->format(DATE_ATOM):'',
          'start'=>$start->format('Y-m-d'),'finish'=>$last->format('Y-m-d'),
          'description'=>($timed?$start->format('H:i').'–'.$end->format('H:i').' (UTC'.$start->format('P').")\n":'').$desc,
          'link'=>esc_url_raw($r['htmllink']??'',['https'])];
    }
    return $out;
}
function isa_rows(){
    $rows=get_option('slpl_isa_rows',false);
    return $rows===false?isa_parse(file_get_contents(__DIR__.'/isa-2027.json')):$rows;
}
function isa_sync($year,$month,$years=1){
    $from=sprintf('%04d-%02d-01',$year,$month?:1);
    $to=(new \DateTimeImmutable($from))->modify($month?'+1 month':'+'.$years.' years')->format('Y-m-d');
    $url='https://data.slacklineinternational.org/plugins/calendar/api/?action=events&pageid=3856&gsid=1&refresh=&nc=&start='.$from.'&end='.$to;
    $res=wp_remote_get($url,['timeout'=>45,'headers'=>['Accept'=>'application/json','Cache-Control'=>'no-cache']]);
    if(wp_remote_retrieve_response_code($res)!==200)throw new \Exception('Brak odpowiedzi ISA.');
    $incoming=isa_parse(wp_remote_retrieve_body($res));
    $overlap=static function($e)use($from,$to){return $e['start']<$to && $e['finish']>=$from;};
    $incoming=array_filter($incoming,$overlap);
    if(!add_option('slpl_isa_write',time(),'','no'))throw new \Exception('Trwa inny zapis.');
    try{
        $old=isa_rows();
        $new=$incoming+array_filter($old,static function($e)use($overlap){return !$overlap($e);});
        if($new!==$old && !update_option('slpl_isa_rows',$new,false))throw new \Exception('Błąd zapisu.');
    }finally{delete_option('slpl_isa_write');}
    return count($incoming);
}
function isa_register($cfg){
    $headers=['Authorization'=>'Bot '.$cfg['token'],'Content-Type'=>'application/json'];
    $base='https://discord.com/api/v10/';
    $args=['headers'=>$headers,'timeout'=>10,'redirection'=>0];
    $res=wp_remote_get($base.'channels/'.$cfg['channel'],$args);
    $guild=json_decode(wp_remote_retrieve_body($res),true)['guild_id']??'';
    $res=wp_remote_get($base.'oauth2/applications/@me',$args);
    $app=json_decode(wp_remote_retrieve_body($res),true)['id']??'';
    if(!ctype_digit((string)$guild)||!ctype_digit((string)$app))return false;
    $cmd=['name'=>'refresh','description'=>'Aktualizacja kalendarza ISA','options'=>[
      ['type'=>1,'name'=>'events','description'=>'Zastąp wpisy ISA w wybranym okresie','options'=>[
        ['type'=>4,'name'=>'rok','description'=>'Rok, np. 2027','required'=>true,'min_value'=>2000,'max_value'=>2099],
        ['type'=>4,'name'=>'miesiac','description'=>'1–12, pomiń dla całego roku','min_value'=>1,'max_value'=>12]
      ]]]];
    $res=wp_remote_post($base."applications/$app/guilds/$guild/commands",$args+['body'=>wp_json_encode($cmd)]);
    return in_array(wp_remote_retrieve_response_code($res),[200,201],true);
}
function isa_command($d,$cfg,$deny){
    $sub=$d['data']['options'][0]??[];
    if(empty($d['guild_id']) || !empty($d['member']['user']['bot']) || empty($d['member']['user']['id']) || ($d['data']['name']??'')!=='refresh'||($sub['name']??'')!=='events'||
       ($d['channel_id']??'')!==$cfg['channel'])return $deny;
    $opts=array_column($sub['options']??[],'value','name');
    $y=(int)($opts['rok']??0);$m=(int)($opts['miesiac']??0);
    if($y<2000||$y>2099||$m<0||$m>12)return $deny;
    $key='slpl_job_'.sanitize_key($d['id']);
    if(get_transient($key))return ['type'=>5,'data'=>['flags'=>64]];
    set_transient($key,[$y,$m,$d['application_id'],$d['token']],840);
    if(!wp_schedule_single_event(time(),'slpl_isa_refresh',[$key])){
        delete_transient($key);
        return ['type'=>4,'data'=>['flags'=>64,'content'=>'Nie udało się uruchomić zadania WordPress.']];
    }
    add_action('shutdown',static function(){spawn_cron();});
    return ['type'=>5,'data'=>['flags'=>64]];
}
add_action('slpl_isa_refresh',function($key){
    $job=get_transient($key);
    if(!$job||!delete_transient($key))return;
    [$y,$m,$app,$token]=$job;
    $period=$y.($m?sprintf('-%02d',$m):'');
    try{$n=isa_sync($y,$m);$msg="Zaktualizowano ISA za $period. Liczba wpisów — $n.";}
    catch(\Throwable $e){$msg="Aktualizacja ISA za $period nie powiodła się. Sprawdź dostęp do API i ponów próbę.";}
    wp_remote_request('https://discord.com/api/v10/webhooks/'.$app.'/'.rawurlencode($token).'/messages/@original',[
        'method'=>'PATCH','redirection'=>0,'headers'=>['Content-Type'=>'application/json'],'body'=>wp_json_encode(['content'=>$msg])]);
});

function next_monthly_isa($now){
    return $now->setTimezone(new \DateTimeZone('Europe/Warsaw'))
        ->modify('first day of next month')->setTime(3,0)->getTimestamp();
}
function schedule_monthly_isa(){
    if(!wp_next_scheduled('slpl_monthly_isa')){
        wp_schedule_single_event(next_monthly_isa(new \DateTimeImmutable()),'slpl_monthly_isa');
    }
}
add_action('init',__NAMESPACE__.'\\schedule_monthly_isa');
add_action('slpl_monthly_isa',function(){
    schedule_monthly_isa();
    $year=(int)wp_date('Y',null,new \DateTimeZone('Europe/Warsaw'));
    try{
        $n=isa_sync($year,0,2);
        $result="Pobrano $n wpisów ISA.";
    }catch(\Throwable $e){
        $result='Błąd importu ISA. Zachowano poprzednie dane. Ponów aktualizację z Discorda.';
    }
    update_option('slpl_monthly_result',wp_date('Y-m-d H:i',null,new \DateTimeZone('Europe/Warsaw')).' — '.$result,false);
});
