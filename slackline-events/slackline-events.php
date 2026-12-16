<?php
/**
 * Plugin Name: Slackline Polska – kalendarz
 * Version: 1.4.2
 * Requires PHP: 7.4
 * Requires at least: 6.2
 * License: GPL-2.0-or-later
 */
namespace SlackPL;
defined('ABSPATH') || exit;
require_once __DIR__.'/isa.php';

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
    echo '<div class="wrap"><h1>Slackline Polska · 1.4.2</h1>';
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
    wp_enqueue_style('slpl',$base.'style.css',[],'1.4.2');
    wp_enqueue_script('slpl-fc',$base.'calendar.js',[],'6.1.19',true);
    wp_enqueue_script('slpl-pl',$base.'pl.js',['slpl-fc'],'6.1.19',true);
    wp_enqueue_script('slpl',$base.'app.js',['slpl-pl'],'1.4.2',true);
    return '<div class="slpl" data-url="'.esc_url(rest_url('slpl/v1/events')).'" data-today="'.wp_date('Y-m-d',null,new \DateTimeZone('Europe/Warsaw')).'"></div>';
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
        },array_combine($keys=['city','start','finish','link','kind','repeat','begin','until'],$keys));
    }
    return new \WP_REST_Response(array_merge($out,array_values(isa_rows())),200,['Cache-Control'=>'no-store']);
}
function error($msg,$status=400){return new \WP_Error('slpl',$msg,['status'=>$status]);}
function submit($r){
    $data=$r->get_json_params();
    if(!$r->is_json_content_type() || !is_array($data) || !empty($data['website'])) return error('Nieprawidłowe zgłoszenie.');
    foreach(['title'=>90,'city'=>60,'start'=>10,'finish'=>10,'description'=>600,'link'=>250,'kind'=>12,'repeat'=>8,'begin'=>5,'until'=>5] as $k=>$len){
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
        foreach(['begin','until'] as $k)
            if(!preg_match('/^(?:[01]\\d|2[0-3]):[0-5]\\d$/D',$e[$k])) return error('Podaj godziny.');
        if($e['until']<=$e['begin']) return error('Godzina końcowa musi być późniejsza.');
        if($date->diff(new \DateTimeImmutable($e['start']))->days>365) return error('Seria może obejmować najwyżej 366 dni.');
    }else $e['begin']=$e['until']='';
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
function notify($id,$e){
    $cfg=get_option('slpl_config');
    if(empty($cfg['token'])) return false;
    $body=['content'=>"Nowe zgłoszenie #$id\n".card($e),'allowed_mentions'=>['parse'=>[]],'flags'=>4,
        'components'=>[['type'=>1,'components'=>[
            ['type'=>2,'style'=>3,'label'=>$e['repeat']?'Zatwierdź serię':'Zatwierdź','custom_id'=>"slpl_yes_$id"],
            ['type'=>2,'style'=>4,'label'=>$e['repeat']?'Odrzuć serię':'Odrzuć','custom_id'=>"slpl_no_$id"]
        ]]]];
    $res=wp_remote_post('https://discord.com/api/v10/channels/'.$cfg['channel'].'/messages',[
        'timeout'=>6,'redirection'=>0,'headers'=>['Authorization'=>'Bot '.$cfg['token'],'Content-Type'=>'application/json'],
        'body'=>wp_json_encode($body)
    ]);
    return wp_remote_retrieve_response_code($res)===200;
}
function card($e){
    $rule=['day'=>'codziennie','week'=>'co tydzień','month'=>'co miesiąc'][$e['repeat']]??'';
    $info=$e['kind'].($rule?' · Cała seria · '.$rule.' · '.$e['begin'].'–'.$e['until'].' (Polska)':'');
    $txt=implode("\n",[$e['title'],$info,$e['city'].' · '.$e['start'].' – '.$e['finish'],$e['description'],$e['link']]);
    return "```\n".str_replace('`','ʼ',$txt)."\n```";
}
function discord_diag($name,$reason){
    $key='slpl_diag_'.$name;
    $now=wp_date('Y-m-d H:i:s',null,new \DateTimeZone('Europe/Warsaw'));
    $line=$now.' (Polska) — '.$reason;
    if(get_transient($key)!==$line)set_transient($key,$line,3600);
}
function discord($r){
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
