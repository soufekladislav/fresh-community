<?php
/**
 * Plugin Name: Adrenaline Hory – Premium
 * Description: Mapa českých skiareálů, webkamery a ověřené sněhové zpravodajství. Samostatná aplikace pro Fresh Community Premium.
 * Version: 0.2.6
 * Requires at least: 6.3
 * Requires PHP: 8.0
 * Author: Fresh Crackers
 * Text Domain: ar-hory
 * Author URI: https://www.freshcrackers.cz/
 * Update URI: https://www.freshcrackers.cz/ar-hory
 * Fresh Admin Slug: arh-settings
 * Fresh Console: yes
 * Fresh Icon: dashicons-location-alt
 * Fresh Description: Mapa lyžařských areálů, kamery a sněhové podmínky
 */

defined('ABSPATH') || exit;

final class ARH_Hory {
    public const VERSION = '0.2.6';
    private const CPT = 'arh_resort';
    private const CRON = 'arh_update_feeds_hourly';
    private const FIELDS = [
        'country', 'region', 'lat', 'lng', 'official_url', 'camera_url', 'camera_image_url',
        'camera_embed_url', 'report_url', 'feed_url', 'status', 'snow_cm',
        'slopes_open', 'slopes_total', 'lifts_open', 'lifts_total',
        'report_updated_at', 'source_name', 'intro', 'facebook_url', 'instagram_url', 'skipass_url', 'piste_url', 'photo_url', 'piste_km', 'blue_km', 'red_km', 'black_km', 'skipass_price', 'skipass_price_date', 'rating_text', 'rating_source_url', 'price_url', 'news_feed_url'
    ];

    public static function boot(): void {
        add_action('init', [self::class, 'register_type'], 5);
        add_action('init', static function (): void {
            add_shortcode('ar_hory', [self::class, 'render']);
        }, 6);
        add_filter('arc_premium_apps', [self::class, 'register_premium_app'], 20, 1);
        add_action('add_meta_boxes_' . self::CPT, [self::class, 'metabox']);
        add_action('save_post_' . self::CPT, [self::class, 'save_resort'], 10, 2);
        add_action('admin_menu', [self::class, 'admin_menu']);
        add_action('admin_post_arh_create_page', [self::class, 'create_page']);
        add_action('admin_post_arh_refresh_feeds', [self::class, 'refresh_feeds']);
        add_action(self::CRON, [self::class, 'update_feeds']);
        add_action('arh_weather_tick', ['ARH_Data','weather']);
        add_action('arh_catalog_daily', ['ARH_Data','catalog']);
        add_action('arh_links_tick', ['ARH_Data','verify_links']);
        add_action('arh_enrich_tick', ['ARH_Enrich','tick']);
        add_action(ARH_Live::CRON,[ARH_Live::class,'tick']);
        add_action(ARH_Gallery::CRON,[ARH_Gallery::class,'tick']);
        add_action(ARH_Terrain::CRON,[ARH_Terrain::class,'tick']);
        add_action('rest_api_init',[ARH_Terrain::class,'rest']);
        add_filter('cron_schedules', static function($s){$s['arh_five_minutes']=['interval'=>300,'display'=>'Adrenaline Hory – 5 minut'];return $s;});
        add_action('init', [self::class,'upgrade'], 15);
    }

    public static function upgrade(): void {
        if (get_option('arh_version') !== self::VERSION) { self::seed_resorts(); ARH_Data::seed(); ARH_Extras::seed(); ARH_Live::seed(); ARH_Gallery::seed(); ARH_Prices::seed(); ARH_Gallery::seed_026(); update_option('arh_version',self::VERSION,false); }
        ARH_Data::schedule(); ARH_Enrich::schedule(); ARH_Terrain::schedule(); ARH_Live::schedule(); ARH_Gallery::schedule();
        if(!wp_next_scheduled(self::CRON))wp_schedule_event(time()+300,'hourly',self::CRON);
    }

    public static function activate(): void {
        self::register_type();
        self::seed_resorts();
        self::ensure_page();
        ARH_Data::seed(); ARH_Extras::seed(); ARH_Live::seed(); ARH_Gallery::seed(); ARH_Prices::seed(); ARH_Gallery::seed_026(); ARH_Data::schedule(); ARH_Enrich::schedule(); ARH_Terrain::schedule(); ARH_Live::schedule(); ARH_Gallery::schedule();
        if (!wp_next_scheduled(self::CRON)) {
            wp_schedule_event(time() + 300, 'hourly', self::CRON);
        }
        update_option('arh_version', self::VERSION, false);
    }

    public static function deactivate(): void {
        wp_clear_scheduled_hook(self::CRON);
        wp_clear_scheduled_hook('arh_weather_tick'); wp_clear_scheduled_hook('arh_catalog_daily'); wp_clear_scheduled_hook('arh_links_tick'); wp_clear_scheduled_hook('arh_enrich_tick'); wp_clear_scheduled_hook(ARH_Terrain::CRON); wp_clear_scheduled_hook(ARH_Live::CRON); wp_clear_scheduled_hook(ARH_Gallery::CRON);
        // Never delete resort content, report history or the Premium page on deactivation.
    }

    public static function register_type(): void {
        $capabilities = [];
        foreach (['edit_post','read_post','delete_post','edit_posts','edit_others_posts',
                  'publish_posts','read_private_posts','delete_posts','delete_private_posts',
                  'delete_published_posts','delete_others_posts','edit_private_posts',
                  'edit_published_posts','create_posts'] as $cap) {
            $capabilities[$cap] = 'manage_options';
        }
        register_post_type(self::CPT, [
            'labels' => [
                'name'=>'Lyžařské areály', 'singular_name'=>'Lyžařský areál',
                'add_new_item'=>'Přidat lyžařský areál', 'edit_item'=>'Upravit lyžařský areál',
                'menu_name'=>'Adrenaline Hory', 'all_items'=>'Všechny areály'
            ],
            'public'=>false, 'publicly_queryable'=>false, 'exclude_from_search'=>true,
            'show_ui'=>true, 'show_in_menu'=>true, 'show_in_rest'=>false,
            'menu_icon'=>'dashicons-location-alt', 'supports'=>['title'],
            'capabilities'=>$capabilities, 'map_meta_cap'=>false,
        ]);
    }

    private static function premium_root(): int {
        if (class_exists('ARC_Premium') && method_exists('ARC_Premium', 'root_id')) {
            return (int) ARC_Premium::root_id();
        }
        $id = absint(get_option('arc_premium_root_id', 0));
        if ($id && get_post_type($id) === 'page') return $id;
        $page = get_page_by_path('premium', OBJECT, 'page');
        return $page instanceof WP_Post ? (int) $page->ID : 0;
    }

    private static function page_url(): string {
        $page = get_page_by_path('premium/hory', OBJECT, 'page');
        if ($page instanceof WP_Post) return (string) get_permalink($page);
        $root = self::premium_root();
        if ($root) {
            $children = get_posts(['post_type'=>'page','post_parent'=>$root,'name'=>'hory',
                'post_status'=>'any','posts_per_page'=>1]);
            if ($children) return (string) get_permalink($children[0]);
        }
        return home_url('/premium/hory/');
    }

    private static function ensure_page(): bool {
        $root = self::premium_root();
        if (!$root) return false;
        $existing = get_posts(['post_type'=>'page', 'post_parent'=>$root, 'name'=>'hory',
            'post_status'=>'any', 'posts_per_page'=>1]);
        if ($existing) return true; // Elementor or an existing page is never overwritten.
        $id = wp_insert_post([
            'post_type'=>'page', 'post_status'=>'publish', 'post_title'=>'Adrenaline Hory',
            'post_name'=>'hory', 'post_parent'=>$root, 'post_content'=>'[ar_hory]'
        ], true);
        return !is_wp_error($id) && (int) $id > 0;
    }

    public static function register_premium_app($apps): array {
        $apps = is_array($apps) ? $apps : [];
        $entry = [
            'key'=>'ar-hory', 'label'=>'Adrenaline Hory',
            'description'=>'Mapa skiareálů, webkamery a sněhové zpravodajství.',
            'status'=>'available', 'url'=>self::page_url(), 'image'=>'https://adrenalinerace.eu/wp-content/uploads/2025/06/mountaineer-2080138_1280.jpg',
        ];
        $replaced = false;
        foreach ($apps as &$app) {
            if (is_array($app) && ($app['key'] ?? '') === 'ar-hory') {
                $app = array_merge($app, $entry); $replaced = true; break;
            }
        }
        unset($app);
        if (!$replaced) $apps[] = $entry;
        return $apps;
    }

    private static function can_open(): bool {
        if (current_user_can('manage_options')) return true;
        return class_exists('ARC_Premium') && ARC_Premium::can_open(get_current_user_id());
    }

    private static function valid_url($url): string {
        $url = trim((string)$url);
        if (!$url || !preg_match('~^https://~i', $url)) return '';
        return esc_url_raw($url, ['https']);
    }

    private static function seed_resorts(): void {
        if (get_option('arh_seeded_010', false)) return;
        // Coordinates indicate the approximate ski-area center, not piste boundaries.
        // No made-up snow depth/status data is imported during installation.
        $seed = [
            ['Klínovec','Krušné hory',50.394,12.969,'https://klinovec.cz/','https://klinovec.cz/zive-vysilani-webkamer/','https://klinovec.cz/mapa/'],
            ['Dolní Morava','Králický Sněžník',50.120,16.801,'https://www.dolnimorava.cz/','https://www.dolnimorava.cz/web-kamery','https://www.dolnimorava.cz/provoz-sjezdovek'],
            ['Pec pod Sněžkou','Krkonoše',50.693,15.736,'https://www.skiresort.cz/','https://www.skiresort.cz/skiarealy/pec-pod-snezkou/pec-webkamery/','https://www.skiresort.cz/informace/novinky/'],
            ['Černá hora – Janské Lázně','Krkonoše',50.629,15.750,'https://www.skiresort.cz/','https://www.skiresort.cz/skiarealy/cerna-hora/ch-webkamery/','https://www.skiresort.cz/webkamery/'],
            ['Špindlerův Mlýn','Krkonoše',50.726,15.609,'https://www.skiareal.cz/','https://www.skiareal.cz/resort/zive-ze-spindlu/webkamery','https://www.skiareal.cz/resort/zima/aktuality'],
            ['Harrachov','Krkonoše',50.774,15.426,'https://skiareal.com/','https://skiareal.com/','https://skiareal.com/aktualni-informace/'],
            ['Kouty nad Desnou','Jeseníky',50.101,17.115,'https://kouty.cz/','https://kouty.cz/webkamery/','https://kouty.cz/'],
        ];
        foreach ($seed as [$name,$region,$lat,$lng,$site,$cams,$report]) {
            $slug = sanitize_title($name);
            $existing = get_posts(['post_type'=>self::CPT,'name'=>$slug,
                'post_status'=>'any','posts_per_page'=>1]);
            if ($existing) continue;
            $id = wp_insert_post([
                'post_type'=>self::CPT,'post_title'=>$name,'post_name'=>$slug,
                'post_status'=>'publish'
            ], true);
            if (is_wp_error($id) || !$id) continue;
            foreach (['region'=>$region,'lat'=>$lat,'lng'=>$lng,
                'official_url'=>$site,'camera_url'=>$cams,'report_url'=>$report,
                'source_name'=>'Oficiální web provozovatele'] as $key=>$value) {
                update_post_meta((int)$id, '_arh_'.$key, $value);
            }
        }
        update_option('arh_seeded_010', 'yes', false);
    }

    public static function metabox(): void {
        add_meta_box('arh-data','Poloha, zdroje a sněhové zpravodajství',
            [self::class,'render_metabox'], self::CPT, 'normal', 'high');
    }

    public static function render_metabox(WP_Post $post): void {
        wp_nonce_field('arh_save_resort', 'arh_nonce');
        $fields = [
            'intro'=>['Představení areálu','text'],
            'price_url'=>['Oficiální ceník zimních skipasů (HTTPS)','url'], 'news_feed_url'=>['RSS/Atom novinek na oficiálním webu','url'],
            'facebook_url'=>['Facebook','url'], 'instagram_url'=>['Instagram','url'], 'skipass_url'=>['Skipasy','url'], 'piste_url'=>['Mapa sjezdovek','url'], 'photo_url'=>['Fotografie – pouze s právem užití','url'], 'piste_km'=>['Celkem km tratí','text'], 'blue_km'=>['Modré km','text'], 'red_km'=>['Červené km','text'], 'black_km'=>['Černé km','text'], 'skipass_price'=>['Orientační cena včetně měny a typu','text'], 'skipass_price_date'=>['Platnost ceny','text'], 'rating_text'=>['Externí hodnocení s počtem recenzí','text'], 'rating_source_url'=>['Zdroj hodnocení','url'],
            'country'=>['Země (CZ, SK, AT, DE, PL, CH, FR)','text'],
            'region'=>['Pohoří / oblast','text'],
            'lat'=>['Zeměpisná šířka (např. 50.394)','number'],
            'lng'=>['Zeměpisná délka (např. 12.969)','number'],
            'official_url'=>['Oficiální web areálu (https://)','url'],
            'camera_url'=>['Stránka webkamer (https://)','url'],
            'camera_image_url'=>['Přímá URL obrázku kamery – jen se souhlasem (https://)','url'],
            'camera_embed_url'=>['Povolená URL iframe přehrávače – jen se souhlasem (https://)','url'],
            'report_url'=>['Web sněhového zpravodajství (https://)','url'],
            'feed_url'=>['Volitelné JSON API zdroje (https://)','url'],
            'source_name'=>['Jméno zdroje / atribuce','text'],
            'snow_cm'=>['Výška sněhu v cm','number'],
            'slopes_open'=>['Sjezdovky v provozu','number'],
            'slopes_total'=>['Sjezdovky celkem','number'],
            'lifts_open'=>['Lanovky / vleky v provozu','number'],
            'lifts_total'=>['Lanovky / vleky celkem','number'],
            'report_updated_at'=>['Čas zprávy (ISO 8601, např. 2026-12-02T08:30:00+01:00)','text'],
        ];
        echo '<p>Areál se zobrazí na mapě po vyplnění souřadnic. Neuvedené hodnoty se zobrazují jako neověřené. Kamera se nepřebírá ani nestreamuje na náš server bez explicitního zdroje a práv.</p>';
        echo '<table class="form-table"><tbody>';
        foreach ($fields as $key=>[$label,$type]) {
            $value = (string) get_post_meta($post->ID,'_arh_'.$key,true);
            $step = $key==='lat' || $key==='lng' ? ' step="any"' : (($type==='number')?' step="1" min="0"':'');
            echo '<tr><th><label for="arh_'.esc_attr($key).'">'.esc_html($label).'</label></th><td><input style="width:100%;max-width:620px" id="arh_'.esc_attr($key).'" type="'.esc_attr($type).'" name="arh['.esc_attr($key).']" value="'.esc_attr($value).'"'.$step.'></td></tr>';
        }
        $status = (string)get_post_meta($post->ID,'_arh_status',true);
        echo '<tr><th><label for="arh_status">Provoz areálu</label></th><td><select id="arh_status" name="arh[status]">';
        foreach (['unknown'=>'Neověřeno','open'=>'V provozu','partial'=>'Částečný provoz','closed'=>'Mimo provoz'] as $value=>$label) {
            echo '<option value="'.esc_attr($value).'" '.selected($status,$value,false).'>'.esc_html($label).'</option>';
        }
        echo '</select></td></tr>';
        echo '</tbody></table><p><strong>Automatický JSON feed:</strong> volitelný endpoint s klíči <code>status, snow_cm, slopes_open, slopes_total, lifts_open, lifts_total, updated_at</code>. Pouze u zdroje s oprávněním k převzetí; pravidelná kontrola po hodině přes WP-Cron.</p>';
        $checked = (string)get_post_meta($post->ID,'_arh_checked_at',true);
        if ($checked) echo '<p>Poslední úspěšná kontrola API: <code>'.esc_html($checked).'</code></p>';
        $error = (string)get_post_meta($post->ID,'_arh_feed_error',true);
        if ($error) echo '<p style="color:#b32d2e">Poslední chyba API: '.esc_html($error).'</p>';
    }

    private static function clean_field(string $key, $value): string {
        if (str_ends_with($key,'_url')) {
            return self::valid_url($value);
        }
        if (in_array($key,['lat','lng'],true)) {
            $num = filter_var(str_replace(',','.',trim((string)$value)), FILTER_VALIDATE_FLOAT);
            $limit = $key==='lat' ? 90 : 180;
            return $num !== false && abs($num) <= $limit ? (string)$num : '';
        }
        if (in_array($key,['snow_cm','slopes_open','slopes_total','lifts_open','lifts_total'],true)) {
            if ($value === '') return '';
            return preg_match('/^\d{1,4}$/',(string)$value) && (int)$value<=1000 ? (string)(int)$value : '';
        }
        if ($key==='status') {
            return in_array($value,['open','partial','closed','unknown'],true) ? (string)$value : 'unknown';
        }
        if ($key==='report_updated_at') {
            $value=trim((string)$value);
            if (!$value) return '';
            $ts=strtotime($value);
            return $ts!==false && $ts <= time()+6*3600 && $ts >= strtotime('2020-01-01')
                ? gmdate('c',$ts) : '';
        }
        return sanitize_text_field((string)$value);
    }

    public static function save_resort(int $id, WP_Post $post): void {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (wp_is_post_revision($id) || $post->post_type!==self::CPT) return;
        if (!current_user_can('manage_options') || !isset($_POST['arh_nonce']) ||
            !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['arh_nonce'])),'arh_save_resort')) return;
        if (!isset($_POST['arh']) || !is_array($_POST['arh'])) return;
        $data = wp_unslash($_POST['arh']);
        foreach (self::FIELDS as $key) {
            if (!array_key_exists($key,$data) || !is_scalar($data[$key])) continue;
            $clean = self::clean_field($key,$data[$key]);
            if ($clean === '') delete_post_meta($id,'_arh_'.$key);
            else update_post_meta($id,'_arh_'.$key,$clean);
        }
    }

    private static function get_resorts(): array {
        $posts = get_posts(['post_type'=>self::CPT,'post_status'=>'publish',
            'posts_per_page'=>-1,'orderby'=>'title','order'=>'ASC']);
        $result=[];
        foreach ($posts as $post) {
            $meta=[];
            foreach (self::FIELDS as $key) $meta[$key]=(string)get_post_meta($post->ID,'_arh_'.$key,true);
            if (!is_numeric($meta['lat']) || !is_numeric($meta['lng'])) continue;
            $lat=(float)$meta['lat'];$lng=(float)$meta['lng'];
            if (abs($lat)>90 || abs($lng)>180) continue;
            foreach(['official_url','camera_url','report_url','piste_url','price_url','skipass_url'] as $key)$meta[$key]=ARH_Live::url((int)$post->ID,$key,$meta[$key]);
            $stat=[];
            foreach (['snow_cm','slopes_open','slopes_total','lifts_open','lifts_total'] as $key) {
                $stat[$key]=$meta[$key]!=='' && ctype_digit($meta[$key]) ? (int)$meta[$key] : null;
            }
            $checked = (string)get_post_meta($post->ID,'_arh_checked_at',true);
            $title = get_the_title($post);
            $result[] = array_merge([
                'id'=>$post->ID,'name'=>$title,
                'station_snow'=>get_post_meta($post->ID,'_arh_station_snow',true) ?: null,
                'live_cameras'=>get_post_meta($post->ID,'_arh_live_cameras',true) ?: [],
                'gallery'=>get_post_meta($post->ID,'_arh_gallery',true) ?: [],
                'terrain'=>get_post_meta($post->ID,'_arh_terrain',true) ?: null,
                'auto_price'=>get_post_meta($post->ID,'_arh_auto_price',true) ?: null,
                'price_url'=>$meta['price_url'], 'news'=>get_post_meta($post->ID,'_arh_news',true) ?: [],
                'terrain_export'=>rest_url('arh/v1/open-terrain'),
                'intro'=>$meta['intro'], 'facebook_url'=>ARH_Extras::facebook_profile($meta['facebook_url']) ?: $meta['facebook_url'], 'facebook_embed'=>ARH_Extras::facebook_profile($meta['facebook_url']), 'instagram_url'=>$meta['instagram_url'], 'skipass_url'=>$meta['skipass_url'], 'piste_url'=>$meta['piste_url'], 'photo_url'=>$meta['photo_url'], 'piste_km'=>$meta['piste_km'], 'blue_km'=>$meta['blue_km'], 'red_km'=>$meta['red_km'], 'black_km'=>$meta['black_km'], 'skipass_price'=>$meta['skipass_price'], 'skipass_price_date'=>$meta['skipass_price_date'], 'rating_text'=>$meta['rating_text'], 'rating_source_url'=>$meta['rating_source_url'], 'booking_url'=>'https://www.booking.com/searchresults.cs.html?ss='.rawurlencode($title.' '.$meta['country']),
                'country'=>$meta['country'] ?: 'CZ', 'weather'=>get_post_meta($post->ID,'_arh_weather',true) ?: null, 'region'=>$meta['region'],'lat'=>$lat,'lng'=>$lng,
                'status'=>in_array($meta['status'],['open','partial','closed'],true)?$meta['status']:'unknown',
                'official_url'=>$meta['official_url'],'camera_url'=>$meta['camera_url'],
                'camera_image_url'=>$meta['camera_image_url'],'camera_embed_url'=>$meta['camera_embed_url'],
                'report_url'=>$meta['report_url'],'source_name'=>$meta['source_name'],
                'report_updated_at'=>$meta['report_updated_at'],
                'checked_at'=>$checked,
                'google_maps_url'=>'https://www.google.com/maps/search/?api=1&query='.rawurlencode($lat.','.$lng.' '.$title),
                'official_verified'=>get_post_meta($post->ID,'_arh_official_ok',true)==='1',
                'camera_verified'=>get_post_meta($post->ID,'_arh_camera_ok',true)==='1',
                'report_verified'=>get_post_meta($post->ID,'_arh_report_ok',true)==='1',
                'links_checked_at'=>(string)get_post_meta($post->ID,'_arh_links_checked_at',true),
            ],$stat);
        }
        return $result;
    }

    public static function render(): string {
        if (!self::can_open()) {
            return '<div class="arh-access"><p>Adrenaline Hory jsou součástí předplatného Premium.</p><a href="'.esc_url(class_exists('ARC_Premium')?ARC_Premium::root_url():home_url('/premium/')).'">Otevřít Premium</a></div>';
        }
        if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE',true);
        do_action('litespeed_control_set_nocache', 'Adrenaline Hory Premium');
        nocache_headers();
        // Leaflet is loaded on demand, not in site-wide headers. OSM tiles require attribution.
        wp_enqueue_script('arh-leaflet','https://unpkg.com/leaflet@1.9.4/dist/leaflet.js',[], '1.9.4',true);
        wp_enqueue_script('arh-app',plugins_url('assets/app.js',__FILE__),['arh-leaflet'],self::VERSION,true);
        // Elementor may render shortcode after wp_head: print scoped CSS directly.
        static $css_printed=false;
        $styles='';
        if (!$css_printed) {
            // Leaflet stylesheet may otherwise be missed when Elementor renders after wp_head.
            $styles='<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">';
            $css=file_get_contents(__DIR__.'/assets/app.css');
            if ($css !== false) $styles.='<style id="arh-styles">'.$css.'</style>';
            $css_printed=true;
        }
        $json=wp_json_encode(self::get_resorts(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        if (!$json) $json='[]';
        ob_start(); echo $styles;
        ?>
        <section class="arh-app" data-arh-app="1">
          <div class="arh-hero">
            <div class="arh-eyebrow">ADRENALINE LIVE PREMIUM</div>
            <div class="arh-hero-row">
              <div><h1>Adrenaline Hory</h1><p>Sněhové podmínky, počasí, kamery a inspirace pro další výjezd.</p></div>

            </div>
          </div>
          <div class="arh-controls">
            <label class="arh-search"><span>Vyhledat areál</span><input type="search" data-arh-search placeholder="Název areálu nebo pohoří…" autocomplete="off" aria-label="Vyhledat lyžařský areál"></label>
            <label><span>Země</span><select data-arh-country aria-label="Země"><option value="">Všechny země</option></select></label>
            <label><span>Pohoří</span><select data-arh-region aria-label="Filtr pohoří"><option value="">Všechna pohoří</option></select></label>
          </div>
          <div class="arh-layout">
            <div class="arh-map-wrap"><div data-arh-map class="arh-map" aria-label="Interaktivní mapa lyžařských areálů"></div><p data-arh-map-fallback class="arh-map-fallback" hidden>Mapu nelze načíst. Seznam areálů a odkazy na kamery zůstávají dostupné.</p></div>
            <div class="arh-list-pane"><div class="arh-list-head"><h2>Lyžařské areály</h2><span data-arh-count aria-live="polite"></span></div><div class="arh-list" data-arh-list></div></div>
          </div>
          <div class="arh-detail" data-arh-detail><p>Vyber areál v mapě nebo v seznamu.</p></div>
          <footer class="arh-footer">Sněhové podmínky se zobrazují pouze při dostupném hlášení. Kamera i její dostupnost závisejí na provozovateli. Souřadnice areálů jsou orientační. Podklad mapy: © OpenStreetMap contributors.</footer>
          <script type="application/json" data-arh-data><?php echo $json; // already JSON_HEX_* encoded ?></script>
        </section>
        <?php
        return (string)ob_get_clean();
    }

    public static function admin_menu(): void {
        add_submenu_page('edit.php?post_type='.self::CPT,
            'Nastavení a synchronizace','Nastavení a synchronizace','manage_options',
            'arh-settings',[self::class,'settings']);
    }

    public static function settings(): void {
        if (!current_user_can('manage_options')) return;
        $page=get_page_by_path('premium/hory', OBJECT, 'page');
        $feedback=get_transient('arh_sync_'.get_current_user_id());
        if ($feedback) delete_transient('arh_sync_'.get_current_user_id());
        echo '<div class="wrap"><h1>Adrenaline Hory</h1>';
        if ($feedback) echo '<div class="notice notice-info"><p>'.esc_html($feedback).'</p></div>';
        echo '<p>Samostatný modul Fresh Community Premium. Areály a zdroje upravuj v menu Adrenaline Hory. Dostupnost řeší centrální placené členství Fresh Community.</p>';
        echo '<p><strong>Shortcode:</strong> <code>[ar_hory]</code> · <strong>Stránka:</strong> '.($page?'<a href="'.esc_url(get_permalink($page)).'">'.esc_html(get_permalink($page)).'</a>':'zatím nevytvořena').'</p>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field('arh_create_page');
        echo '<input type="hidden" name="action" value="arh_create_page">';
        submit_button('Vytvořit chybějící stránku /premium/hory/', 'secondary', 'submit', false);
        echo '</form><h2>Automatické datové zdroje</h2>';
        echo '<p>Po ručním spuštění nebo přes cron se kontrolují autorizovaná JSON API sněhových hlášení, model počasí a platnost odkazů na oficiální web, kamery a reporty. Plugin stále nevymýšlí sněhová hlášení – meteorologická vrstva je oddělená od provozního hlášení areálu.</p>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field('arh_refresh_feeds');echo '<input type="hidden" name="action" value="arh_refresh_feeds">';
        submit_button('Aktualizovat data, odkazy a počasí nyní','primary','submit',false);
        echo '</form><h2>Meteorologie a katalog</h2><p>MET Norway: modelová předpověď, samostatná od hlášení areálu. Katalog OSM: automatické doplňování kandidátů jako koncepty k ověření. Poslední běh katalogu: '.esc_html((string)get_option('arh_catalog_log','dosud neproběhl')).'</p><p>WP-CLI: <code>wp cron event run arh_enrich_tick</code>, <code>wp cron event run arh_terrain_daily</code>, <code>wp cron event run arh_weather_tick</code>, <code>wp cron event run arh_links_tick</code> a <code>wp cron event run arh_catalog_daily</code>.</p><p>OpenSkiData – poslední import: '.esc_html((string)get_option('arh_terrain_log','zatím neproběhl')).'. <a href="'.esc_url(rest_url('arh/v1/open-terrain')).'">Otevřená statická data ODbL</a>. Import nejvýše 1× denně.</p><p>Otevřený sníh ČHMÚ a živé kamery – poslední běh: '.esc_html((string)get_option('arh_live_log','dosud neproběhl')).' · <code>wp cron event run arh_live_tick</code></p><p>Fotogalerie Wikimedia Commons – poslední běh: '.esc_html((string)get_option('arh_gallery_log','dosud neproběhl')).' · <code>wp cron event run arh_gallery_tick</code></p><h2>Provozní doporučení</h2>'; 
        echo '<p>Vyluč z LiteSpeed Cache cestu <code>/premium/</code> a její podstránky. Ujisti se, že plugin Fresh Community >= 0.2.25 a ochrana Premium funguje. Mapa používá Leaflet 1.9.4 a veřejné dlaždice OpenStreetMap; pro vyšší návštěvnost přejdi na vlastního poskytovatele mapových dlaždic.</p></div>';
    }

    public static function create_page(): void {
        if (!current_user_can('manage_options')) wp_die('Nemáš oprávnění.');
        check_admin_referer('arh_create_page');
        $ok=self::ensure_page();
        set_transient('arh_sync_'.get_current_user_id(),$ok?'Stránka Premium/Hory je připravena.':'Nejdříve v Fresh Community nastav nadřazenou stránku Premium.',30);
        wp_safe_redirect(admin_url('edit.php?post_type='.self::CPT.'&page=arh-settings'));exit;
    }

    public static function refresh_feeds(): void {
        if (!current_user_can('manage_options')) wp_die('Nemáš oprávnění.');
        check_admin_referer('arh_refresh_feeds');
        $counts=self::update_feeds();
        ARH_Data::weather();
        ARH_Enrich::tick();
        $link_counts=ARH_Data::verify_links();
        set_transient('arh_sync_'.get_current_user_id(),
            sprintf('JSON feedy: %d kontrolováno; úspěšně %d; chyby %d. Odkazy: %d kontrolováno; aktivní %d; nefunkční %d. Meteorologická dávka spuštěna.', $counts['checked'],$counts['success'],$counts['error'], $link_counts['checked'],$link_counts['ok'],$link_counts['error']), 40);
        wp_safe_redirect(admin_url('edit.php?post_type='.self::CPT.'&page=arh-settings'));exit;
    }

    /** Adapter for explicitly licensed first-party JSON API feeds; never scrape uncontrolled HTML. */
    public static function update_feeds(): array {
        $counts=['checked'=>0,'success'=>0,'error'=>0];
        $ids=get_posts(['post_type'=>self::CPT,'post_status'=>'publish','fields'=>'ids',
            'posts_per_page'=>100,'orderby'=>'ID','order'=>'ASC','meta_query'=>[
                ['key'=>'_arh_feed_url','compare'=>'EXISTS'],
            ]]);
        foreach ($ids as $id) {
            $url=self::valid_url(get_post_meta($id,'_arh_feed_url',true));
            if (!$url) continue;
            $counts['checked']++;
            $error=self::import_feed((int)$id,$url);
            if ($error) {
                update_post_meta($id,'_arh_feed_error',$error);
                $counts['error']++;
            } else {
                delete_post_meta($id,'_arh_feed_error');
                $counts['success']++;
            }
        }
        return $counts;
    }

    private static function import_feed(int $id,string $url): string {
        // wp_safe_remote_get applies WordPress protection against private IPs/SSRF.
        $response=wp_safe_remote_get($url, [
            'timeout'=>8,'redirection'=>2,'limit_response_size'=>131072,
            'headers'=>['Accept'=>'application/json'],
            'user-agent'=>'AdrenalineHory/0.1 (+'.home_url('/').')'
        ]);
        if (is_wp_error($response)) return 'Požadavek selhal: '.substr($response->get_error_message(),0,180);
        if (wp_remote_retrieve_response_code($response)!==200) return 'HTTP '.wp_remote_retrieve_response_code($response);
        $type=strtolower((string)wp_remote_retrieve_header($response,'content-type'));
        if (strpos($type,'json')===false) return 'Zdroj nevrátil JSON.';
        $data=json_decode(wp_remote_retrieve_body($response),true);
        if (!is_array($data) || !$data || array_keys($data) === range(0, count($data) - 1)) return 'Neplatný JSON objekt.';
        $allowed=['status','snow_cm','slopes_open','slopes_total','lifts_open','lifts_total'];
        $updates=[];
        foreach ($allowed as $key) {
            if (!array_key_exists($key,$data)) continue;
            if (!is_scalar($data[$key]) && $data[$key]!==null) continue;
            $value=$data[$key]===null ? '' : self::clean_field($key,(string)$data[$key]);
            if ($key==='status' && !in_array((string)$data[$key],['unknown','open','partial','closed'],true))continue;
            if ($value === '' && $data[$key] !== null && $data[$key] !== '')continue;
            $updates[$key]=$value;
        }
        if (!$updates) return 'JSON neobsahuje podporovaná platná data.';
        $timestamp='';
        if (isset($data['updated_at']) && is_string($data['updated_at'])) {
            $timestamp=self::clean_field('report_updated_at',$data['updated_at']);
            if (!$timestamp) return 'Neplatný čas updated_at (může být v budoucnosti).';
        }
        foreach ($updates as $key=>$value) {
            if ($value==='') delete_post_meta($id,'_arh_'.$key);
            else update_post_meta($id,'_arh_'.$key,$value);
        }
        // Do not mistake fetch time for the source's declared reporting time.
        if ($timestamp) update_post_meta($id,'_arh_report_updated_at',$timestamp);
        else delete_post_meta($id,'_arh_report_updated_at');
        update_post_meta($id,'_arh_checked_at',gmdate('c'));
        return '';
    }
}

require_once __DIR__.'/includes/data.php';
require_once __DIR__.'/includes/enrich.php';
require_once __DIR__.'/includes/terrain.php';
require_once __DIR__.'/includes/extras.php';
require_once __DIR__.'/includes/updates.php';
require_once __DIR__.'/includes/live.php';
require_once __DIR__.'/includes/gallery.php';
require_once __DIR__.'/includes/prices.php';
ARH_Updates::boot();
register_activation_hook(__FILE__, ['ARH_Hory','activate']);
register_deactivation_hook(__FILE__, ['ARH_Hory','deactivate']);
add_action('plugins_loaded', ['ARH_Hory','boot']);
