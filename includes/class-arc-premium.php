<?php
defined('ABSPATH') || exit;
/** One paid membership for the Premium page hierarchy. WooCommerce owns all payments. */
final class ARC_Premium {
    private const PRODUCT='arc_premium_product_id';
    private const ROOT='arc_premium_root_id';
    private static array $paid_cache=[];
    public static function boot(): void {
        add_action('admin_menu',[self::class,'menu'],31);
        add_action('arc_member_panel_premium',[self::class,'member_panel']);
        add_action('admin_post_arc_premium_override',[self::class,'save_override']);
        add_shortcode('ar_premium_membership',[self::class,'membership_shortcode']);
        add_action('admin_post_arc_premium_save',[self::class,'save']);
        add_action('admin_enqueue_scripts',[self::class,'admin_assets']);
        add_action('template_redirect',[self::class,'protect'],0);
        add_filter('rest_pre_dispatch',[self::class,'rest_guard'],9,3);
        add_filter('rest_page_query',[self::class,'exclude_rest'],10,2);
        add_filter('rest_post_search_query',[self::class,'exclude_rest'],10,2);
        add_action('pre_get_posts',[self::class,'exclude_search']);
        add_filter('wp_robots',[self::class,'robots']);
        add_filter('woocommerce_add_to_cart_validation',[self::class,'validate_purchase'],10,3);
    }
    public static function root_id(): int {
        $id=absint(get_option(self::ROOT,0));
        if($id && get_post_type($id)==='page')return $id;
        $p=get_page_by_path('premium',OBJECT,'page');
        return $p instanceof WP_Post?(int)$p->ID:0;
    }
    public static function root_url(): string {
        $id=self::root_id();return $id?(string)get_permalink($id):home_url('/premium/');
    }
    private static function enabled(): bool {
        return self::root_id()>0 && (ARC_Config::enabled('show_premium') || absint(get_option(self::ROOT,0))>0);
    }
    public static function product_id(): int {
        $id=absint(get_option(self::PRODUCT,0));
        if($id)return $id; // An invalid explicit setting must never silently sell another product.
        $p=get_page_by_path('adrenaline-live-predplatne',OBJECT,'product');
        return $p instanceof WP_Post?(int)$p->ID:0;
    }
    public static function product() {
        return function_exists('wc_get_product')&&self::product_id()?wc_get_product(self::product_id()):false;
    }
    /** Automatic renewals are owned by WooCommerce Subscriptions + compatible Stripe gateway. */
    public static function monthly_product($p): bool {
        return $p && class_exists('WC_Subscriptions_Product') && function_exists('wcs_get_users_subscriptions')
            && $p->is_type('subscription') && WC_Subscriptions_Product::is_subscription($p)
            && (string)WC_Subscriptions_Product::get_period($p)==='month'
            && (int)WC_Subscriptions_Product::get_interval($p)===1
            && (int)WC_Subscriptions_Product::get_trial_length($p)===0
            && (float)WC_Subscriptions_Product::get_sign_up_fee($p)===0.0
            && (int)WC_Subscriptions_Product::get_length($p)===0 && $p->is_virtual();
    }
    public static function sale_ready(): bool {
        $p=self::product();
        if(class_exists('Fresh_Subscriptions'))return Fresh_Subscriptions::ready(self::product_id());
        $stripe=(array)get_option('woocommerce_stripe_settings',[]);
        return self::monthly_product($p) && $p->get_status()==='publish' && $p->is_purchasable()
            && (float)$p->get_price()>0 && ($stripe['enabled']??'')==='yes'
            && class_exists('WC_Stripe_API') && get_option('woocommerce_subscriptions_turn_off_automatic_payments','no')!=='yes';
    }
    /** Operator enables new sales only after verifying checkout, services and old billing. */
    public static function sales_enabled(): bool {
        return get_option('arc_premium_sales_enabled','no')==='yes'
            && (!class_exists('ALF_Plugin') || get_option('arc_premium_legacy_verified','no')==='yes');
    }
    /** True only for actual active paid subscription, not legacy pilot entitlement filters. */
    public static function has_membership(int $uid): bool {
        if($uid<1 || !get_userdata($uid) || !ARC_Access::member($uid) || get_user_meta($uid,'_arc_community_suspended',true))return false;
        if(array_key_exists($uid,self::$paid_cache))return self::$paid_cache[$uid];
        $override=get_user_meta($uid,'_arc_premium_override',true);
        if(is_array($override)){
            if(($override['mode']??'')==='block')return self::$paid_cache[$uid]=false;
            if(($override['mode']??'')==='grant' && (empty($override['until']) || (int)$override['until']>time()))return self::$paid_cache[$uid]=true;
        }
        $id=self::product_id();
        $paid=class_exists('Fresh_Subscriptions')&&Fresh_Subscriptions::has_access($uid,$id);
        if(!$paid && $id && function_exists('wcs_get_users_subscriptions')){
            foreach(wcs_get_users_subscriptions($uid) as $subscription){
                if(!is_object($subscription) || !in_array($subscription->get_status(),['active','pending-cancel'],true))continue;
                $end=(int)$subscription->get_time('end');
                if($end>0 && $end<=time())continue;
                if($subscription->get_status()==='pending-cancel' && !$end)continue;
                foreach($subscription->get_items() as $item){
                    if((int)$item->get_product_id()===$id || (int)$item->get_variation_id()===$id){$paid=true;break 2;}
                }
            }
        }
        // Keep existing legacy customers' already-paid access, without initiating old billing.
        if(!$paid && class_exists('ALF_Plugin') && method_exists(ALF_Plugin::instance(),'get_entitlement')){
            $legacy=ALF_Plugin::instance()->get_entitlement($uid);
            $paid=$legacy && in_array(($legacy->status??''),['active','pending-cancel'],true)
                && !empty($legacy->access_until) && strtotime($legacy->access_until.' UTC')>=time();
        }
        return self::$paid_cache[$uid]=(bool)$paid;
    }
    public static function can_open(int $uid): bool {
        return $uid>0 && (user_can($uid,'manage_options') || self::has_membership($uid));
    }
    public static function is_child(int $id): bool {
        $root=self::root_id();
        return $root>0 && $id>0 && $id!==$root && get_post_type($id)==='page'
            && in_array($root,array_map('intval',get_post_ancestors($id)),true);
    }
    private static function private_response(): void {
        if(!defined('DONOTCACHEPAGE'))define('DONOTCACHEPAGE',true);
        do_action('litespeed_control_set_nocache','Fresh Community Premium');
        nocache_headers();
    }
    public static function protect(): void {
        if(!self::enabled() || !is_page())return;
        $id=(int)get_queried_object_id();
        if($id!==self::root_id() && !self::is_child($id))return;
        self::private_response();
        if(self::is_child($id) && !self::can_open(get_current_user_id())){
            wp_safe_redirect(self::root_url(),302,'Fresh Community Premium');exit;
        }
    }
    public static function robots(array $robots): array {
        if(self::enabled() && is_page() && self::is_child((int)get_queried_object_id())){
            unset($robots['index']);$robots['noindex']=true;
        }
        return $robots;
    }
    private static function child_ids(): array {
        $pages=get_pages(['child_of'=>self::root_id(),'post_status'=>['publish','private','draft','pending','future']]);
        return array_map(static fn($p)=>(int)$p->ID,(array)$pages);
    }
    public static function rest_guard($result,WP_REST_Server $server,WP_REST_Request $request) {
        if(!self::enabled() || is_wp_error($result))return $result;
        if(in_array($request->get_route(),['/wp/v2/pages','/wp/v2/search'],true) && self::can_open(get_current_user_id()))self::private_response();
        if(preg_match('~^/wp/v2/pages/(\d+)(?:/|$)~',$request->get_route(),$m) && self::is_child((int)$m[1])){
            self::private_response();
            if(!self::can_open(get_current_user_id()))return new WP_Error('arc_premium_required','Tato stránka je součástí Premium.',['status'=>403]);
        }
        return $result;
    }
    public static function exclude_rest(array $args,$request): array {
        if(self::enabled()&&!self::can_open(get_current_user_id())){
            $excluded=self::child_ids();
            $args['post__not_in']=array_values(array_unique(array_merge((array)($args['post__not_in']??[]),$excluded)));
            // WP_Query prioritises post__in over post__not_in; prevent explicit include bypass.
            if(!empty($args['post__in']))$args['post__in']=array_values(array_diff(array_map('intval',(array)$args['post__in']),$excluded))?:[0];
        }
        return $args;
    }
    public static function exclude_search(WP_Query $query): void {
        if(is_admin() || !$query->is_main_query() || (!$query->is_search()&&!$query->is_feed()) || !self::enabled() || self::can_open(get_current_user_id()))return;
        $query->set('post__not_in',array_values(array_unique(array_merge((array)$query->get('post__not_in'),self::child_ids()))));
    }
    public static function validate_purchase($valid,$product_id,$quantity): bool {
        if(!$valid || !self::enabled() || (int)$product_id!==self::product_id())return (bool)$valid;
        if(class_exists('Fresh_Subscriptions')){wc_add_notice('Členství objednej přímo na stránce Premium.','error');return false;}
        if((int)$quantity!==1){wc_add_notice('Objednej pouze jedno členství Premium.','error');return false;}
        if(self::has_membership(get_current_user_id())){wc_add_notice('Premium již máš aktivní. Spravuj své předplatné v účtu.','error');return false;}
        if(!self::sale_ready()||!self::sales_enabled()){wc_add_notice('Měsíční předplatné zatím není připravené k objednání.','error');return false;}
        return true;
    }
    public static function member_panel(int $uid): void {
        if(!current_user_can('manage_options')||!current_user_can('edit_user',$uid))return;
        $override=get_user_meta($uid,'_arc_premium_override',true);$override=is_array($override)?$override:[];
        echo '<h3>Premium – '.(self::has_membership($uid)?'Aktivní':'Neaktivní').'</h3>';
        if(class_exists('Fresh_Subscriptions'))echo Fresh_Subscriptions::admin_summary($uid,self::product_id());
        echo '<p>Ruční oprávnění nemění platby ani souhlas s automatickou obnovou.</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="arc_premium_override"><input type="hidden" name="user_id" value="'.$uid.'">';
        wp_nonce_field('arc_premium_override_'.$uid);
        echo '<label>Režim <select name="mode">';
        foreach(['auto'=>'Podle předplatného','grant'=>'Ručně povolit','block'=>'Ručně zablokovat'] as $k=>$label)echo '<option value="'.$k.'" '.selected($override['mode']??'auto',$k,false).'>'.esc_html($label).'</option>';
        echo '</select></label> <label>Platnost ručního přístupu do <input type="date" name="until" value="'.esc_attr(!empty($override['until'])?wp_date('Y-m-d',(int)$override['until']-1):'').'"></label> <label>Důvod <input name="reason" maxlength="200" required></label> <button class="button button-primary">Uložit</button></form><p>Prázdné datum = bez omezení. Poslední změna: '.esc_html((string)($override['reason']??'')).'</p>';
    }
    public static function save_override(): void {
        $uid=absint($_POST['user_id']??0);
        if(!$uid||!get_userdata($uid)||!current_user_can('manage_options')||!current_user_can('edit_user',$uid))wp_die('Přístup zamítnut.','',['response'=>403]);
        check_admin_referer('arc_premium_override_'.$uid);
        $mode=sanitize_key($_POST['mode']??'');$reason=sanitize_text_field(wp_unslash($_POST['reason']??''));
        if(!in_array($mode,['auto','grant','block'],true)||$reason==='')wp_die('Neplatné nastavení.');
        $date=sanitize_text_field(wp_unslash($_POST['until']??''));$until=0;
        if($mode==='grant'&&$date!==''){
            $d=DateTimeImmutable::createFromFormat('!Y-m-d',$date,wp_timezone());
            if(!$d||$d->format('Y-m-d')!==$date)wp_die('Neplatné datum.');
            $until=$d->modify('+1 day')->getTimestamp();if($until<=time())wp_die('Datum již uplynulo.');
        }
        $old=get_user_meta($uid,'_arc_premium_override',true);
        $record=['mode'=>$mode,'until'=>$until,'reason'=>$reason,'by'=>get_current_user_id(),'at'=>time()];
        update_user_meta($uid,'_arc_premium_override',$record);
        add_user_meta($uid,'_arc_premium_audit',['previous'=>$old,'new'=>$record]);
        do_action('arc_premium_membership_changed',$uid);
        wp_safe_redirect(ARC_Member_Panel::url($uid,'premium'));exit;
    }
    public static function membership_shortcode(): string {
        if(!is_user_logged_in())return '<p>Pro správu Premium se přihlas.</p>';
        self::private_response();$uid=get_current_user_id();
        $h='<div class="arc-premium-membership"><strong>Premium: '.(self::has_membership($uid)?'aktivní':'neaktivní').'</strong>';
        if(class_exists('Fresh_Subscriptions'))$h.=Fresh_Subscriptions::account($uid,self::product_id());
        return $h.'</div>';
    }
    public static function menu(): void {
        if(ARC_Config::enabled('show_premium')||self::root_id())
            add_submenu_page('ar-community','Premium','Premium','manage_options','arc-premium-settings',[self::class,'settings']);
    }
    public static function admin_assets(string $hook): void {
        if(isset($_GET['page']) && $_GET['page']==='arc-premium-settings' && function_exists('WC')){
            wp_enqueue_script('wc-enhanced-select');wp_enqueue_style('woocommerce_admin_styles');
        }
    }
    public static function save(): void {
        if(!current_user_can('manage_options'))wp_die('Nedostatečná oprávnění.');
        check_admin_referer('arc_premium_settings');
        $id=absint($_POST['product_id']??0);$root=absint($_POST['root_id']??0);
        if($id && (!function_exists('wc_get_product') || !wc_get_product($id) || get_post_type($id)!=='product'))wp_die('Vyber platný produkt WooCommerce.');
        if($root && get_post_type($root)!=='page')wp_die('Vyber platnou stránku.');
        update_option(self::PRODUCT,$id,false);update_option(self::ROOT,$root,false);
        update_option('arc_premium_legacy_verified',!empty($_POST['legacy_verified'])?'yes':'no',false);
        update_option('arc_premium_sales_enabled',!empty($_POST['sales_enabled'])?'yes':'no',false);
        // Explicit admin action; preserve all historical application data.
        if(!empty($_POST['disable_pilots'])){
            update_option('arj_pilot_free','no',false);update_option('ark_pilot_free','no',false);
        }
        wp_safe_redirect(admin_url('admin.php?page=arc-premium-settings&updated=1'));exit;
    }
    public static function settings(): void {
        if(!current_user_can('manage_options'))wp_die('Nedostatečná oprávnění.');
        $p=self::product();$stripe=(array)get_option('woocommerce_stripe_settings',[]);
        echo '<div class="wrap"><h1>Fresh Community – Premium</h1><p>Jeden produkt, jedno měsíční členství, všechny podstránky vybrané stránky Premium. Platby a obnovy spravuje Fresh Subscriptions / Stripe Billing nebo existující WooCommerce Subscriptions.</p>';
        if(isset($_GET['updated']))echo '<div class="notice notice-success"><p>Nastavení uloženo.</p></div>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="arc_premium_save">';
        wp_nonce_field('arc_premium_settings');
        echo '<table class="form-table"><tr><th>Stránka Premium</th><td>';
        wp_dropdown_pages(['name'=>'root_id','selected'=>self::root_id(),'show_option_none'=>'Automaticky: /premium/','option_none_value'=>0,'post_status'=>'publish']);
        echo '<p class="description">Samotná stránka je veřejná. Všechny její potomky chráníme podle členství.</p></td></tr><tr><th>Produkt předplatného</th><td>';
        if(function_exists('WC')){
            echo '<select class="wc-product-search" name="product_id" style="width:360px" data-placeholder="Vyhledat produkt" data-action="woocommerce_json_search_products" data-allow_clear="true"><option value=""></option>';
            if($p)echo '<option value="'.(int)$p->get_id().'" selected>'.esc_html($p->get_name().' (#'.$p->get_id().')').'</option>';
            echo '</select>';
        }else echo '<input type="number" name="product_id" min="0" value="'.(int)self::product_id().'">';
        echo '<p class="description">Pro Fresh Subscriptions použij jednoduchý virtuální produkt, základní měsíční cena 150 Kč. Pro starý WCS režim použij produkt typu předplatné. Cenu a podmínky upravuje WooCommerce.</p></td></tr><tr><th>Staré piloty</th><td><label><input type="checkbox" name="disable_pilots" value="1" checked> Vypnout bezplatný pilot jídelníčku a kalkulačky</label><p class="description">Nevymaže žádná data. Veřejný režim samotné kalkulačky tím není měněn.</p></td></tr></table>';
        echo '<h2>Spuštění objednávek</h2><p><label><input type="checkbox" name="sales_enabled" value="1" '.checked(get_option('arc_premium_sales_enabled','no'),'yes',false).'> Zpřístupnit objednávky nového Premium členství</label></p>';
        if(class_exists('ALF_Plugin'))echo '<p><label><input type="checkbox" name="legacy_verified" value="1" '.checked(get_option('arc_premium_legacy_verified','no'),'yes',false).'> Ověřil/a jsem, že původní Adrenaline Live billing nevytváří druhé předplatné pro tento produkt.</label></p><p>Starý plugin může nadále zajišťovat dříve sjednané platby. Nepřepínej jeho webhooky bez kontroly.</p>';
        echo '<p class="description">Nejdřív zapni v testovacím režimu, ověř objednávku i obnovu, poté aktivuj živé platby. Do té doby mají existující předplatitelé svůj přístup.</p>';
        submit_button('Uložit Premium');echo '</form><h2>Kontrola připravenosti prodeje</h2><table class="widefat striped" style="max-width:760px"><tbody>';
        foreach(['Fresh Subscriptions nebo WooCommerce Subscriptions'=>class_exists('Fresh_Subscriptions')||function_exists('wcs_get_users_subscriptions'),'Prodej připraven podle lokálních kontrol'=>self::sale_ready(),'Nové objednávky povoleny'=>self::sales_enabled()] as $label=>$ok)echo '<tr><th>'.esc_html($label).'</th><td>'.($ok?'Ano':'Ne').'</td></tr>';
        echo '</tbody></table><p>Režim Stripe: '.esc_html(($stripe['testmode']??'')==='yes'?'TEST':'LIVE / ověř v nastavení brány').'. Skutečnou platbu, automatickou obnovu, webhooky a zrušení je nutné otestovat na webu. V nastavení produktu omez počet aktivních předplatných na jedno.</p><p>V LiteSpeed Cache vyluč /premium/ a všechny podstránky; po instalaci vymaž starou cache. Samostatná REST/AJAX rozhraní aplikací musí používat <code>ARC_Premium::has_membership($uid)</code>.</p></div>';
    }
    public static function catalog(): array {
        if(!ARC_Config::legacy_site())return [];
        return [
            ['key'=>'ar-jidelnicek','label'=>'Buď FIT','description'=>'Sedm dní inspirace pro aktivní život.','status'=>'planned','url'=>home_url('/premium/jidelnicek/'),'image'=>home_url('/wp-content/uploads/2025/05/food-fitness-68275c4f63e02.jpg')],
            ['key'=>'ar-hory','label'=>'Adrenaline Hory','description'=>'Každodenní sněhové zpravodajství z hor.','status'=>'planned','url'=>home_url('/premium/hory/')],
            ['key'=>'ar-kalkulacka','label'=>'Energetická kalkulačka','description'=>'Orientační energetická potřeba a BMI.','status'=>'planned','url'=>home_url('/premium/kalkulacka/')],
        ];
    }
    public static function apps(): array {
        $apps=apply_filters('arc_premium_apps',self::catalog());$out=[];
        foreach((array)$apps as $app){
            if(!is_array($app))continue;$key=sanitize_key((string)($app['key']??''));if(!$key)continue;
            // Keep legacy app registrations but do not market the old pilot as Buď FIT.
            if($key==='ar-jidelnicek'){
                $app['label']='Buď FIT';$app['image']=home_url('/wp-content/uploads/2025/05/food-fitness-68275c4f63e02.jpg');
                $app['description']='Sedm dní inspirace pro aktivní život.';
                if(!defined('AR_BUD_FIT_VERSION'))$app['status']='planned';
            }
            $out[$key]=$app;
        }
        return array_values($out);
    }
    public static function access(int $uid): array {
        $paid=self::has_membership($uid);$apps=self::apps();$scopes=[];
        if($paid){
            $scopes=['ar-jidelnicek','ar-kalkulacka','ar-hory'];
            foreach($apps as $app)$scopes[]=sanitize_key((string)$app['key']);
            $scopes=apply_filters('arc_premium_entitlements',$scopes,$uid);
        }elseif(!self::enabled())$scopes=apply_filters('arc_premium_entitlements',[],$uid);
        return ['enabled'=>$paid || (!self::enabled()&&!empty($scopes)),'paid'=>$paid,'entitlements'=>array_values(array_unique(array_filter((array)$scopes,'is_string'))),
            'provider'=>'woocommerce_subscriptions_or_legacy_read_only','apps'=>$apps,
            'message'=>'Jedno členství pro všechny aplikace Premium.'];
    }
    /** Marketing only: no changes to payment initiation, permissions or member dashboard. */
    private static function marketing(array $apps,$product,bool $ready,int $uid): string {
        $account=function_exists('wc_get_page_permalink')?wc_get_page_permalink('myaccount'):wp_login_url();
        $monthly=$product && $product->get_status()==='publish'?(float)$product->get_price():0;
        $h='<div class="arc-premium-market"><header class="arc-market-hero"><div><span class="arc-market-kicker">ADRENALINE LIVE PREMIUM</span><h1>Pojď se bavit. Pojď pomáhat.</h1><p>Každý den něco užitečného pro aktivní život. V mobilu, na horách i doma. Společně tvoříme nástroje, které dávají smysl.</p>';
        if($monthly>0)$h.='<p class="arc-market-price">Od <strong>'.wp_kses_post(wc_price($monthly)).'</strong> za měsíc</p>';
        $h.='<div class="arc-market-actions"><a class="arc-premium-link" href="#arc-premium-order">Vybrat členství</a><a class="arc-market-secondary" href="'.esc_url(home_url('/proc-adrenaline-live-premium/')).'">Proč Premium?</a></div></div><img src="'.esc_url(home_url('/wp-content/uploads/2025/05/food-fitness-68275c4f63e02.jpg')).'" alt="" loading="eager" decoding="async"></header>';
        $h.='<section class="arc-market-apps"><h2>Co tě čeká v Premium?</h2><p>Užitečné aplikace pro každý den, nejen pro sportovce.</p><div class="arc-premium-grid">';
        $copy=['ar-jidelnicek'=>'Nápady na zdravé jídlo na sedm dní dopředu. Podle tvého režimu a chutí, bez vykazování každého sousta.','ar-hory'=>'Každodenní zprávy z hor a přehled lyžařských areálů. Zjisti, kam vyrazit za zimními zážitky.','ar-kalkulacka'=>'Orientační přehled energetické potřeby těla. Základní kalkulačku můžeš využít i bez Premium.'];
        foreach($apps as $app){
            $key=(string)($app['key']??'');$available=($app['status']??'')==='available'&&!empty($app['url']);
            $h.='<article class="arc-premium-card">';
            if(!empty($app['image']))$h.='<img class="arc-premium-image" src="'.esc_url($app['image']).'" alt="" loading="lazy" decoding="async">';
            else $h.='<div class="arc-market-art" aria-hidden="true">'.($key==='ar-kalkulacka'?'<svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="2.4"><rect x="14" y="6" width="36" height="52" rx="6"/><path d="M22 15h20v10H22zM23 34h6m-3-3v6m12-3h6M23 46h6m9-3 6 6m0-6-6 6"/></svg>':'<svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="2.4"><path d="m4 53 20-30 8 12L43 13l17 40zM19 30l5 6 5-6M37 24l6 6 5-6"/></svg>').'</div>';
            $h.='<div class="arc-premium-card-body"><small>'.($available?($key==='ar-kalkulacka'?'K DISPOZICI I ZDARMA':'K DISPOZICI'):'PŘIPRAVUJEME').'</small><h3>'.esc_html((string)($app['label']??'')).'</h3><p>'.esc_html($copy[$key]??(string)($app['description']??'')).'</p></div></article>';
        }
        $h.='</div></section><div class="arc-market-promise"><article><span>01 / SPOLEČNĚ TVOŘÍME</span><h3>Každý měsíc něco nového</h3><p>Chceme přidávat nové aplikace každý měsíc. Mapy aquaparků, zoo nebo něco úplně jiného? Napiš nám svůj nápad přes Zpětnou vazbu. O dalším vývoji rozhodujeme společně.</p></article><article><span>02 / POŘÁD PO RUCE</span><h3>Adrenaline Live v mobilu</h3><p>Čerstvé informace, přátelé, události a inspirace na jednom místě. Nejde o výkony, ale o zážitky a vztahy.</p><a href="'.esc_url(home_url('/proc-adrenaline-live/')).'">Poznat Adrenaline Live →</a></article></div>';
        $h.='<section id="arc-premium-order" class="arc-premium-offer arc-market-order"><div><span class="arc-market-kicker">VYBER SI SVÉ ČLENSTVÍ</span><h2>Jedno členství. Všechny prémiové aplikace.</h2><p>Vyber si období. Automatickou obnovu můžeš zrušit; přístup ti zůstane do konce zaplaceného období.</p>';
        if(!$uid && $monthly>0 && class_exists('Fresh_Subscriptions')){
            $minor=(int)round($monthly*100);
            $h.='<div class="arc-market-plans">';
            foreach([1=>['1 měsíc','Standardní cena'],6=>['6 měsíců','Zvýhodnění 15 %'],12=>['12 měsíců','Zvýhodnění 30 %']] as $months=>$plan){
                $h.='<div><strong>'.esc_html($plan[0]).'</strong><small>'.esc_html($plan[1]).'</small><b>'.wp_kses_post(wc_price(Fresh_Subscriptions::amount($minor,$months)/100)).'</b></div>';
            }
            $h.='</div>';
        }
        if($ready && class_exists('Fresh_Subscriptions')){
            if($uid)$h.=Fresh_Subscriptions::offer(self::product_id());
            else $h.='<p>Účet je zdarma. Po vytvoření účtu se vrať do Premium a dokonči výběr předplatného.</p><div class="arc-market-actions"><a class="arc-premium-link" href="'.esc_url($account).'">Vytvořit účet zdarma</a><a class="arc-market-secondary" href="'.esc_url(wp_login_url(self::root_url())).'">Už mám účet – přihlásit se</a></div>';
        }elseif($ready && $product){
            $h.='<p>Automatická měsíční obnova.</p><a class="arc-premium-link" href="'.esc_url($product->get_permalink()).'">Vybrat Premium →</a>';
        }else $h.='<p class="arc-premium-muted">Objednávky zatím nejsou dostupné. Do komunity se můžeš přidat i bez předplatného.</p>';
        $h.='</div></section><section class="arc-market-free"><div><h2>Chceš se nejdřív rozkoukat?</h2><p>Adrenaline Live je komunita zdarma. Sdílej zážitky, najdi parťáky a buď u toho, co tvoříme. Premium je dobrovolné rozšíření.</p></div><a class="arc-market-secondary" href="'.esc_url($uid?home_url('/app/'):$account).'">'.($uid?'Otevřít komunitu':'Přidat se zdarma').'</a></section></div>';
        return $h;
    }
    public static function render(): string {
        wp_enqueue_style('arc-premium',ARC_URL.'assets/premium.css',[],ARC_VERSION);
        $uid=get_current_user_id();$paid=self::has_membership($uid);$preview=!$paid && $uid && user_can($uid,'manage_options');
        $apps=array_values(array_filter(self::apps(), static fn($app)=>($app['key']??'')!=='ar-kalkulacka'));$p=self::product();$ready=self::sale_ready()&&self::sales_enabled();
        $out='<section class="arc-premium-hub arc-premium-v2">';
        if(!$paid && class_exists('Fresh_Subscriptions') && method_exists('Fresh_Subscriptions','return_panel')){
            $panel=Fresh_Subscriptions::return_panel(self::product_id());
            if($panel!=='')return $out.$panel.'</section>';
        }
        if(!$paid&&!$preview){
            if(ARC_Config::legacy_site())return $out.self::marketing($apps,$p,$ready,$uid).'</section>';
            $out.='<div class="arc-premium-intro"><span>ADRENALINE LIVE PREMIUM</span><h1>Pojď se bavit. Pojď pomáhat.</h1><p>Tvoříme komunitu a užitečné služby pro aktivní život. Společně rozhodujeme, co vznikne příště.</p></div><div class="arc-premium-offer"><div><h2>Jedno členství. Všechny aplikace.</h2><p>Inspirace pro každý den, informace z hor a další možnosti podle potřeb komunity.</p>';
            if($ready && class_exists('Fresh_Subscriptions')){
                $out.=Fresh_Subscriptions::offer(self::product_id());
            }elseif($ready){
                $out.='<div class="arc-premium-price">'.wp_kses_post(wc_price((float)wc_get_price_to_display($p))).'<small> / měsíc</small></div><p>Automatické měsíční obnovení. Předplatné spravuješ ve svém účtu.</p><a class="arc-premium-link" href="'.esc_url($p->get_permalink()).'">Stát se členem Premium →</a>';
            }else $out.='<p class="arc-premium-muted">Předplatné právě připravujeme. Objednávka zatím není dostupná.</p>';
            return $out.'</div></div></section>';
        }
        $out.='<div class="arc-premium-intro"><span>ADRENALINE LIVE PREMIUM</span><h1>Více možností pro aktivní život</h1><p>Všechny aplikace na jednom místě.</p>';
        if($preview)$out.='<p class="arc-premium-preview">Náhled administrátora – placené členství není aktivní.</p>';
        if($paid && !class_exists('Fresh_Subscriptions') && function_exists('wc_get_account_endpoint_url'))$out.='<a class="arc-premium-manage" href="'.esc_url(wc_get_account_endpoint_url('subscriptions')).'">Spravovat předplatné →</a>';
        $out.='</div><div class="arc-premium-grid">';
        foreach($apps as $app){
            $available=($app['status']??'')==='available'&&!empty($app['url']);
            $out.='<article class="arc-premium-card">';
            if(!empty($app['image']))$out.='<img class="arc-premium-image" src="'.esc_url($app['image']).'" alt="" loading="lazy" decoding="async">';
            $out.='<div class="arc-premium-card-body"><small>'.($available?'K DISPOZICI':'PŘIPRAVUJEME').'</small><h2>'.esc_html((string)($app['label']??'')).'</h2><p>'.esc_html((string)($app['description']??'')).'</p>';
            if($available)$out.='<a class="arc-premium-link" href="'.esc_url($app['url']).'">Otevřít aplikaci →</a>';
            else $out.='<span class="arc-premium-muted">Již brzy</span>';
            $out.='</div></article>';
        }
        $out.='</div>';
        if($paid && class_exists('Fresh_Subscriptions'))$out.=self::membership_shortcode();
        return $out.'</section>';
    }
}
