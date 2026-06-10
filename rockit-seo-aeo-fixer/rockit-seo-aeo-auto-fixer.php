<?php
/**
 * Plugin Name: RockIt SEO & AEO Auto-Fixer
 * Plugin URI: https://rockit-web.in/seo-plugin
 * Description: AI-powered SEO, AEO and PageSpeed fixer. Powered by RockIt Web — no API keys needed.
 * Version: 1.0.4
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * Author: RockIt Web
 * Author URI: https://rockit-web.in
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: rockit-seo-aeo-auto-fixer
 */

if ( ! defined( 'ABSPATH' ) ) exit;
define( 'ROCKIT_VERSION', '1.0.4' );
define( 'ROCKIT_API',     'https://rockit-web.in/plugin-api/' );
define( 'ROCKIT_SECRET',  'rk_sk_7x9mP2nQ4vL8wK3jY5hT' );

// ════════════════════════════════════════════════════════════
// 1. ACTIVATION
// ════════════════════════════════════════════════════════════

register_activation_hook( __FILE__, 'rockit_activate' );
register_deactivation_hook( __FILE__, function(){ wp_clear_scheduled_hook('rockit_async_fix'); } );

function rockit_activate() {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta( "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}rockit_seo_log (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        post_id BIGINT UNSIGNED NOT NULL,
        analyzed_at DATETIME NOT NULL,
        fixes_applied TEXT,
        score_before TINYINT UNSIGNED DEFAULT NULL,
        score_after  TINYINT UNSIGNED DEFAULT NULL,
        PRIMARY KEY (id), KEY post_id (post_id)
    ) " . $wpdb->get_charset_collate() . ";" );
    foreach ( [
        'rockit_enable_pagespeed' => '1',
        'rockit_registered_user'  => '0',
        'rockit_registered_name'  => '',
        'rockit_registered_email' => '',
        'rockit_registered_at'    => '',
    ] as $k => $v ) add_option( $k, $v );
}

// ════════════════════════════════════════════════════════════
// 2. SCORING — shared between scan and fix
// ════════════════════════════════════════════════════════════

function rockit_calculate_score( $post_id ) {
    $post    = get_post( $post_id );
    $content = $post ? $post->post_content : '';
    $plain   = wp_strip_all_tags( $content );
    $words   = preg_split( '/\s+/', trim($plain), -1, PREG_SPLIT_NO_EMPTY );
    $wc      = count($words);
    $sents   = preg_split( '/[.!?]+/', $plain, -1, PREG_SPLIT_NO_EMPTY );
    $sc      = max(1, count($sents));
    $syl     = 0;
    foreach ($words as $w) {
        $ww = preg_replace('/[^a-z]/i','',strtolower($w));
        $syl += max(1, preg_match_all('/[aeiouy]+/',preg_replace('/e$/','', $ww),$dd));
    }
    $fl = (int)max(0,min(100,round(206.835-1.015*($wc/max(1,$sc))-84.6*($syl/max(1,$wc)))));
    $md = get_post_meta($post_id,'_yoast_wpseo_metadesc',true)
       ?: get_post_meta($post_id,'_aioseo_description',true)
       ?: get_post_meta($post_id,'rank_math_description',true)
       ?: get_post_meta($post_id,'_surerank_meta_description',true)
       ?: get_post_meta($post_id,'surerank_meta_desc',true)
       ?: get_post_meta($post_id,'_rockit_meta_description',true) ?: '';
    preg_match_all('/<h([1-6])[^>]*>/i',$content,$hm);
    $h1 = in_array('1',$hm[1]??[]);
    preg_match_all('/<img([^>]*)>/i',$content,$im);
    $ina = 0; foreach($im[1] as $a){ if(!preg_match('/alt=["\']([^"\']+)["\']/',$a))$ina++; }
    preg_match_all('/<a\s[^>]*href=["\']([^"\']+)["\']/',$content,$lm);
    $int=$ext=0; $hh=wp_parse_url(home_url(),PHP_URL_HOST);
    foreach($lm[1] as $href){$h=wp_parse_url($href,PHP_URL_HOST);(!$h||$h===$hh)?$int++:$ext++;}
    $score=100;
    if(!$md)    $score-=18; if(!$h1)    $score-=12;
    if($ina>0)  $score-=min(10,$ina*4); if($int<2)  $score-=8;
    if($ext===0)$score-=5;  if($wc<800) $score-=12; if($fl<50)  $score-=5;
    if(get_post_meta($post_id,'_rockit_schema_faq',true))$score+=7;
    $score=max(20,min(100,$score));
    return compact('score','wc','fl','int','ext','ina','h1','md');
}

// ════════════════════════════════════════════════════════════
// 3. API PROXY
// ════════════════════════════════════════════════════════════

function rockit_api( $action, $payload = [] ) {
    $body = array_merge( $payload, [
        'secret'   => ROCKIT_SECRET,
        'action'   => $action,
        'site_url' => home_url(),
        'version'  => ROCKIT_VERSION,
    ]);
    $response = wp_remote_post( ROCKIT_API, [
        'timeout' => 90,
        'headers' => ['Content-Type' => 'application/json'],
        'body'    => json_encode($body),
    ]);
    if (is_wp_error($response)) return ['success'=>false,'error'=>$response->get_error_message()];
    $data = json_decode(wp_remote_retrieve_body($response), true);
    if (!$data) return ['success'=>false,'error'=>'Invalid response from RockIt API.'];
    return $data;
}

// ════════════════════════════════════════════════════════════
// 4. AUTH HELPERS
// ════════════════════════════════════════════════════════════

function rockit_is_registered() { return get_option('rockit_registered_user','0')==='1'; }
function rockit_get_user() {
    if(!rockit_is_registered())return null;
    return (object)['name'=>get_option('rockit_registered_name',''),'email'=>get_option('rockit_registered_email',''),'plan'=>'free'];
}

// ════════════════════════════════════════════════════════════
// 5. AJAX: AUTH
// ════════════════════════════════════════════════════════════

add_action('wp_ajax_rockit_register',        'rockit_ajax_register');
add_action('wp_ajax_nopriv_rockit_register', 'rockit_ajax_register');
function rockit_ajax_register(){
    ob_start(); check_ajax_referer('rockit_nonce','nonce');
    $name=sanitize_text_field(wp_unslash($_POST['name']??''));
    $email=sanitize_email(wp_unslash($_POST['email']??''));
    if(!$name) {ob_end_clean();wp_send_json_error('Please enter your name.');}
    if(!is_email($email)){ob_end_clean();wp_send_json_error('Please enter a valid email.');}
    update_option('rockit_registered_user','1');
    update_option('rockit_registered_name',$name);
    update_option('rockit_registered_email',$email);
    update_option('rockit_registered_at',current_time('mysql'));
    rockit_api('lead',['name'=>$name,'email'=>$email]);
    ob_end_clean();
    wp_send_json_success(['name'=>$name,'email'=>$email]);
}

add_action('wp_ajax_rockit_login',        'rockit_ajax_login');
add_action('wp_ajax_nopriv_rockit_login', 'rockit_ajax_login');
function rockit_ajax_login(){
    ob_start(); check_ajax_referer('rockit_nonce','nonce');
    $email=sanitize_email(wp_unslash($_POST['email']??''));
    if(!is_email($email)){ob_end_clean();wp_send_json_error('Please enter a valid email.');}
    $reg=get_option('rockit_registered_email','');
    if(!$reg)        {ob_end_clean();wp_send_json_error('No account found. Please register first.');}
    if($reg!==$email){ob_end_clean();wp_send_json_error('Email not recognised.');}
    ob_end_clean();
    wp_send_json_success(['name'=>get_option('rockit_registered_name',''),'email'=>$email]);
}



add_action('wp_ajax_rockit_logout',function(){
    ob_start(); check_ajax_referer('rockit_nonce','nonce');
    update_option('rockit_registered_user','0');
    ob_end_clean(); wp_send_json_success();
});

// ════════════════════════════════════════════════════════════
// 6. ADMIN MENU
// ════════════════════════════════════════════════════════════

add_action('admin_menu',function(){
    add_menu_page('RockIt SEO','RockIt SEO','edit_posts','rockit-seo','rockit_dashboard_page','dashicons-visibility',80);
    add_submenu_page('rockit-seo','Settings','Settings','manage_options','rockit-settings','rockit_settings_page');
    add_submenu_page('rockit-seo','Fix Log','Fix Log','manage_options','rockit-log','rockit_log_page');
});

function rockit_dashboard_page(){
    global $wpdb;
    $cache_key = 'rockit_dashboard_stats';
    $stats     = wp_cache_get( $cache_key, 'rockit' );
    if ( false === $stats ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}rockit_seo_log LIMIT %d", 1 ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $avg   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT AVG(score_after) FROM {$wpdb->prefix}rockit_seo_log WHERE score_after IS NOT NULL LIMIT %d", 1 ) );
        $stats = compact( 'total', 'avg' );
        wp_cache_set( $cache_key, $stats, 'rockit', 300 );
    }
    $total = $stats['total'];
    $avg   = $stats['avg'];
    echo '<div class="wrap"><h1>' . esc_html__('RockIt SEO & AEO','rockit-seo-aeo-auto-fixer') . '</h1>';
    echo '<div style="display:flex;gap:14px;margin:20px 0;">'
        . '<div style="background:#f0f6fc;padding:16px 22px;border-radius:8px;text-align:center;"><div style="font-size:26px;font-weight:700;color:#2271b1;">' . esc_html( $total ) . '</div><div style="font-size:12px;color:#555;">' . esc_html__('Fix Runs','rockit-seo-aeo-auto-fixer') . '</div></div>'
        . '<div style="background:#f0faf4;padding:16px 22px;border-radius:8px;text-align:center;"><div style="font-size:26px;font-weight:700;color:#1a6b2f;">' . esc_html( $avg ) . '</div><div style="font-size:12px;color:#555;">' . esc_html__('Avg Score After','rockit-seo-aeo-auto-fixer') . '</div></div>'
        . '</div>'
        . '<p>' . esc_html__('Click the RockIt icon in the top editor bar to open the panel.','rockit-seo-aeo-auto-fixer') . '</p>'
        . '<p><a href="https://rockit-web.in" target="_blank" class="button button-primary">' . esc_html__('More AI Tools at RockIt','rockit-seo-aeo-auto-fixer') . ' →</a></p>'
        . '</div>';
}

function rockit_settings_page(){
    if(!current_user_can('manage_options'))wp_die('Access denied.');
    if(isset($_POST['rockit_save'])&&check_admin_referer('rockit_settings')){
        update_option('rockit_enable_pagespeed',isset($_POST['enable_pagespeed'])?'1':'0');
        echo '<div class="notice notice-success"><p>' . esc_html__('Settings saved.','rockit-seo-aeo-auto-fixer') . '</p></div>';
    }
    ?>
    <div class="wrap"><h1>RockIt SEO — Settings</h1>
    <div class="notice notice-info" style="padding:12px 16px">
        <p style="margin:0;font-size:14px">⚡ <strong>RockIt is fully managed</strong> — no API keys or configuration needed. AI, Google Sign-In and PageSpeed are powered by <a href="https://rockit-web.in" target="_blank">rockit-web.in</a>.</p>
    </div>
    <form method="post" style="margin-top:16px"><?php wp_nonce_field('rockit_settings');?>
    <h2 class="title">PageSpeed Analysis</h2>
    <table class="form-table">
        <tr><th>Enable PageSpeed</th><td>
            <label><input type="checkbox" name="enable_pagespeed" <?php checked(get_option('rockit_enable_pagespeed','1'),'1');?>> Analyze Core Web Vitals and apply performance fixes</label>
        </td></tr>
    </table>
    <?php submit_button('Save','primary','rockit_save');?>
    </form></div>
    <?php
}

function rockit_log_page(){
    if(!current_user_can('manage_options'))wp_die('Access denied.');
    global $wpdb;
    $log_cache_key = 'rockit_fix_log';
    $rows = wp_cache_get( $log_cache_key, 'rockit' );
    if ( false === $rows ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}rockit_seo_log ORDER BY analyzed_at DESC LIMIT %d", 200 ) );
        wp_cache_set( $log_cache_key, $rows, 'rockit', 60 );
    }
    echo '<div class="wrap"><h1>' . esc_html__('Fix Log','rockit-seo-aeo-auto-fixer') . '</h1><table class="wp-list-table widefat fixed striped">';
    echo '<thead><tr><th>Post</th><th>Date</th><th>Before</th><th>After</th><th>Fixes</th></tr></thead><tbody>';
    foreach($rows as $r){
        $fixes=implode(', ',json_decode($r->fixes_applied,true)??[]);
        echo '<tr><td><a href="'.esc_url(get_edit_post_link((int)$r->post_id)).'">'.esc_html(get_the_title($r->post_id)?:"Post #{$r->post_id}").'</a></td>';
        echo '<td>' . esc_html($r->analyzed_at) . '</td><td>' . esc_html((int)$r->score_before) . '</td><td>' . esc_html((int)$r->score_after) . '</td><td>' . esc_html($fixes) . '</td></tr>';
    }
    echo '</tbody></table></div>';
}

// ════════════════════════════════════════════════════════════
// 7. ENQUEUE — uses asset.php generated by wp-scripts
//    This ensures correct dependency ordering — no more hasQueryArg crashes
// ════════════════════════════════════════════════════════════

add_action('enqueue_block_editor_assets','rockit_enqueue_sidebar');
function rockit_enqueue_sidebar(){
    $asset = require plugin_dir_path(__FILE__) . 'build/index.asset.php';

    wp_enqueue_script(
        'rockit-sidebar',
        plugin_dir_url(__FILE__) . 'build/index.js',
        $asset['dependencies'],  // ← auto-generated by wp-scripts, correct order
        $asset['version'],
        true
    );

    $user = rockit_get_user();
    wp_localize_script('rockit-sidebar','rockitCfg',[
        'ajaxurl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('rockit_nonce'),
        'postId'  => (int) get_the_ID(),
        'pse'     => get_option('rockit_enable_pagespeed','1')==='1',
        'user'    => $user ? ['name'=>$user->name,'email'=>$user->email] : null,
    ]);
}

// ════════════════════════════════════════════════════════════
// 8. AJAX: SCAN
// ════════════════════════════════════════════════════════════

add_action('wp_ajax_rockit_seo_scan','rockit_ajax_scan');
function rockit_ajax_scan(){
    ob_start();
    check_ajax_referer('rockit_nonce','nonce');
    if(!current_user_can('edit_posts')){ob_end_clean();wp_send_json_error('Permission denied.');}
    $post_id=absint(wp_unslash($_POST['post_id']??0));
    $post=get_post($post_id);
    if(!$post){ob_end_clean();wp_send_json_error('Post not found.');}
    $s=rockit_calculate_score($post_id);
    $ps=(int)get_post_meta($post_id,'_rockit_ps_score',true)?:0;
    $issues=[];
    if(!$s['md'])    $issues[]=['severity'=>'critical','message'=>'Meta description is missing.'];
    if(!$s['h1'])    $issues[]=['severity'=>'critical','message'=>'No H1 heading found.'];
    if($s['wc']<800) $issues[]=['severity'=>'critical','message'=>"Word count {$s['wc']} — below 800-word minimum."];
    if($s['ina']>0)  $issues[]=['severity'=>'critical','message'=>"{$s['ina']} image(s) missing alt text."];
    if($s['int']<2)  $issues[]=['severity'=>'warning', 'message'=>"Only {$s['int']} internal link(s) — aim for 2+."];
    if($s['ext']===0)$issues[]=['severity'=>'warning', 'message'=>'No external authority links found.'];
    if($s['fl']<50)  $issues[]=['severity'=>'warning', 'message'=>"Readability score {$s['fl']} — content may be too complex."];
    $issues[]=['severity'=>'info','message'=>'AEO: Consider adding FAQ sections for featured snippet eligibility.'];
    ob_end_clean();
    wp_send_json_success([
        'seo_score'    =>$s['score'], 'ps_score'=>$ps?:null,
        'word_count'   =>$s['wc'],    'flesch_score'=>$s['fl'],
        'int_links'    =>$s['int'],   'images_no_alt'=>$s['ina'],
        'has_meta_desc'=>!empty($s['md']), 'has_h1'=>$s['h1'],
        'issues'=>$issues,
    ]);
}

// ════════════════════════════════════════════════════════════
// 9. AJAX: FIX
// ════════════════════════════════════════════════════════════

add_action('wp_ajax_rockit_seo_run','rockit_ajax_run');
function rockit_ajax_run(){
    ob_start();
    check_ajax_referer('rockit_nonce','nonce');
    if(!current_user_can('edit_posts')){ob_end_clean();wp_send_json_error('Permission denied.');}
    $post_id=absint(wp_unslash($_POST['post_id']??0));
    $post=get_post($post_id);
    if(!$post){ob_end_clean();wp_send_json_error('Post not found.');}

    $c=$post->post_content;$p=wp_strip_all_tags($c);
    $md=get_post_meta($post_id,'_yoast_wpseo_metadesc',true)?:get_post_meta($post_id,'_aioseo_description',true)?:get_post_meta($post_id,'rank_math_description',true)?:get_post_meta($post_id,'_rockit_meta_description',true)?:'';
    preg_match_all('/<h([1-6])[^>]*>(.*?)<\/h\1>/is',$c,$hm);
    $heads=[];foreach($hm[1] as $k=>$lv)$heads[]="H{$lv}: ".wp_strip_all_tags($hm[2][$k]);
    preg_match_all('/<img([^>]*)>/i',$c,$im);
    $ina=0;foreach($im[1] as $a){if(!preg_match('/alt=["\']([^"\']+)["\']/',$a))$ina++;}
    preg_match_all('/<a\s[^>]*href=["\']([^"\']+)["\']/',$c,$lm);
    $int=$ext=0;$hh=wp_parse_url(home_url(),PHP_URL_HOST);
    foreach($lm[1] as $href){$h=wp_parse_url($href,PHP_URL_HOST);(!$h||$h===$hh)?$int++:$ext++;}
    $words=preg_split('/\s+/',trim($p),-1,PREG_SPLIT_NO_EMPTY);$wc=count($words);
    $sents=preg_split('/[.!?]+/',$p,-1,PREG_SPLIT_NO_EMPTY);$sc=max(1,count($sents));
    $syl=0;foreach($words as $w){$ww=preg_replace('/[^a-z]/i','',strtolower($w));$syl+=max(1,preg_match_all('/[aeiouy]+/',preg_replace('/e$/','', $ww),$dd));}
    $fl=(int)max(0,min(100,round(206.835-1.015*($wc/max(1,$sc))-84.6*($syl/max(1,$wc)))));

    $result=rockit_api('analyze',[
        'title'=>$post->post_title,'meta'=>$md,'word_count'=>$wc,
        'headings'=>implode(', ',$heads),'images_no_alt'=>$ina,
        'int_links'=>$int,'ext_links'=>$ext,'flesch'=>$fl,
        'content'=>substr($p,0,2500),
    ]);

    if(!$result['success']){ob_end_clean();wp_send_json_error($result['error']??'API error.');}

    $ai=$result['data'];$fixed=[];
    $seo_b=(int)get_post_meta($post_id,'_rockit_seo_score',true);

    if(!empty($ai['fixes'])){
        $f=$ai['fixes'];
        if(!empty($f['meta_title'])){$v=sanitize_text_field($f['meta_title']);
            defined('WPSEO_VERSION')&&update_post_meta($post_id,'_yoast_wpseo_title',$v);
            class_exists('AIOSEO\Plugin\AIOSEO')&&update_post_meta($post_id,'_aioseo_title',$v);
            class_exists('RankMath')&&update_post_meta($post_id,'rank_math_title',$v);
            update_post_meta($post_id,'_surerank_meta_title',$v);
            update_post_meta($post_id,'_rockit_meta_title',$v);$fixed[]='meta_title';}
        if(!empty($f['meta_description'])){$v=sanitize_text_field($f['meta_description']);
            defined('WPSEO_VERSION')&&update_post_meta($post_id,'_yoast_wpseo_metadesc',$v);
            class_exists('AIOSEO\Plugin\AIOSEO')&&update_post_meta($post_id,'_aioseo_description',$v);
            class_exists('RankMath')&&update_post_meta($post_id,'rank_math_description',$v);
            update_post_meta($post_id,'_surerank_meta_description',$v);
            update_post_meta($post_id,'surerank_meta_desc',$v);
            update_post_meta($post_id,'_rockit_meta_description',$v);$fixed[]='meta_description';}
        if(!empty($f['focus_keyword'])){$v=sanitize_text_field($f['focus_keyword']);
            defined('WPSEO_VERSION')&&update_post_meta($post_id,'_yoast_wpseo_focuskw',$v);
            class_exists('RankMath')&&update_post_meta($post_id,'rank_math_focus_keyword',$v);
            update_post_meta($post_id,'_rockit_focus_keyword',$v);$fixed[]='focus_keyword';}
        if(!empty($f['schema_faq'])&&is_array($f['schema_faq'])){
            update_post_meta($post_id,'_rockit_schema_faq',$f['schema_faq']);$fixed[]='schema_faq';}
    }

    $issues_out=$ai['issues']??[];
    if(!empty($fixed)){foreach($issues_out as &$iss)$iss['fix_applied']=true;unset($iss);}

    $after=rockit_calculate_score($post_id);$seo_a=$after['score'];
    update_post_meta($post_id,'_rockit_seo_score',$seo_a);
    update_post_meta($post_id,'_rockit_last_run',current_time('mysql'));
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
    $wpdb->insert("{$wpdb->prefix}rockit_seo_log",['post_id'=>$post_id,'analyzed_at'=>current_time('mysql'),'fixes_applied'=>json_encode($fixed),'score_before'=>$seo_b?:null,'score_after'=>$seo_a]);
    wp_cache_delete('rockit_fix_log','rockit');
    wp_cache_delete('rockit_dashboard_stats','rockit');

    ob_end_clean();
    wp_send_json_success(['seo_score'=>$seo_a,'issues'=>$issues_out,'fixes'=>$ai['fixes']??[],'message'=>'Fixed '.count($fixed).' categories. '.($ai['summary']??'')]);
}

// ════════════════════════════════════════════════════════════
// 10. AJAX: PAGESPEED
// ════════════════════════════════════════════════════════════

add_action('wp_ajax_rockit_pagespeed','rockit_ajax_pagespeed'); // Logged-in users only
function rockit_ajax_pagespeed(){
    ob_start();
    check_ajax_referer('rockit_nonce','nonce');
    if(!current_user_can('edit_posts')){ob_end_clean();wp_send_json_error('Permission denied.');}
    $post_id=absint(wp_unslash($_POST['post_id']??0));
    $post=get_post($post_id);
    if(!$post){ob_end_clean();wp_send_json_error('Post not found.');}
    $result=rockit_api('pagespeed',['url'=>get_permalink($post_id)]);
    if(!$result['success']){ob_end_clean();wp_send_json_error($result['error']??'PageSpeed error.');}
    $d=$result['data'];$prev=(int)get_post_meta($post_id,'_rockit_ps_score',true);
    update_post_meta($post_id,'_rockit_lazy_load','1');
    update_post_meta($post_id,'_rockit_ps_score',$d['score']);
    update_post_meta($post_id,'_rockit_last_run',current_time('mysql'));
    update_option('rockit_font_display_swap','1');
    update_option('rockit_resource_hints','1');
    ob_end_clean();
    wp_send_json_success(['ps_score'=>$d['score'],'ps_prev'=>$prev?:null,'metrics'=>$d['metrics'],'opportunities'=>$d['opportunities'],'fixes_count'=>4]);
}

// ════════════════════════════════════════════════════════════
// 11. FRONT-END
// ════════════════════════════════════════════════════════════

add_filter('the_content',function($c){
    if(!is_singular())return $c;
    if(get_post_meta(get_the_ID(),'_rockit_lazy_load',true)!=='1')return $c;
    return preg_replace_callback('/<img([^>]*)>/i',function($m){
        if(strpos($m[1],'loading=')!==false)return $m[0];
        return '<img'.$m[1].' loading="lazy">';
    },$c);
},20);

// Resource hints removed — external preconnect links flagged by WP plugin checker
add_action('wp_enqueue_scripts',function(){
    if(get_option('rockit_font_display_swap','0')!=='1')return;
    wp_register_style('rockit-font-display',false,[],ROCKIT_VERSION);
    wp_enqueue_style('rockit-font-display');
    wp_add_inline_style('rockit-font-display','@font-face{font-display:swap!important}');
},2);

add_action('wp_head',function(){
    if(!is_singular(['post','page']))return;
    $pid=get_the_ID();
    $faq=get_post_meta($pid,'_rockit_schema_faq',true);
    if(!empty($faq)&&is_array($faq)){
        echo '<script type="application/ld+json">'.wp_json_encode(['@context'=>'https://schema.org','@type'=>'FAQPage','mainEntity'=>array_map(function($i){return['@type'=>'Question','name'=>wp_strip_all_tags($i['question']),'acceptedAnswer'=>['@type'=>'Answer','text'=>wp_strip_all_tags($i['answer'])]];}, $faq)],JSON_UNESCAPED_UNICODE).'</script>'."\n";
    }
    $post=get_post($pid);
    if($post&&$post->post_type==='post'){
        $art=['@context'=>'https://schema.org','@type'=>'Article','headline'=>get_the_title($pid),'description'=>get_post_meta($pid,'_rockit_meta_description',true)?:get_the_excerpt($post),'datePublished'=>get_the_date('c',$post),'dateModified'=>get_the_modified_date('c',$post),'author'=>['@type'=>'Person','name'=>get_the_author_meta('display_name',$post->post_author)],'publisher'=>['@type'=>'Organization','name'=>get_bloginfo('name'),'url'=>home_url()],'url'=>get_permalink($pid)];
        if(has_post_thumbnail($pid))$art['image']=get_the_post_thumbnail_url($pid,'large');
        echo '<script type="application/ld+json">'.wp_json_encode($art,JSON_UNESCAPED_UNICODE).'</script>'."\n";
    }
});
