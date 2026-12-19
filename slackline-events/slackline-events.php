<?php
/**
 * Plugin Name: Slackline Polska – kalendarz
 * Version: 1.5.7
 * Requires PHP: 7.4
 * Requires at least: 6.2
 * License: GPL-2.0-or-later
 */
namespace SlackPL;
defined('ABSPATH') || exit;
require_once __DIR__.'/isa.php';

// Observe only the interaction route, from plugin load through PHP shutdown.
function trace_interaction(){
    $path=parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH);
    $query=$_GET['rest_route']??'';
    $pretty=is_string($path) && preg_match('~/wp-json/slpl/v1/discord/?$~D',$path);
    if(!$pretty && (!is_string($query)||rtrim($query,'/')!=='/slpl/v1/discord'))return;
    $method=$_SERVER['REQUEST_METHOD']??'';
    if(!in_array($method,['POST','GET','OPTIONS','HEAD'],true))return;
    $stage='załadowanie wtyczki';
    $start=microtime(true);
    $sig=!empty($_SERVER['HTTP_X_SIGNATURE_ED25519']);
    $ts=!empty($_SERVER['HTTP_X_SIGNATURE_TIMESTAMP']);
    $ua=$_SERVER['HTTP_USER_AGENT']??'';
    $agent=stripos($ua,'discord')!==false?'Discord':(stripos($ua,'Mozilla')!==false?'przeglądarka':($ua?'inny':'brak'));
    $line=gmdate('Y-m-d H:i:s').' UTC · '.$method.' · '.($pretty?'wp-json':'rest_route')
        .' · UA: '.$agent.' · podpis: '.($sig?'tak':'nie').' · czas: '.($ts?'tak':'nie');
    $ray=explode('-',$_SERVER['HTTP_CF_RAY']??'')[0];
    if(preg_match('/^[a-f0-9]{16,32}$/iD',$ray))$line.=' · Ray ID: '.$ray;
    add_action('rest_api_init',static function()use(&$stage){$stage='start REST API';},-100);
    add_filter('rest_pre_dispatch',static function($value)use(&$stage){$stage='obsługa REST';return $value;},-100);
    add_filter('rest_request_before_callbacks',static function($value)use(&$stage){$stage='przed funkcją trasy';return $value;},-100);
    add_action('slpl_verify_start',static function()use(&$stage){$stage='weryfikacja podpisu';});
    add_action('slpl_pong_ready',static function()use(&$stage){$stage='poprawny PING, przygotowano PONG';});
    add_action('shutdown',static function()use(&$stage,$line,$start,$method,$sig,$ts){
        $key='slpl_trace_'.($method!=='POST'?'other':($sig&&$ts?'headers':'missing'));
        $rows=get_transient($key)?:[];
        array_unshift($rows,$line.' · '.$stage.' · HTTP '.(http_response_code()?:'—').' · '.round((microtime(true)-$start)*1000).' ms');
        set_transient($key,array_slice($rows,0,4),HOUR_IN_SECONDS);
    },PHP_INT_MAX);
}
trace_interaction();

function trace_panel(){
    echo '<h3>Próby połączenia z WordPressem</h3><p>Czas UTC od załadowania wtyczki. Obecność nagłówków nie potwierdza nadawcy. Kod HTTP pochodzi z PHP.</p>';
    foreach(['headers'=>'POST z oboma nagłówkami','missing'=>'POST bez kompletu nagłówków','other'=>'Pozostałe próby'] as $group=>$label){
        echo '<strong>'.esc_html($label).'</strong><ul>';
        $rows=get_transient('slpl_trace_'.$group)?:[];
        foreach($rows as $row)echo '<li>'.esc_html($row).'</li>';
        if(!$rows)echo '<li>Brak prób.</li>';
        echo '</ul>';
    }
}

// Idempotent migration for new installations and in-place plugin updates.
function upgrade_storage(){
    $version=(int)get_option('slpl_schema_version',0);
    if($version>=1)return;
    if(get_option('slpl_isa_rows',false)===false){
        $seed=isa_rows();
        if(!add_option('slpl_isa_rows',$seed,'','no'))return;
    }
    update_option('slpl_schema_version',1,false);
}
register_activation_hook(__FILE__,__NAMESPACE__.'\\upgrade_storage');
add_action('init',__NAMESPACE__.'\\upgrade_storage',5);
add_action('init', function(){
    register_post_type('slpl_event', [
        'label'=>'Wydarzenia Slackline','public'=>false,'show_ui'=>true,
        'menu_icon'=>'dashicons-calendar-alt','supports'=>['title','editor','custom-fields'],
        'capabilities'=>['create_posts'=>'do_not_allow'],'map_meta_cap'=>true
    ]);
});
register_activation_hook(__FILE__,__NAMESPACE__.'\\schedule_monthly_isa');
register_deactivation_hook(__FILE__,static function(){wp_clear_scheduled_hook('slpl_monthly_isa');});
add_action('admin_menu',function(){
    add_options_page('Slackline','Slackline','manage_options','slpl',__NAMESPACE__.'\\settings');
});
function settings(){
    if(!current_user_can('manage_options')) return;
    $fields=['token'=>'Token bota','key'=>'Public Key aplikacji','channel'=>'ID prywatnego kanału'];
    $cfg=get_option('slpl_config',[]);
    if(isset($_POST['slpl'])){
        check_admin_referer('slpl');
        $new=[];
        foreach($fields as $k=>$label){
            $raw=$_POST['slpl'][$k]??'';
            $new[$k]=is_string($raw)?sanitize_text_field(wp_unslash($raw)):'';
        }
        if($new['token']==='') $new['token']=$cfg['token']??'';
        $errors=[];
        if(!$new['token']) $errors[]='Wpisz token bota z zakładki Bot.';
        if(!preg_match('/^[a-f0-9]{64}$/iD',$new['key'])) $errors[]='Public Key musi mieć dokładnie 64 znaki (0–9, a–f). Otrzymano '.strlen($new['key']).'. Skopiuj go z General Information.';
        if(!preg_match('/^\d{16,20}$/D',$new['channel'])) $errors[]='ID kanału musi zawierać 16–20 cyfr. Użyj Copy Channel ID.';
        if(!$errors){
            update_option('slpl_config',$new,false);
            $cfg=get_option('slpl_config',[]);
            if($cfg!==$new)$errors[]='WordPress nie potwierdził zapisu w bazie. Sprawdź uprawnienia bazy i pamięć podręczną.';
        }
        if($errors){
            echo '<div class="notice notice-error"><p><b>Nie zapisano ustawień.</b> '.esc_html(implode(' ',$errors)).' Token trzeba wpisać ponownie, jeśli był nowy.</p></div>';
        }else{
            echo '<div class="notice notice-success"><p>Ustawienia zapisane. Odczyt konfiguracji potwierdzony.</p></div>';
            if(isset($_POST['isa_register']))echo isa_register($cfg)?'<p>Zarejestrowano /refresh events.</p>':'<p>Rejestracja polecenia nie powiodła się. Sprawdź kanał i token.</p>';
        }
    }
    $shown=$cfg;
    if(!empty($errors)){
        foreach(['key','channel'] as $k)if($new[$k]!=='')$shown[$k]=$new[$k];
    }
    echo '<div class="wrap"><h1>Slackline Polska · 1.5.7</h1>';
    echo '<p>Shortcode <code>[slackline_calendar]</code></p><p>Interactions Endpoint URL <code>'.esc_html(rest_url('slpl/v1/discord')).'</code></p>';
    $next=wp_next_scheduled('slpl_monthly_isa');
    echo '<h2>Diagnostyka Discorda</h2>';
    echo '<p>Weryfikacja podpisów — '.(function_exists('sodium_crypto_sign_verify_detached')?'dostępna':'niedostępna').'.</p>';
    $pk=$cfg['key']??'';
    $pk_status=preg_match('/^[a-f0-9]{64}$/iD',$pk)?'zapisany ('.substr($pk,0,6).'…'.substr($pk,-6).')':'brak prawidłowego klucza';
    echo '<p>Public Key w WordPressie — '.esc_html($pk_status).'</p>';
    echo '<p>Token bota — '.(empty($cfg['token'])?'brak':'zapisany').'. ID kanału — '.(empty($cfg['channel'])?'brak':'zapisane').'.</p>';
    foreach(['ping'=>'Ostatni poprawny PING','failure'=>'Ostatnia odmowa weryfikacji'] as $name=>$label){
        $result=get_transient('slpl_diag_'.$name);
        echo '<p>'.esc_html($label.' — '.($result?:'brak w ostatniej godzinie')).'</p>';
    }
    echo '<p>Po zapisaniu adresu w Discordzie odśwież tę stronę. Porównaj godziny prób. Discord może też testować błędne podpisy.</p>';
    outbound_panel($cfg);
    trace_panel();
    echo '<h2>Automatyczna synchronizacja ISA</h2><p>Pierwszego dnia miesiąca o 03:00 czasu polskiego. Zakres obejmuje bieżący i następny rok.</p>';
    echo '<p>Następny termin — '.esc_html($next?wp_date('Y-m-d H:i',$next,new \DateTimeZone('Europe/Warsaw')):'Brak zaplanowanego zadania').'</p>';
    echo '<p>Ostatni automatyczny import — '.esc_html(get_option('slpl_monthly_result','Oczekuje na pierwsze uruchomienie')).'</p>';
    echo '<form method="post">';
    wp_nonce_field('slpl');
    foreach($fields as $k=>$label){
        $secret=$k==='token';
        echo '<p><label>'.esc_html($label).'<br><input class="regular-text" autocomplete="off" type="'.($secret?'password':'text').'" name="slpl['.$k.']" value="'.esc_attr($secret?'':($shown[$k]??'')).'"></label></p>';
        if($secret && !empty($cfg[$k])) echo 'Token zapisany. Pozostaw puste, aby go zachować.';
    }
    echo '<p><strong>Każdy z dostępem do tego kanału może zatwierdzać i odrzucać wydarzenia oraz serie.</strong> Użyj prywatnego kanału. Każda osoba na kanale z uprawnieniem do komend aplikacji może też wykonać /refresh events.</p>';
    submit_button();
    submit_button('Zapisz i zarejestruj /refresh events','secondary','isa_register');
    echo '</form></div>';
}
add_shortcode('slackline_calendar',function(){
    $base=plugin_dir_url(__FILE__);
    wp_enqueue_style('slpl',$base.'style.css',[],'1.5.7');
    wp_enqueue_script('slpl-fc',$base.'calendar.js',[],'6.1.19',true);
    wp_enqueue_script('slpl-pl',$base.'pl.js',['slpl-fc'],'6.1.19',true);
    wp_enqueue_script('slpl',$base.'app.js',['slpl-pl'],'1.5.7',true);
    return '<div class="slpl" data-ics="'.esc_url(home_url('/')).'" data-url="'.esc_url(rest_url('slpl/v1/events')).'" data-today="'.wp_date('Y-m-d',null,new \DateTimeZone('Europe/Warsaw')).'"></div>';
});
add_action('rest_api_init',function(){
    foreach(['events'=>['GET'=>'feed','POST'=>'submit'],'discord'=>['POST'=>'discord']] as $path=>$handlers){
        foreach($handlers as $method=>$fn) register_rest_route('slpl/v1','/'.$path,[
            'methods'=>$method,'callback'=>__NAMESPACE__.'\\'.$fn,'permission_callback'=>'__return_true'
        ]);
    }
});
function feed(){
    $out=[];
    foreach(get_posts(['post_type'=>'slpl_event','post_status'=>'publish','numberposts'=>-1,'has_password'=>false]) as $p){
        $out[]=['id'=>'local:'.$p->ID,'isa'=>false,'title'=>$p->post_title,'description'=>$p->post_content]+array_map(function($k)use($p){
            return get_post_meta($p->ID,$k,true);
        },array_combine($keys=['city','venue','start','finish','link','kind','repeat','begin','until'],$keys));
    }
    return new \WP_REST_Response(array_merge($out,array_values(isa_rows())),200,['Cache-Control'=>'no-store']);
}
function error($msg,$status=400){return new \WP_Error('slpl',$msg,['status'=>$status]);}
function submit($r){
    $data=$r->get_json_params();
    if(!$r->is_json_content_type() || !is_array($data) || !empty($data['website'])) return error('Nieprawidłowe zgłoszenie.');
    foreach(['title'=>90,'city'=>60,'venue'=>200,'start'=>10,'finish'=>10,'description'=>600,'link'=>250,'kind'=>12,'repeat'=>8,'begin'=>5,'until'=>5] as $k=>$len){
        $v=$data[$k]??'';
        if(!is_string($v) || !preg_match('/^.{0,'.$len.'}$/usD',$v)) return error('Sprawdź długość pól.');
        $e[$k]=$k==='description'?sanitize_textarea_field($v):sanitize_text_field($v);
    }
    if(!$e['title'] || !$e['city']) return error('Podaj nazwę i miejscowość.');
    foreach(['start','finish'] as $k){
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$e[$k]);
        if(!$date || $date->format('Y-m-d')!==$e[$k]) return error('Sprawdź daty.');
    }
    if($e['finish']<$e['start'] || $e['finish']<wp_date('Y-m-d',null,new \DateTimeZone('Europe/Warsaw'))) return error('Sprawdź datę zakończenia.');
    if(!in_array($e['kind'],['Zawody','Festiwal','Meeting','Warsztaty'],true)) return error('Wybierz kategorię.');
    if($e['repeat']!==''){
        if(!in_array($e['repeat'],['day','week','month'],true)) return error('Wybierz częstotliwość.');
        if($date->diff(new \DateTimeImmutable($e['start']))->days>365) return error('Seria może obejmować najwyżej 366 dni.');
    }
    if($e['repeat'] || $e['begin']!=='' || $e['until']!==''){
        foreach(['begin','until'] as $k)
            if(!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$e[$k])) return error('Podaj obie godziny.');
        if(($e['repeat'] || $e['start']===$e['finish']) && $e['until']<=$e['begin']) return error('Godzina końcowa musi być późniejsza.');
        $tz=new \DateTimeZone('Europe/Warsaw');
        foreach(['begin'=>$e['start'],'until'=>$e['repeat']?$e['start']:$e['finish']] as $key=>$day){
            $local=$day.' '.$e[$key];
            if((new \DateTimeImmutable($local,$tz))->format('Y-m-d H:i')!==$local) return error('Ta godzina nie istnieje w dniu zmiany czasu.');
        }
    }
    if($e['link']!=='' && !preg_match('~^https?://~i',$e['link'])) $e['link']='https://'.$e['link'];
    $e['link']=preg_replace('~^https?://~i','https://',$e['link']);
    if($e['link'] && (!filter_var($e['link'],FILTER_VALIDATE_URL) || !strpos((string)parse_url($e['link'],PHP_URL_HOST),'.') || parse_url($e['link'],PHP_URL_USER)!==null)) return error('Podaj poprawny link HTTPS.');
    $key='slpl_'.wp_hash($_SERVER['REMOTE_ADDR']??'');
    $count=(int)get_transient($key);
    if($count>=5) return error('Limit zgłoszeń. Spróbuj za 10 minut.',429);
    set_transient($key,$count+1,600);
    $id=wp_insert_post(wp_slash(['post_type'=>'slpl_event','post_status'=>'pending','post_title'=>$e['title'],'post_content'=>$e['description'],'meta_input'=>array_diff_key($e,['title'=>1,'description'=>1])]),true);
    if(is_wp_error($id)) return error('Zapis nie powiódł się.',500);
    if(!notify($id,$e)) update_post_meta($id,'_slpl_failed',1);
    return ['ok'=>true];
}
add_action('admin_notices',function(){
    if(current_user_can('manage_options') && get_posts(['post_type'=>'slpl_event','post_status'=>'pending','meta_key'=>'_slpl_failed','meta_value'=>'1','numberposts'=>1]))
        echo '<div class="notice notice-warning"><p>Slackline — sprawdź konfigurację Discorda. <a href="'.esc_url(admin_url('edit.php?post_type=slpl_event&post_status=pending')).'">Zgłoszenia bez potwierdzenia dostarczenia</a></p></div>';
});
function outbound_result($res,$expected=''){
    if(is_wp_error($res)){
        preg_match('/cURL error (\d+)/i',$res->get_error_message(),$m);
        return 'Błąd połączenia: '.sanitize_key($res->get_error_code()).(isset($m[1])?' · cURL '.$m[1]:'');
    }
    $http=(int)wp_remote_retrieve_response_code($res);
    $data=json_decode(wp_remote_retrieve_body($res),true);
    if($http===200){
        if(empty($data['id']) || ($expected!=='' && $expected!==$data['id']))return 'HTTP 200 · nieoczekiwana odpowiedź';
        return 'OK · HTTP 200';
    }
    $code=(int)($data['code']??0);
    $reason=[10003=>'Nieznany kanał. Sprawdź ID.',50001=>'Bot nie ma dostępu do kanału.',50013=>'Brak uprawnień do tej operacji.',50035=>'Nieprawidłowy format danych.'];
    $status=[401=>'Sprawdź token bota.',403=>'Odmowa dostępu.',404=>'Nie znaleziono zasobu.',429=>'Limit zapytań. Spróbuj później.'];
    return 'HTTP '.$http.($code?' · Discord '.$code:'').' · '.($reason[$code]??$status[$http]??'Brak potwierdzenia.');
}
function interaction_report($app,$cfg){
    $remote=$app['verify_key']??'';
    $key=!is_string($remote)||!preg_match('/^[a-f0-9]{64}$/iD',$remote)?'brak danych':
        (strtolower($remote)===strtolower($cfg['key']??'')?'zgodny':'niezgodny');
    $url=$app['interactions_endpoint_url']??null;
    if(!array_key_exists('interactions_endpoint_url',$app))$status='API nie zwróciło pola. Sprawdź w Developer Portal.';
    elseif($url===null||$url==='')$status='brak zapisanego adresu';
    elseif($url===rest_url('slpl/v1/discord'))$status='zgodny z adresem WordPressa';
    else $status='zapisany adres różni się od zalecanego. Porównaj w Developer Portal.';
    return ['Aplikacja — '.($app['name']??'').' (ID '.($app['id']??'').')',
        'Public Key — '.$key,'Interactions Endpoint URL — '.$status];
}
function outbound_panel($cfg){
    echo '<h3>WordPress → Discord</h3><form method="post">';
    wp_nonce_field('slpl_probe');
    echo '<button class="button" name="slpl_probe" value="1">Sprawdź połączenie z Discordem</button></form>';
    echo '<p>Test używa zapisanych ustawień. Nie publikuje wiadomości ani nie sprawdza uprawnienia do wysyłania.</p>';
    if(isset($_POST['slpl_probe'])){
        check_admin_referer('slpl_probe');
        if(empty($cfg['token']) || !preg_match('/^\d{16,20}$/D',$cfg['channel']??'')){
            echo '<p>Brak tokena lub nieprawidłowe ID kanału.</p>';
        }else{
            foreach(['Token bota'=>'users/@me','Konfiguracja aplikacji'=>'applications/@me','Dostęp do kanału'=>'channels/'.$cfg['channel']] as $label=>$path){
                $res=wp_remote_get('https://discord.com/api/v10/'.$path,[
                    'timeout'=>6,'redirection'=>0,'headers'=>['Authorization'=>'Bot '.$cfg['token']]
                ]);
                $result=outbound_result($res,strpos($path,'channels/')===0?$cfg['channel']:'');
                echo '<p>'.esc_html($label.' — '.$result).'</p>';
                if($path==='applications/@me' && $result==='OK · HTTP 200'){
                    foreach(interaction_report(json_decode(wp_remote_retrieve_body($res),true),$cfg) as $line)
                        echo '<p>'.esc_html($line).'</p>';
                }
                if($result!=='OK · HTTP 200' && $path==='users/@me')break;
            }
        }
    }
    echo '<p>Ostatnia wysyłka — '.esc_html(get_transient('slpl_diag_send')?:'brak wyniku z ostatniej godziny').'</p>';
}

function notify($id,$e){
    $cfg=get_option('slpl_config');
    if(empty($cfg['token'])){discord_diag('send','Brak tokena.');return false;}
    $body=['content'=>"Nowe zgłoszenie #$id\n".card($e),'allowed_mentions'=>['parse'=>[]],'flags'=>4,
        'components'=>[['type'=>1,'components'=>[
            ['type'=>2,'style'=>3,'label'=>$e['repeat']?'Zatwierdź serię':'Zatwierdź','custom_id'=>"slpl_yes_$id"],
            ['type'=>2,'style'=>4,'label'=>$e['repeat']?'Odrzuć serię':'Odrzuć','custom_id'=>"slpl_no_$id"]
        ]]]];
    $res=wp_remote_post('https://discord.com/api/v10/channels/'.$cfg['channel'].'/messages',[
        'timeout'=>6,'redirection'=>0,'headers'=>['Authorization'=>'Bot '.$cfg['token'],'Content-Type'=>'application/json'],
        'body'=>wp_json_encode($body)
    ]);
    $result=outbound_result($res);
    discord_diag('send','#'.$id.' · '.$result);
    return $result==='OK · HTTP 200';
}
function card($e){
    $rule=['day'=>'codziennie','week'=>'co tydzień','month'=>'co miesiąc'][$e['repeat']]??'';
    $info=$e['kind'].($rule?' · Cała seria · '.$rule.' · '.$e['begin'].'–'.$e['until'].' (Polska)':'');
    $dates=$e['start'].' – '.$e['finish'];
    if(!$rule && !empty($e['begin'])) $dates=$e['start'].' '.$e['begin'].' – '.$e['finish'].' '.$e['until'].' (Polska)';
    $txt=implode("\n",[$e['title'],$info,$e['venue'],$dates,$e['description'],$e['link']]);
    return "```\n".str_replace('`','ʼ',$txt)."\n```";
}
function discord_diag($name,$reason){
    $key='slpl_diag_'.$name;
    $now=wp_date('Y-m-d H:i:s',null,new \DateTimeZone('Europe/Warsaw'));
    $line=$now.' (Polska) — '.$reason;
    if(get_transient($key)!==$line)set_transient($key,$line,3600);
}
function discord($r){
    do_action('slpl_verify_start');
    $cfg=get_option('slpl_config');
    $sig=$r->get_header('x-signature-ed25519');
    $ts=$r->get_header('x-signature-timestamp');
    $reason='';
    if(!preg_match('/^[a-f0-9]{64}$/iD',$cfg['key']??''))$reason='Brak prawidłowego Public Key w ustawieniach.';
    elseif(!function_exists('sodium_crypto_sign_verify_detached'))$reason='Funkcja Sodium niedostępna.';
    elseif(!$sig || !$ts)$reason='Brakuje nagłówków podpisu lub czasu.';
    elseif(!preg_match('/^[0-9a-f]{128}$/iD',$sig) || !preg_match('/^[0-9]{1,12}$/D',$ts))$reason='Nieprawidłowy format nagłówków podpisu lub czasu.';
    elseif(abs(time()-(int)$ts)>300)$reason='Czas żądania różni się od czasu serwera o ponad 5 minut.';
    elseif(!sodium_crypto_sign_verify_detached(hex2bin($sig),$ts.$r->get_body(),hex2bin($cfg['key'])))$reason='Podpis nie pasuje. Sprawdź Public Key aplikacji i zachowanie treści żądania przez serwer.';
    if($reason){
        discord_diag('failure',$reason);
        return error('Invalid signature',401);
    }
    $d=$r->get_json_params();
    if(($d['type']??0)===1){
        do_action('slpl_pong_ready');
        discord_diag('ping','Podpis poprawny. Wtyczka przygotowała PONG.');
        return new \WP_REST_Response(['type'=>1],200,['Cache-Control'=>'no-store']);
    }
    $deny=['type'=>4,'data'=>['flags'=>64,'content'=>'Brak uprawnień lub zgłoszenie już rozpatrzone.']];
    if(($d['type']??0)===2)return isa_command($d,$cfg,$deny);
    if(($d['type']??0)!==3 || ($d['channel_id']??'')!==$cfg['channel'] ||
       empty($d['guild_id']) || empty($d['member']['user']['id']) || !empty($d['member']['user']['bot']) ||
       !preg_match('/^slpl_(yes|no)_(\d+)$/D',$d['data']['custom_id']??'',$m)) return $deny;
    $id=(int)$m[2];
    $lock='slpl_lock_'.$id;
    if(!add_option($lock,time(),'','no')) return $deny;
    try{
        $p=get_post($id);
        if(!$p || $p->post_type!=='slpl_event' || $p->post_status!=='pending') return $deny;
        $yes=$m[1]==='yes';
        $ok=$yes?wp_publish_post($id):wp_trash_post($id);
        if($yes?get_post_status($id)!=='publish':!$ok)
            return ['type'=>4,'data'=>['flags'=>64,'content'=>'Nie udało się zapisać decyzji. Sprawdź WordPress.']];
        return ['type'=>7,'data'=>['components'=>[],'allowed_mentions'=>['parse'=>[]],
            'content'=>($yes?'✅ Zatwierdzono':'❌ Odrzucono')." #$id — ".$p->post_title]];
    }finally{delete_option($lock);}
}

// Serve only a published occurrence, without a download directive or a JSON envelope.
add_action('template_redirect',function(){
    if(!isset($_GET['slpl_ics'])) return;
    nocache_headers();
    $day=$_GET['slpl_day']??'';
    $event=null;
    foreach(feed()->get_data() as $row){
        if($row['id']===$_GET['slpl_ics']){$event=$row;break;}
    }
    if(!$event || !is_string($day) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D',$day)
        || $day<$event['start'] || $day>$event['finish'] || gmdate('Y-m-d',strtotime($day))!==$day){
        status_header(404);exit;
    }
    $e=$event;
    $repeat=$e['repeat']??'';
    $diff=(strtotime($day)-strtotime($e['start']))/86400;
    if((!$repeat && $diff!=0) || ($repeat==='week' && $diff%7) ||
        ($repeat==='month' && substr($day,8)!==substr($e['start'],8))){
        status_header(404);exit;
    }
    $a=$b=null;
    if(!empty($e['begin']) && !empty($e['until'])){
        $tz=new \DateTimeZone('Europe/Warsaw');
        $a=new \DateTimeImmutable("$day ".$e['begin'],$tz);
        $b=new \DateTimeImmutable(($repeat?$day:$e['finish']).' '.$e['until'],$tz);
    }elseif($e['isa']){
        if(!empty($e['startsAt']) && !empty($e['endsAt'])){
            $a=new \DateTimeImmutable($e['startsAt']);
            $b=new \DateTimeImmutable($e['endsAt']);
        }elseif(preg_match('/^(\d\d:\d\d)–(\d\d:\d\d) \(UTC([+-]\d\d:\d\d)\)/',$e['description'],$m)){
            $a=new \DateTimeImmutable("$day $m[1]$m[3]");
            $b=new \DateTimeImmutable($e['finish']." $m[2]$m[3]");
            if($b<=$a)$b=$b->modify('+1 day');
        }
    }
    $fmt='Ymd\THis\Z';
    $esc=static function($s){
        return strtr($s,["\\"=>"\\\\","\r\n"=>"\\n","\r"=>"\\n","\n"=>"\\n",","=>"\\,",";"=>"\\;"]);
    };
    $place=$e['venue']??($e['isa'] && $e['city']!=='Lokalizacja niepodana'?$e['city']:'');
    $description=implode("\n\n",array_filter([$e['description'],$e['link']??'']));
    $lines=['BEGIN:VCALENDAR','VERSION:2.0','PRODID:-//Slackline Polska//Events//PL','CALSCALE:GREGORIAN','BEGIN:VEVENT',
        'UID:'.rawurlencode($e['id']).'-'.$day.'@slackline.org.pl','DTSTAMP:'.gmdate($fmt),
        $b>$a?'DTSTART:'.gmdate($fmt,$a->getTimestamp()):'DTSTART;VALUE=DATE:'.str_replace('-','',$day),
        $b>$a?'DTEND:'.gmdate($fmt,$b->getTimestamp()):'DTEND;VALUE=DATE:'.gmdate('Ymd',strtotime($e['finish'].' +1 day')),
        'SUMMARY:'.$esc($e['title'])];
    if($place!=='')$lines[]='LOCATION:'.$esc($place);
    if($description!=='')$lines[]='DESCRIPTION:'.$esc($description);
    header('Content-Type: text/calendar; charset=utf-8');
    header('Content-Disposition: inline; filename="slackline-'.$day.'.ics"');
    foreach(array_merge($lines,['END:VEVENT','END:VCALENDAR']) as $line){
        $size=0;
        foreach(preg_split('//u',$line,-1,PREG_SPLIT_NO_EMPTY) as $ch){
            if($size+strlen($ch)>75){echo "\r\n ";$size=1;}
            echo $ch;$size+=strlen($ch);
        }
        echo "\r\n";
    }
    exit;
},0);
