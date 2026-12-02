<?php
/**
 * Plugin Name: Fresh Subscriptions
 * Description: Měsíční, půlroční a roční členství s WooCommerce objednávkami a Stripe Billing.
 * Version: 0.1.1
 * Requires PHP: 8.0
 * Requires at least: 6.3
 * Author: Fresh Crackers
 * Author URI: https://www.freshcrackers.cz/
 * Update URI: https://www.freshcrackers.cz/fresh-subscriptions
 * Fresh Console: yes
 * Fresh Admin Slug: fresh-subscriptions
 * Fresh Icon: dashicons-calendar-alt
 * Fresh Description: Předplatné a Stripe Billing
 */
defined('ABSPATH')||exit;
define('FRESH_SUBSCRIPTIONS_VERSION','0.1.1');
define('FRESH_SUBSCRIPTIONS_FILE',__FILE__);
require_once __DIR__.'/includes/class-fs-updates.php';
FS_Updates::boot();
final class Fresh_Subscriptions {
    private const API='https://api.stripe.com/v1/';
    private const VERSION='2024-06-20';
    private const INTERVALS=[1=>100,6=>85,12=>70];
    private static function table(): string {global $wpdb;return $wpdb->prefix.'fresh_subscriptions';}
    private static function ledger(): string {global $wpdb;return $wpdb->prefix.'fresh_subscription_invoices';}
    private static function mode(): int {return get_option('fs_mode','test')==='live'?1:0;}
    private static function test_allowed(int $uid): bool {
        return self::mode()===1 || ($uid>0&&(user_can($uid,'manage_options')||$uid===absint(get_option('fs_test_user',0))));
    }
    private static function product_id(): int {return class_exists('ARC_Premium')?ARC_Premium::product_id():absint(get_option('fs_product_id',0));}
    private static function option(string $name): string {return (string)get_option('fs_'.(self::mode()?'live':'test').'_'.$name,'');}
    private static function secret(): string {
        $key=self::option('key');if($key!=='')return $key;
        // Reuse a locally configured Woo Stripe secret when present; never expose it.
        $s=(array)get_option('woocommerce_stripe_settings',[]);
        return (string)($s[self::mode()?'secret_key':'test_secret_key']??'');
    }
    private static function valid_key(): bool {return (bool)preg_match(self::mode()?'/^(sk|rk)_live_/':'/^(sk|rk)_test_/',self::secret());}
    private static function url(): string {return class_exists('ARC_Premium')?ARC_Premium::root_url():home_url('/premium/');}
    public static function install(): void {
        global $wpdb;require_once ABSPATH.'wp-admin/includes/upgrade.php';$c=$wpdb->get_charset_collate();$t=self::table();$l=self::ledger();
        dbDelta("CREATE TABLE $t (
          id bigint unsigned NOT NULL AUTO_INCREMENT,
          user_id bigint unsigned NOT NULL,
          product_id bigint unsigned NOT NULL,
          live tinyint NOT NULL DEFAULT 0,
          token varchar(64) NOT NULL,
          months int NOT NULL,
          amount bigint NOT NULL,
          created bigint NOT NULL,
          session_id varchar(120) DEFAULT NULL,
          return_version tinyint NOT NULL DEFAULT 0,
          subscription_id varchar(120) DEFAULT NULL,
          customer_id varchar(120) DEFAULT NULL,
          status varchar(32) NOT NULL DEFAULT 'creating',
          paid_until bigint NOT NULL DEFAULT 0,
          paid_from bigint NOT NULL DEFAULT 0,
          cancel_at_end tinyint NOT NULL DEFAULT 0,
          hold_access tinyint NOT NULL DEFAULT 0,
          PRIMARY KEY  (id),
          UNIQUE KEY token (token),
          UNIQUE KEY subscription_id (subscription_id),
          KEY member (user_id,product_id,live),
          KEY status (status)
        ) $c;");
        dbDelta("CREATE TABLE $l (
          invoice_id varchar(120) NOT NULL,
          subscription_row bigint unsigned NOT NULL,
          intent_id varchar(120) NOT NULL,
          order_id bigint unsigned NOT NULL DEFAULT 0,
          period_start bigint NOT NULL,
          period_end bigint NOT NULL,
          state varchar(20) NOT NULL DEFAULT 'building',
          PRIMARY KEY  (invoice_id),
          KEY intent_id (intent_id),
          KEY subscription_row (subscription_row)
        ) $c;");
        update_option('fs_db_version',FRESH_SUBSCRIPTIONS_VERSION,false);
    }
    public static function boot(): void {
        add_action('init',static function(){if(get_option('fs_db_version')!==FRESH_SUBSCRIPTIONS_VERSION)self::install();},12);
        add_action('admin_menu',static function(){add_menu_page('Fresh Subscriptions','Fresh Subscriptions','manage_woocommerce','fresh-subscriptions',[self::class,'admin'],'dashicons-calendar-alt',58);});
        add_action('admin_post_fs_settings',[self::class,'save_settings']);
        add_action('admin_post_fs_checkout',[self::class,'checkout']);
        add_action('admin_post_fs_manage',[self::class,'manage']);
        add_action('admin_post_fs_reconcile',[self::class,'reconcile']);
        add_action('rest_api_init',static function(){
            register_rest_route('fresh-subscriptions/v1','/stripe',['methods'=>'POST','permission_callback'=>'__return_true','callback'=>[self::class,'webhook']]);
            register_rest_route('fresh-subscriptions/v1','/return',['methods'=>'POST','permission_callback'=>static fn()=>is_user_logged_in()&&self::test_allowed(get_current_user_id()),'callback'=>[self::class,'return_status']]);
        });
        add_shortcode('fresh_subscription',static fn()=>is_user_logged_in()?self::account(get_current_user_id(),self::product_id()):'<p>Pro správu členství se přihlas.</p>');
        add_action('woocommerce_account_dashboard',static function(){echo do_shortcode('[fresh_subscription]');});
        // Mirrored orders already correspond to Stripe payments. Never let customers pay them again.
        add_filter('woocommerce_valid_order_statuses_for_payment',static function($statuses,$order){return $order && $order->get_created_via()==='fresh-subscriptions'?[]:$statuses;},10,2);
        add_filter('woocommerce_order_needs_payment',static function($needs,$order){return $order && $order->get_created_via()==='fresh-subscriptions'?false:$needs;},10,2);
        add_filter('woocommerce_add_to_cart_validation',static function($valid,$pid){if((int)$pid===self::product_id()&&self::product_id()){wc_add_notice('Předplatné objednej na stránce Premium.','error');return false;}return $valid;},20,2);
        add_action('woocommerce_check_cart_items',static function(){if(!function_exists('WC')||!WC()->cart)return;foreach(WC()->cart->get_cart() as $item)if((int)$item['product_id']===self::product_id()){wc_add_notice('Odeber z košíku předplatné a objednej jej na stránce Premium.','error');break;}});
        add_action('wp_enqueue_scripts',static function(){wp_register_style('fresh-subscriptions',plugin_dir_url(__FILE__).'assets/style.css',[],FRESH_SUBSCRIPTIONS_VERSION);wp_register_script('fs-return',plugin_dir_url(__FILE__).'assets/return.js',[],FRESH_SUBSCRIPTIONS_VERSION,true);});
    }
    public static function amount(int $monthly,int $months): int {return isset(self::INTERVALS[$months])?(int)round($monthly*$months*self::INTERVALS[$months]/100):0;}
    private static function monthly(int $pid): int {$p=function_exists('wc_get_product')?wc_get_product($pid):false;return $p?(int)round((float)$p->get_price()*100):0;}
    public static function ready(int $pid): bool {
        $p=function_exists('wc_get_product')?wc_get_product($pid):false;
        return $pid===self::product_id()&&$p&&$p->is_type('simple')&&$p->is_virtual()&&$p->get_status()==='publish'
            &&$p->is_purchasable()&&self::monthly($pid)>0&&get_woocommerce_currency()==='CZK'
            &&(!wc_tax_enabled()||$p->get_tax_status()==='none')
            &&self::valid_key()&&str_starts_with(self::option('webhook'),'whsec_')
            &&get_option('fs_enabled','no')==='yes'&&(!self::mode()||get_option('fs_test_purchase_verified','no')==='yes')
            &&!function_exists('wcs_get_users_subscriptions')
            &&(!class_exists('ALF_Plugin')||get_option('arc_premium_legacy_verified','no')==='yes');
    }
    private static function api(string $method,string $path,array $data=[],string $idempotency=''): array {
        if(!self::valid_key())throw new RuntimeException('stripe_key_missing');
        $headers=['Authorization'=>'Bearer '.self::secret(),'Stripe-Version'=>self::VERSION,'Accept'=>'application/json'];
        if($idempotency!=='')$headers['Idempotency-Key']=$idempotency;
        $url=self::API.$path;$args=['method'=>$method,'timeout'=>25,'redirection'=>0,'headers'=>$headers];
        if($method==='GET'&&$data)$url.='?'.http_build_query($data,'','&',PHP_QUERY_RFC3986);
        elseif($data){$args['headers']['Content-Type']='application/x-www-form-urlencoded';$args['body']=http_build_query($data,'','&',PHP_QUERY_RFC3986);}
        $r=wp_safe_remote_request($url,$args);
        if(is_wp_error($r))throw new RuntimeException('stripe_network');
        $status=(int)wp_remote_retrieve_response_code($r);$body=json_decode(wp_remote_retrieve_body($r),true);
        if($status<200||$status>=300||!is_array($body))throw new RuntimeException('stripe_http_'.$status);
        return $body;
    }
    private static function safe_id($v,string $prefix): bool {return is_string($v)&&strlen($v)<=120&&preg_match('/^'.preg_quote($prefix,'/').'[A-Za-z0-9_]+$/D',$v);}
    private static function lock(string $key): bool {global $wpdb;return (int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,5)','fs_'.substr(hash('sha256',$wpdb->prefix.$key),0,55)))===1;}
    private static function unlock(string $key): void {global $wpdb;$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)','fs_'.substr(hash('sha256',$wpdb->prefix.$key),0,55)));}
    private static function update(int $id,array $v): void {global $wpdb;if($wpdb->update(self::table(),$v,['id'=>$id])===false)throw new RuntimeException('subscription_db');}
    private static function by_token(string $token) {global $wpdb;return $wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::table().' WHERE token=%s AND live=%d',$token,self::mode()));}
    private static function latest(int $uid,int $pid) {global $wpdb;return $wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::table().' WHERE user_id=%d AND product_id=%d AND live=%d ORDER BY id DESC LIMIT 1',$uid,$pid,self::mode()));}
    public static function has_access(int $uid,int $pid): bool {
        global $wpdb;if(!$uid||!$pid||!self::test_allowed($uid))return false;
        return (bool)$wpdb->get_var($wpdb->prepare('SELECT id FROM '.self::table().' WHERE user_id=%d AND product_id=%d AND live=%d AND paid_until>%d AND hold_access=0 LIMIT 1',$uid,$pid,self::mode(),time()));
    }
    private static function price(int $minor): string {return wp_kses_post(wc_price($minor/100,['currency'=>'CZK']));}
    /** Return is a read/fulfilment operation, never a new charge. Bind it to the logged-in purchaser. */
    public static function return_session_matches(array $session,$row,int $uid,int $pid,int $live): bool {
        return $row && (int)$row->user_id===$uid && (int)$row->product_id===$pid && (int)$row->live===$live
            && self::safe_id($session['id']??null,'cs_') && ($session['id']??'')===$row->session_id
            && ($session['client_reference_id']??'')===$row->token && ($session['metadata']['fresh_token']??'')===$row->token
            && (int)($session['livemode']??-1)===$live && ($session['mode']??'')==='subscription';
    }
    public static function return_panel(int $pid): string {
        if(($_GET['fs']??'')!=='paid'||!is_user_logged_in()||!self::test_allowed(get_current_user_id()))return '';
        $row=self::latest(get_current_user_id(),$pid);
        $sid=sanitize_text_field(wp_unslash($_GET['session_id']??($row->session_id??'')));
        if(!$row||!self::safe_id($sid,'cs_')||$row->session_id!==$sid)return '';
        if(!defined('DONOTCACHEPAGE'))define('DONOTCACHEPAGE',true);
        do_action('litespeed_control_set_nocache','Fresh Subscriptions return');
        wp_enqueue_style('fresh-subscriptions');wp_enqueue_script('fs-return');
        return '<div class="fs-return" data-fs-return data-endpoint="'.esc_url(rest_url('fresh-subscriptions/v1/return')).'" data-nonce="'.esc_attr(wp_create_nonce('wp_rest')).'" data-session="'.esc_attr($sid).'" data-target="'.esc_url(self::url()).'"><span class="fs-spinner" aria-hidden="true"></span><h2>Ověřujeme platbu</h2><p role="status" aria-live="polite" data-fs-message>Aktivujeme Premium po potvrzení úhrady ve Stripe. Nemusíš platit znovu.</p><button type="button" class="fs-button fs-secondary" data-fs-retry hidden>Ověřit stav znovu</button><noscript><p>Pro automatické ověření povol JavaScript nebo obnov stránku Premium po potvrzení platby.</p></noscript></div>';
    }
    public static function return_status(WP_REST_Request $request) {
        $uid=get_current_user_id();$pid=self::product_id();$sid=$request->get_param('session_id');$row=self::latest($uid,$pid);
        $state='pending';
        if(!$uid||!self::test_allowed($uid)||!$row||!self::safe_id($sid,'cs_')||$row->session_id!==$sid)$state='invalid';
        elseif(self::has_access($uid,$pid))$state='active';
        else{
            // Limit remote queries per member/session; concurrent invoice fulfilment uses the same member lock and ledger.
            $throttle='fs_return_'.substr(hash('sha256',$sid),0,32);
            if(!get_transient($throttle)){
                set_transient($throttle,1,8);
                try{
                    $session=self::api('GET','checkout/sessions/'.$sid);
                    if(!self::return_session_matches($session,$row,$uid,$pid,self::mode()))$state='invalid';
                    elseif(in_array($session['status']??'',['open','expired'],true))$state='unpaid';
                    elseif(($session['status']??'')==='complete'&&($session['payment_status']??'')==='paid'){
                        $subId=$session['subscription']??'';
                        if(!self::safe_id($subId,'sub_'))throw new RuntimeException('return_subscription_missing');
                        [$owner,$sub]=self::sub_row($subId);
                        if(!$owner||(int)$owner->id!==(int)$row->id||($session['customer']??'')!==($sub['customer']??''))throw new RuntimeException('return_subscription_mismatch');
                        // Only the original subscription invoice can fulfil this checkout; validate the full paid invoice and PaymentIntent.
                        $invoice=$session['invoice']??$sub['latest_invoice']??'';
                        if(!self::safe_id($invoice,'in_'))throw new RuntimeException('return_invoice_missing');
                        $check=self::api('GET','invoices/'.$invoice);
                        if(($check['subscription']??'')!==$subId||($check['customer']??'')!==($session['customer']??''))throw new RuntimeException('return_invoice_mismatch');
                        self::paid_invoice($invoice);
                        if(self::has_access($uid,$pid))$state='active';
                    }
                }catch(Throwable $e){self::log('return',$e);}
            }
        }
        $r=new WP_REST_Response(['state'=>$state],200);$r->header('Cache-Control','private, no-store');return $r;
    }
    public static function offer(int $pid): string {
        if(!self::ready($pid)||!self::test_allowed(get_current_user_id()))return '<p>Objednávky se připravují.</p>';
        wp_enqueue_style('fresh-subscriptions');
        if(!is_user_logged_in())return '<p>Pro objednání se <a href="'.esc_url(wp_login_url(self::url())).'">přihlas</a> nebo <a href="'.esc_url(wc_get_page_permalink('myaccount')).'">vytvoř účet</a>.</p>';
        $monthly=self::monthly($pid);$h='<form class="fs-offer" method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="fs_checkout"><input type="hidden" name="monthly" value="'.$monthly.'">'.wp_nonce_field('fs_checkout_'.$monthly,'_wpnonce',true,false);
        foreach(self::INTERVALS as $n=>$percent)$h.='<label class="fs-plan"><input type="radio" name="months" value="'.$n.'" '.checked($n,1,false).'><span><strong>'.($n===1?'1 měsíc':$n.' měsíců').'</strong><small>'.($n===1?'Standardní cena':'Zvýhodnění '.(100-$percent).' %').'</small></span><b>'.self::price(self::amount($monthly,$n)).'</b></label>';
        $terms=function_exists('wc_get_page_id')?get_permalink(wc_get_page_id('terms')):'';
        $h.='<label class="fs-consent"><input type="checkbox" name="consent" value="1" required> Souhlasím s platbou a automatickým obnovením vybraného období za zobrazenou cenu do zrušení. Zrušit lze kdykoli před další obnovou.';
        if($terms)$h.=' <a href="'.esc_url($terms).'" target="_blank" rel="noopener">Obchodní podmínky</a>.';
        return $h.'</label><button class="fs-button" type="submit">Objednat s povinností platby</button><small>Bezpečná platba na Stripe. Objednávku obdržíš ve svém WooCommerce účtu.</small></form>';
    }
    public static function checkout(): void {
        $uid=get_current_user_id();$pid=self::product_id();$monthly=self::monthly($pid);check_admin_referer('fs_checkout_'.absint($_POST['monthly']??0));if(absint($_POST['monthly']??0)!==$monthly)wp_die('Cena se změnila. Otevři znovu nabídku Premium.');
        if(!$uid||!self::test_allowed($uid)||!self::ready($pid)||empty($_POST['consent'])||(class_exists('ARC_Premium')&&(!ARC_Premium::sales_enabled()||ARC_Premium::has_membership($uid)))||(class_exists('ARC_Access')&&!ARC_Access::member($uid)))wp_die('Objednávka není dostupná.','',['response'=>403]);
        $months=absint($_POST['months']??0);$amount=self::amount(self::monthly($pid),$months);if(!$amount)wp_die('Neplatné období.');
        $key='user:'.$uid.':'.$pid.':'.self::mode();if(!self::lock($key))wp_die('Objednávku již zpracováváme.');
        $url='';
        try{
            global $wpdb;$row=self::latest($uid,$pid);
            // Never open a second subscription while a previous Stripe subscription can still renew.
            if($row&&$row->subscription_id&&!in_array($row->status,['canceled','incomplete_expired'],true)){
                $remote=self::api('GET','subscriptions/'.$row->subscription_id);
                self::sync_status($row,$remote);
                if(!in_array($remote['status']??'',['canceled','incomplete_expired'],true))throw new RuntimeException('existing_subscription');
                $row=self::latest($uid,$pid);
            }
            if($row&&$row->session_id&&!$row->subscription_id&&in_array($row->status,['creating','checkout'],true)){
                $session=self::api('GET','checkout/sessions/'.$row->session_id);
                if(($session['status']??'')==='open'){if($months!==(int)$row->months||$amount!==(int)$row->amount)throw new RuntimeException('existing_checkout_terms');$url=(string)($session['url']??'');}
                elseif(($session['status']??'')==='complete')throw new RuntimeException('awaiting_webhook');
                else{self::update((int)$row->id,['status'=>'expired']);$row=null;}
            }
            if(!$url){
                if($row&&$row->status==='creating'&&!$row->session_id){
                    // Replay exactly the original request within Stripe idempotency retention.
                    if(time()-(int)$row->created>20*3600)throw new RuntimeException('uncertain_checkout_contact_admin');
                    if($months!==(int)$row->months||$amount!==(int)$row->amount)throw new RuntimeException('existing_checkout_terms');
                    $months=(int)$row->months;$amount=(int)$row->amount;
                }else{
                    $token=bin2hex(random_bytes(24));$created=time();
                    if(!$wpdb->insert(self::table(),['user_id'=>$uid,'product_id'=>$pid,'live'=>self::mode(),'token'=>$token,'months'=>$months,'amount'=>$amount,'created'=>$created,'status'=>'creating','return_version'=>1]))throw new RuntimeException('subscription_db');
                    $row=self::by_token($token);if(!$row)throw new RuntimeException('subscription_db');
                }
                $session=self::api('POST','checkout/sessions',[
                    'mode'=>'subscription','payment_method_types'=>['card'],'billing_address_collection'=>'required',
                    'client_reference_id'=>$row->token,'customer_email'=>get_userdata($uid)->user_email,
                    'success_url'=>self::url().'?fs=paid'.(!empty($row->return_version)?'&session_id={CHECKOUT_SESSION_ID}':''),'cancel_url'=>self::url().'?fs=cancel',
                    'line_items'=>[['quantity'=>1,'price_data'=>['currency'=>'czk','unit_amount'=>$amount,'recurring'=>['interval'=>'month','interval_count'=>$months],'product_data'=>['name'=>'Premium členství – '.$months.' měs.']]]],
                    'metadata'=>['fresh_token'=>$row->token],
                    'subscription_data'=>['metadata'=>['fresh_token'=>$row->token,'fresh_site'=>hash('sha256',home_url('/'))]]
                ],'fresh-checkout-'.$row->token);
                if(!self::safe_id($session['id']??null,'cs_'))throw new RuntimeException('stripe_session_invalid');
                self::update((int)$row->id,['session_id'=>$session['id'],'status'=>'checkout']);$url=(string)($session['url']??'');
            }
            if(wp_parse_url($url,PHP_URL_SCHEME)!=='https'||wp_parse_url($url,PHP_URL_HOST)!=='checkout.stripe.com')throw new RuntimeException('stripe_checkout_url');
        }catch(Throwable $e){self::unlock($key);self::log('checkout',$e);wp_die('Objednávku zatím nelze zahájit. Pokud už proběhla platba, neopakuj ji a kontaktuj správce.');}
        self::unlock($key);wp_redirect($url,303,'Fresh Subscriptions');exit;
    }
    private static function sync_status($row,array $sub): void {
        if(($sub['metadata']['fresh_token']??'')!==$row->token||($sub['metadata']['fresh_site']??'')!==hash('sha256',home_url('/'))||(int)($sub['livemode']??-1)!==(int)$row->live)throw new RuntimeException('stripe_subscription_mismatch');
        $sid=$sub['id']??'';$customer=$sub['customer']??'';
        if(!self::safe_id($sid,'sub_')||!self::safe_id($customer,'cus_')||($row->subscription_id&&$row->subscription_id!==$sid))throw new RuntimeException('stripe_subscription_mismatch');
        self::update((int)$row->id,['subscription_id'=>$sid,'customer_id'=>$customer,'status'=>sanitize_key((string)($sub['status']??'')),'cancel_at_end'=>!empty($sub['cancel_at_period_end'])?1:0]);
    }
    private static function sub_row(string $sid): array {
        if(!self::safe_id($sid,'sub_'))return [null,[]];
        $sub=self::api('GET','subscriptions/'.$sid);
        $token=(string)($sub['metadata']['fresh_token']??'');
        if(!preg_match('/^[a-f0-9]{48}$/D',$token)||($sub['metadata']['fresh_site']??'')!==hash('sha256',home_url('/')))return [null,[]];
        $row=self::by_token($token);if(!$row)throw new RuntimeException('missing_subscription_row');
        return [$row,$sub];
    }
    public static function verify_signature(string $body,string $header,string $secret,int $now): bool {
        if(!$secret||strlen($body)>1048576||strlen($header)>4096)return false;
        $t=0;$signatures=[];foreach(explode(',',$header) as $part){[$k,$v]=array_pad(explode('=',trim($part),2),2,'');if($k==='t'&&ctype_digit($v))$t=(int)$v;elseif($k==='v1')$signatures[]=$v;}
        if(!$t||abs($now-$t)>300)return false;$expected=hash_hmac('sha256',$t.'.'.$body,$secret);
        foreach($signatures as $v)if(hash_equals($expected,$v))return true;return false;
    }
    public static function webhook(WP_REST_Request $r) {
        $body=(string)$r->get_body();$header=(string)$r->get_header('stripe-signature');
        // A test/live webhook cannot extend entitlements in the other mode.
        if(!self::verify_signature($body,$header,self::option('webhook'),time()))return new WP_Error('fs_signature','Invalid signature',['status'=>400]);
        $e=json_decode($body,true);if(!is_array($e)||(int)($e['livemode']??-1)!==self::mode())return new WP_Error('fs_mode','Invalid event mode',['status'=>400]);
        try{
            $type=(string)($e['type']??'');$object=$e['data']['object']??[];$id=(string)($object['id']??'');
            if($type==='invoice.paid'&&self::safe_id($id,'in_'))self::paid_invoice($id);
            elseif(in_array($type,['customer.subscription.created','customer.subscription.updated','customer.subscription.deleted'],true)&&self::safe_id($id,'sub_')){
                [$row,$sub]=self::sub_row($id);if($row)self::with_member($row,static function()use($row,$sub){self::sync_status($row,$sub);});
            }elseif($type==='invoice.payment_failed'&&self::safe_id($id,'in_')){
                $invoice=self::api('GET','invoices/'.$id);[$row,$sub]=self::sub_row((string)($invoice['subscription']??''));if($row)self::with_member($row,static function()use($row,$sub){self::sync_status($row,$sub);});
            }elseif($type==='charge.refunded'&&self::safe_id($id,'ch_')){
                $charge=self::api('GET','charges/'.$id);self::hold_intent((string)($charge['payment_intent']??''),'refund');
            }elseif($type==='charge.dispute.created'){
                $chargeId=(string)($object['charge']??'');if(self::safe_id($chargeId,'ch_')){$charge=self::api('GET','charges/'.$chargeId);self::hold_intent((string)($charge['payment_intent']??''),'dispute');}
            }
            update_option('fs_webhook_verified_'.self::mode(),'yes',false);update_option('fs_last_webhook_'.self::mode(),time(),false);
            return new WP_REST_Response(['received'=>true],200);
        }catch(Throwable $ex){self::log('webhook',$ex);return new WP_Error('fs_processing','Processing not complete; retry',['status'=>500]);}
    }
    private static function with_member($row,callable $fn): void {
        $key='user:'.$row->user_id.':'.$row->product_id.':'.$row->live;
        if(!self::lock($key))throw new RuntimeException('member_busy');
        try{$fn();}finally{self::unlock($key);}
    }
    /** Re-fetch invoice and payment intent from Stripe. Only an actual settled, exact charge counts. */
    public static function invoice_valid(array $invoice,array $intent,$row): bool {
        $amount=(int)$row->amount;$lines=$invoice['lines']['data']??[];
        if(($invoice['status']??'')!=='paid'||empty($invoice['paid'])||!empty($invoice['paid_out_of_band'])||($invoice['currency']??'')!=='czk'||(int)($invoice['amount_paid']??0)!==$amount||count($lines)!==1||!empty($invoice['lines']['has_more']))return false;
        $l=$lines[0];$period=$l['period']??[];
        return ($intent['status']??'')==='succeeded'&&($intent['currency']??'')==='czk'&&(int)($intent['amount_received']??0)===$amount
            &&($intent['id']??'')===($invoice['payment_intent']??'')&&($intent['customer']??'')===($invoice['customer']??'')
            &&($l['type']??'')==='subscription'&&empty($l['proration'])&&(int)($l['amount']??0)===$amount
            &&($l['price']['recurring']['interval']??'')==='month'&&(int)($l['price']['recurring']['interval_count']??0)===(int)$row->months
            &&(int)($period['start']??0)>0&&(int)($period['end']??0)>(int)$period['start'];
    }
    private static function paid_invoice(string $id): void {
        $invoice=self::api('GET','invoices/'.$id);
        [$row,$sub]=self::sub_row((string)($invoice['subscription']??''));if(!$row)return;
        self::with_member($row,static function()use($id,$invoice,$row,$sub){
            global $wpdb;$row=self::by_token($row->token);self::sync_status($row,$sub);
            $pi=(string)($invoice['payment_intent']??'');
            if(!self::safe_id($pi,'pi_'))throw new RuntimeException('invoice_no_intent');
            $intent=self::api('GET','payment_intents/'.$pi,['expand'=>['latest_charge']]);
            if(!self::invoice_valid($invoice,$intent,$row)||($invoice['customer']??'')!==($sub['customer']??'')||(int)($invoice['livemode']??-1)!==self::mode())throw new RuntimeException('invoice_validation_failed');
            $charge=$intent['latest_charge']??[];
            if(!is_array($charge)||empty($charge['paid'])||!empty($charge['refunded'])||!empty($charge['amount_refunded'])||!empty($charge['disputed']))throw new RuntimeException('charge_refund_or_dispute');
            $start=(int)$invoice['lines']['data'][0]['period']['start'];$end=(int)$invoice['lines']['data'][0]['period']['end'];$ledger=self::ledger();
            $existing=$wpdb->get_row($wpdb->prepare("SELECT * FROM $ledger WHERE invoice_id=%s",$id));
            if($existing&&$existing->state==='done')return;
            if($existing&&((int)$existing->subscription_row!==(int)$row->id||$existing->intent_id!==$pi))throw new RuntimeException('invoice_ledger_mismatch');
            if(!$existing){
                if(!$wpdb->insert($ledger,['invoice_id'=>$id,'subscription_row'=>(int)$row->id,'intent_id'=>$pi,'period_start'=>$start,'period_end'=>$end,'state'=>'building']))throw new RuntimeException('invoice_reservation_failed');
                // Reserve invoice BEFORE creating the order. A crash in this window requires review, not a second order.
                if(!function_exists('wc_create_order')||!get_userdata((int)$row->user_id))throw new RuntimeException('order_unavailable');
                $product=wc_get_product((int)$row->product_id);if(!$product)throw new RuntimeException('product_missing');
                $order=wc_create_order(['customer_id'=>(int)$row->user_id,'created_via'=>'fresh-subscriptions','status'=>self::mode()?'pending':'on-hold']);
                if(is_wp_error($order)||!$order)throw new RuntimeException('order_creation_failed');
                $order->update_meta_data('_fs_invoice_id',$id);$order->update_meta_data('_fs_subscription_id',$sub['id']);$order->update_meta_data('_fs_period_start',$start);$order->update_meta_data('_fs_period_end',$end);$order->update_meta_data('_fs_test',self::mode()?0:1);
                $order->set_currency('CZK');$order->set_payment_method('fresh_subscriptions');$order->set_payment_method_title(self::mode()?'Stripe Billing':'Stripe Billing (TEST)');
                $name=trim((string)($invoice['customer_name']??''));$parts=preg_split('/\s+/u',$name,2);$a=$invoice['customer_address']??[];
                $order->set_address(['first_name'=>$parts[0]??'','last_name'=>$parts[1]??'','email'=>sanitize_email((string)($invoice['customer_email']??get_userdata((int)$row->user_id)->user_email)),'address_1'=>$a['line1']??'','address_2'=>$a['line2']??'','city'=>$a['city']??'','postcode'=>$a['postal_code']??'','country'=>$a['country']??'','state'=>$a['state']??''],'billing');
                $order->add_product($product,(int)$row->months,['subtotal'=>$row->amount/100,'total'=>$row->amount/100,'subtotal_tax'=>0,'total_tax'=>0,'taxes'=>['total'=>[],'subtotal'=>[]]]);
                $order->calculate_totals(false);$order->save();
                if((int)round((float)$order->get_total()*100)!==(int)$row->amount)throw new RuntimeException('order_amount_mismatch');
                if($wpdb->update($ledger,['order_id'=>$order->get_id(),'state'=>'order'],['invoice_id'=>$id])===false)throw new RuntimeException('order_mapping_failed');
            }else{
                if(!(int)$existing->order_id)throw new RuntimeException('order_mapping_requires_review');
                $order=wc_get_order((int)$existing->order_id);
                if(!$order||$order->get_meta('_fs_invoice_id')!==$id||(int)round((float)$order->get_total()*100)!==(int)$row->amount)throw new RuntimeException('order_mapping_invalid');
            }
            // In test mode do not publish paid Woo orders (avoid Eda/affiliate side effects).
            if(self::mode()){
                if(!$order->is_paid()){
                    $id=(int)$order->get_id();
                    $complete=static fn($status,$order_id)=>((int)$order_id===$id?'completed':$status);
                    add_filter('woocommerce_payment_complete_order_status',$complete,999,2);
                    try{$order->payment_complete($pi);}finally{remove_filter('woocommerce_payment_complete_order_status',$complete,999);}
                }
                if(!$order->is_paid())throw new RuntimeException('woo_payment_complete_failed');
                if($order->has_status('processing'))$order->update_status('completed','Stripe Billing: potvrzená úhrada virtuálního členství.');
                if(!$order->has_status('completed'))throw new RuntimeException('woo_completion_failed');
            }else{$order->add_order_note('Stripe TEST – nejedná se o skutečnou úhradu.');}
            self::update((int)$row->id,['paid_until'=>max((int)$row->paid_until,$end),'paid_from'=>(int)$row->paid_from?:$start]);
            if($wpdb->update($ledger,['state'=>'done'],['invoice_id'=>$id])===false)throw new RuntimeException('invoice_ledger_failed');
            if(!self::mode())update_option('fs_test_purchase_verified','yes',false);
            do_action('arc_premium_membership_changed',(int)$row->user_id);
        });
    }
    private static function hold_intent(string $pi,string $reason): void {
        if(!self::safe_id($pi,'pi_'))return;
        global $wpdb;$l=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::ledger().' WHERE intent_id=%s',$pi));
        if(!$l)return;$row=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.self::table().' WHERE id=%d AND live=%d',(int)$l->subscription_row,self::mode()));
        if(!$row)return;self::with_member($row,static function()use($row,$l,$reason){
            self::update((int)$row->id,['hold_access'=>1]);
            if($l->order_id&&($order=wc_get_order((int)$l->order_id)))$order->add_order_note('Stripe '.$reason.': přístup pozastaven; účetní doklad/refund ověř ručně.');
            do_action('arc_premium_membership_changed',(int)$row->user_id);
        });
    }
    public static function account(int $uid,int $pid): string {
        if($uid!==get_current_user_id())return '';
        $r=self::latest($uid,$pid);if(!$r)return '';
        wp_enqueue_style('fresh-subscriptions');
        $active=self::has_access($uid,$pid);
        $labels=['active'=>'Aktivní','trialing'=>'Zkušební období','past_due'=>'Platba po splatnosti','unpaid'=>'Neuhrazeno','canceled'=>'Ukončeno','incomplete'=>'Čeká na úhradu','incomplete_expired'=>'Platba vypršela','creating'=>'Připravuje se','checkout'=>'Čeká na úhradu','expired'=>'Platba vypršela','paused'=>'Pozastaveno'];
        $status=$r->hold_access?'Pozastaveno':($active?($r->cancel_at_end?'Dobíhá zaplacené období':'Aktivní'):($labels[$r->status]??'Neaktivní'));
        $period=[1=>'měsíc',6=>'6 měsíců',12=>'rok'][(int)$r->months]??((int)$r->months.' měs.');
        $h='<section class="fs-account"><header class="fs-account-head"><div><strong>Předplatné Premium</strong><small>'.self::price((int)$r->amount).' / '.esc_html($period).'</small></div><span class="fs-account-status'.($active?' is-active':'').'">'.esc_html($status).'</span></header><dl class="fs-account-data"><div><dt>Členem od</dt><dd>'.($r->paid_from?esc_html(wp_date('j. n. Y',(int)$r->paid_from)):'—').'</dd></div><div><dt>Zaplaceno do</dt><dd>'.($r->paid_until?esc_html(wp_date('j. n. Y',(int)$r->paid_until)):'—').'</dd></div><div><dt>Automatická obnova</dt><dd>'.($r->cancel_at_end||in_array($r->status,['canceled','incomplete_expired','expired'],true)?'Vypnuta':($r->subscription_id?'Zapnuta':'—')).'</dd></div></dl>';
        if($r->subscription_id&&!in_array($r->status,['canceled','incomplete_expired'],true)){
            $h.='<div class="fs-account-actions"><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="fs_manage"><input type="hidden" name="operation" value="portal">'.wp_nonce_field('fs_manage','_wpnonce',true,false).'<button class="fs-button fs-secondary">Spravovat platby</button></form>';
            if(!$r->cancel_at_end)$h.='<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="fs_manage"><input type="hidden" name="operation" value="cancel">'.wp_nonce_field('fs_manage','_wpnonce',true,false).'<button class="fs-button fs-secondary" type="submit">Zrušit automatickou obnovu</button></form>';
            $h.='</div>';
        }
        if(!self::mode())$h.='<small class="fs-account-test">Testovací členství – bez skutečné platby.</small>';
        return $h.'</section>';
    }
    public static function manage(): void {
        check_admin_referer('fs_manage');$uid=get_current_user_id();$r=self::latest($uid,self::product_id());if(!$uid||!$r||!$r->subscription_id)wp_die('Předplatné nenalezeno.');
        try{
            $operation=sanitize_key($_POST['operation']??'');
            if($operation==='cancel'){
                self::with_member($r,static function()use($r){
                    $sub=self::api('POST','subscriptions/'.$r->subscription_id,['cancel_at_period_end'=>'true']);
                    self::sync_status($r,$sub);
                });
            }elseif($operation==='portal'){
                $session=self::api('POST','billing_portal/sessions',['customer'=>$r->customer_id,'return_url'=>self::url()]);
                $url=(string)($session['url']??'');if(wp_parse_url($url,PHP_URL_SCHEME)!=='https'||wp_parse_url($url,PHP_URL_HOST)!=='billing.stripe.com')throw new RuntimeException('portal_invalid');
                wp_redirect($url,303,'Fresh Subscriptions');exit;
            }else throw new RuntimeException('operation_invalid');
        }catch(Throwable $e){self::log('manage',$e);wp_die('Změnu se nepodařilo potvrdit ve Stripe. Kontaktuj správce.');}
        wp_safe_redirect(self::url());exit;
    }
    public static function admin_summary(int $uid,int $pid): string {
        $r=self::latest($uid,$pid);if(!$r)return '<p>Bez automatického předplatného Fresh Subscriptions.</p>';
        return '<p>Stripe: '.esc_html($r->status).' · zaplaceno do '.esc_html($r->paid_until?wp_date('j. n. Y H:i',(int)$r->paid_until):'—').' · '.($r->cancel_at_end?'obnova vypnuta':'obnova zapnuta').($r->hold_access?' · přístup pozastaven po refundu/sporu':'').'</p>';
    }
    private static function log(string $where,Throwable $e): void {
        // Never log raw API responses, credentials or card/customer details.
        $message=$e->getMessage();if(!preg_match('/^[a-z0-9_]{1,100}$/D',$message))$message='internal_error';
        update_option('fs_last_error',['at'=>time(),'where'=>$where,'code'=>$message],false);
    }
    public static function save_settings(): void {
        if(!current_user_can('manage_woocommerce'))wp_die('Přístup zamítnut.');check_admin_referer('fs_settings');
        $mode=($_POST['mode']??'')==='live'?'live':'test';$old=self::mode();
        if($mode==='test'&&$old===1){
            global $wpdb;
            if($wpdb->get_var("SELECT id FROM ".self::table()." WHERE live=1 AND (paid_until>".time()." OR status NOT IN ('canceled','incomplete_expired','expired')) LIMIT 1"))wp_die('Nelze přepnout do TEST: existují živá předplatná nebo rozpracované objednávky.');
        }
        if(($mode==='live'?1:0)!==$old)update_option('fs_enabled','no',false);
        update_option('fs_mode',$mode,false);
        update_option('fs_test_user',absint($_POST['test_user']??0),false);
        if(!class_exists('ARC_Premium'))update_option('fs_product_id',absint($_POST['product_id']??0),false);
        foreach(['key','webhook'] as $name){
            $value=trim(sanitize_text_field(wp_unslash($_POST[$name]??'')));
            if($value!==''){
                update_option('fs_'.$mode.'_'.$name,$value,false);update_option('fs_webhook_verified_'.self::mode(),'no',false);
            }
        }
        update_option('fs_enabled',(($mode==='live'?1:0)===$old&&!empty($_POST['enabled']))?'yes':'no',false);
        if(!empty($_POST['test'])){
            try{self::api('GET','balance');update_option('fs_last_test','Stripe API OK',false);}catch(Throwable $e){self::log('test',$e);update_option('fs_last_test','Stripe API neodpovědělo úspěšně',false);}
        }
        wp_safe_redirect(admin_url('admin.php?page=fresh-subscriptions'));exit;
    }
    public static function reconcile(): void {
        if(!current_user_can('manage_woocommerce'))wp_die('Přístup zamítnut.');check_admin_referer('fs_reconcile');
        $id=sanitize_text_field(wp_unslash($_POST['invoice']??''));if(!self::safe_id($id,'in_'))wp_die('Neplatné ID.');
        try{self::paid_invoice($id);}catch(Throwable $e){self::log('reconcile',$e);wp_die('Synchronizace se nezdařila. Zkontroluj diagnostiku a mapování objednávky.');}
        wp_safe_redirect(admin_url('admin.php?page=fresh-subscriptions'));exit;
    }
    public static function admin(): void {
        if(!current_user_can('manage_woocommerce'))return;
        global $wpdb;$pid=self::product_id();$mode=self::mode()?'live':'test';
        echo '<div class="wrap"><h1>Fresh Subscriptions</h1><p>Stripe Billing řídí pravidelné platby. WooCommerce objednávky vznikají až po potvrzené úhradě. Pouze CZK a netaxovaný virtuální jednoduchý produkt.</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="fs_settings">';wp_nonce_field('fs_settings');
        echo '<p><label>Režim <select name="mode"><option value="test" '.selected($mode,'test',false).'>TEST</option><option value="live" '.selected($mode,'live',false).'>LIVE</option></select></label> Při změně režimu nejdřív ulož a až potom doplň klíče příslušného režimu.</p>';
        echo '<p><label>Testovací účet – WP ID <input type="number" min="0" name="test_user" value="'.absint(get_option('fs_test_user',0)).'"></label> V režimu TEST mohou objednat jen správci a tento účet.</p>';
        if(!class_exists('ARC_Premium'))echo '<p>Produkt ID <input type="number" name="product_id" value="'.$pid.'"></p>';
        else echo '<p>Produkt z Fresh Community Premium: #'.$pid.'</p>';
        echo '<p><label>Stripe API klíč (nepovinný, pokud funguje klíč z Woo Stripe) <input name="key" type="password" autocomplete="new-password" size="45"></label> '.(self::valid_key()?'Dostupný':'Chybí').'</p><p><label>Webhook signing secret <input name="webhook" type="password" autocomplete="new-password" size="45"></label> '.(self::option('webhook')?'Uložen':'Chybí').'</p><p><label><input type="checkbox" name="enabled" '.checked(get_option('fs_enabled','no'),'yes',false).'> Povolit nové objednávky v tomto režimu</label></p><button class="button button-primary">Uložit</button> <button class="button" name="test" value="1">Uložit a ověřit Stripe API</button></form>';
        echo '<h2>Webhook a diagnostika</h2><p>Stripe Dashboard → Webhooks: <code>'.esc_html(rest_url('fresh-subscriptions/v1/stripe')).'</code></p><p>Události: invoice.paid, invoice.payment_failed, customer.subscription.created, customer.subscription.updated, customer.subscription.deleted, charge.refunded, charge.dispute.created. Webhook musí být nastaven pro stejný režim a účet jako API klíč. V Stripe nakonfiguruj zákaznický portál pouze pro aktualizaci platební metody a správu plateb, bez změn tarifů. TEST objednávku lze zahájit před prvním webhookem; LIVE vyžaduje dříve úspěšnou TEST úhradu a její zpracování do WooCommerce.</p><p>Ověřený webhook: '.(get_option('fs_webhook_verified_'.self::mode())==='yes'?'Ano':'Ne').' · Prodej připraven: '.(self::ready($pid)?'Ano':'Ne').' · '.esc_html((string)get_option('fs_last_test','')).'</p>';
        $err=get_option('fs_last_error',[]);if($err)echo '<p>Poslední chyba: '.esc_html(wp_date('j. n. H:i:s',(int)$err['at']).' '.$err['where'].' '.$err['code']).'</p>';
        echo '<h2>Synchronizace úhrady</h2><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="fs_reconcile">';wp_nonce_field('fs_reconcile');echo '<input name="invoice" placeholder="in_..." required><button class="button">Načíst potvrzenou úhradu</button></form>';
        $rows=$wpdb->get_results($wpdb->prepare('SELECT * FROM '.self::table().' WHERE live=%d ORDER BY id DESC LIMIT 100',self::mode()));echo '<h2>Předplatitelé (posledních 100)</h2><table class="widefat striped"><thead><tr><th>Účet</th><th>Stav</th><th>Období</th><th>Cena</th><th>Zaplaceno do</th><th>Stripe ID</th></tr></thead><tbody>';
        foreach($rows as $r)echo '<tr><td>#'.(int)$r->user_id.'</td><td>'.esc_html($r->status).($r->hold_access?' / blokace':'').'</td><td>'.(int)$r->months.' měs.</td><td>'.self::price((int)$r->amount).'</td><td>'.esc_html($r->paid_until?wp_date('j. n. Y H:i',(int)$r->paid_until):'—').'</td><td>'.esc_html((string)$r->subscription_id).'</td></tr>';
        echo '</tbody></table><h2>Nedokončené mapování objednávek</h2>';
        $bad=$wpdb->get_results($wpdb->prepare('SELECT l.* FROM '.self::ledger().' l INNER JOIN '.self::table().' s ON s.id=l.subscription_row WHERE s.live=%d AND l.state<>%s LIMIT 100',self::mode(),'done'));
        foreach($bad as $b)echo '<p>'.esc_html($b->invoice_id).' → objednávka #'.(int)$b->order_id.' · '.esc_html($b->state).'</p>';
        echo '<p>Pokud je ID objednávky 0, nejprve ověř existující objednávku. Plugin záměrně nevytvoří druhou při nejistém výsledku. Refundy, spory a opravy dokladů spravuj ručně ve Stripe a účetnictví.</p></div>';
    }
}
register_activation_hook(__FILE__,[Fresh_Subscriptions::class,'install']);
add_action('plugins_loaded',[Fresh_Subscriptions::class,'boot'],20);
