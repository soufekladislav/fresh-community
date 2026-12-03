<?php
defined('ABSPATH') || exit;
final class ARH_Data {
    const COUNTRIES=['CZ','SK','AT','DE','PL','CH','FR'];

    public static function schedule(): void {
        if (!wp_next_scheduled('arh_weather_tick')) wp_schedule_event(time()+60,'hourly','arh_weather_tick');
        if (!wp_next_scheduled('arh_links_tick')) wp_schedule_event(time()+120,'twicedaily','arh_links_tick');
        if (!wp_next_scheduled('arh_catalog_daily')) wp_schedule_event(time()+180,'daily','arh_catalog_daily');
    }

    public static function seed(): void {
        if(get_option('arh_seeded_020')) return;
        $rows=[
        ['CZ','Krkonoše','Rokytnice nad Jizerou',50.73,15.46,'https://www.skiareal-rokytnice.cz/'],
        ['CZ','Krkonoše','Benecko',50.67,15.55,'https://www.benecko.info/'],
        ['CZ','Jizerské hory','Tanvaldský Špičák',50.76,15.28,'https://www.skijizerky.cz/'],
        ['CZ','Jizerské hory','Ještěd',50.73,14.99,'https://www.skijested.cz/'],
        ['CZ','Krušné hory','Plešivec',50.36,12.84,'https://www.skiarealplesivec.com/'],
        ['CZ','Krušné hory','Boží Dar – Neklid',50.41,12.93,'https://www.bozidar.cz/'],
        ['CZ','Šumava','Špičák',49.17,13.22,'https://www.spicak.cz/'],
        ['CZ','Šumava','Lipno',48.64,14.22,'https://www.lipno.info/'],
        ['CZ','Orlické hory','Deštné',50.30,16.35,'https://www.skicentrumdestne.cz/'],
        ['CZ','Orlické hory','Říčky',50.21,16.46,'https://www.skiricky.cz/'],
        ['CZ','Jeseníky','Kopřivná',50.02,17.30,'https://www.koprivna.cz/'],
        ['CZ','Krušné hory','Klíny',50.63,13.55,'https://www.kliny.cz/'],
        ['SK','Nízké Tatry','Jasná',48.97,19.58,'https://www.jasna.sk/'],
        ['SK','Vysoké Tatry','Tatranská Lomnica',49.17,20.27,'https://www.vt.sk/'],
        ['SK','Vysoké Tatry','Štrbské Pleso',49.13,20.06,'https://www.vt.sk/'],
        ['SK','Malá Fatra','Vrátna',49.21,19.04,'https://www.vratna.sk/'],
        ['SK','Veľká Fatra','Malinô Brdo',49.06,19.27,'https://www.skipark.sk/'],
        ['SK','Orava','Kubínska hoľa',49.25,19.26,'https://www.kubinska.sk/'],
        ['SK','Nízké Tatry','Donovaly',48.88,19.23,'https://www.parksnow.sk/'],
        ['SK','Orava','Roháče – Spálená',49.23,19.71,'https://www.rohacespalena.sk/'],
        ['AT','Tyrolsko','Sölden',46.97,11.01,'https://www.soelden.com/'],
        ['AT','Tyrolsko','Ischgl',47.01,10.29,'https://www.ischgl.com/'],
        ['AT','Salcbursko','Obertauern',47.25,13.56,'https://www.obertauern.com/'],
        ['DE','Bavorské Alpy','Garmisch-Classic',47.47,11.06,'https://zugspitze.de/'],
        ['DE','Sauerland','Winterberg',51.19,8.52,'https://www.skiliftkarussell.de/'],
        ['PL','Beskydy','Szczyrk',49.68,19.00,'https://www.szczyrkowski.pl/'],
        ['PL','Krkonoše','Szklarska Poręba',50.81,15.51,'https://sudetylift.com.pl/'],
        ['CH','Valais','Zermatt',46.02,7.75,'https://www.matterhornparadise.ch/'],
        ['CH','Graubünden','Davos Klosters',46.80,9.83,'https://www.davosklostersmountains.ch/'],
        ['FR','Savojsko','Val Thorens',45.30,6.58,'https://www.valthorens.com/'],
        ['FR','Horní Savojsko','Chamonix',45.92,6.87,'https://www.chamonix.com/']];
        foreach($rows as [$country,$region,$name,$lat,$lng,$site]) {
            $slug=sanitize_title($name); if(get_posts(['post_type'=>'arh_resort','name'=>$slug,'post_status'=>'any','posts_per_page'=>1])) continue;
            $id=wp_insert_post(['post_type'=>'arh_resort','post_title'=>$name,'post_name'=>$slug,'post_status'=>'publish'],true);
            if(is_wp_error($id)||!$id) continue;
            foreach(['country'=>$country,'region'=>$region,'lat'=>$lat,'lng'=>$lng,'official_url'=>$site,'source_name'=>'Výchozí katalog – orientační poloha'] as $k=>$v) update_post_meta($id,'_arh_'.$k,$v);
        }
        update_option('arh_seeded_020',1,false);
    }

    public static function weather(): void {
        if(get_transient('arh_weather_lock')) return;
        set_transient('arh_weather_lock',1,180);
        try {
            $ids=get_posts(['post_type'=>'arh_resort','post_status'=>'publish','fields'=>'ids','posts_per_page'=>-1,'orderby'=>'ID','order'=>'ASC']);
            if (!$ids) return;
            $offset=(int)get_option('arh_weather_offset',0); if($offset>=count($ids)) $offset=0;
            $batch=array_slice($ids,$offset,10); $done=0;
            foreach($batch as $id){
                $done++;
                $lat=get_post_meta($id,'_arh_lat',true); $lon=get_post_meta($id,'_arh_lng',true);
                if(!is_numeric($lat)||!is_numeric($lon)) continue;
                $old=get_post_meta($id,'_arh_weather',true); if(is_array($old)&&($old['source']??'')==='MET Norway – modelová předpověď'&&($old['expires']??0)>time()) continue;
                $weather=self::fetch_met_no((float)$lat,(float)$lon);
                if(!$weather) continue;
                update_post_meta($id,'_arh_weather',$weather);
            }
            update_option('arh_weather_offset',$offset+$done,false);
            update_option('arh_weather_log',gmdate('c'),false);
        } finally { delete_transient('arh_weather_lock'); }
    }

    private static function fetch_met_no(float $lat, float $lon): ?array {
        $url='https://api.met.no/weatherapi/locationforecast/2.0/compact?'.http_build_query(['lat'=>round($lat,4),'lon'=>round($lon,4)]);
        $r=wp_safe_remote_get($url,['timeout'=>7,'redirection'=>1,'limit_response_size'=>600000,'user-agent'=>'AdrenalineHory/0.2.3 ('.home_url('/').'; '.get_option('admin_email').')','headers'=>['Accept'=>'application/json']]);
        if(is_wp_error($r) || wp_remote_retrieve_response_code($r)!==200) return null;
        $j=json_decode(wp_remote_retrieve_body($r),true);
        $series=$j['properties']['timeseries']??[]; $issued=$j['properties']['meta']['updated_at']??''; if(!is_string($issued)||!strtotime($issued)) return null;
        $first=null; $snowNext=0.0; $steps=0;
        foreach($series as $row){
            $ts=strtotime($row['time'] ?? ''); if(!$ts || $ts<time()-3600) continue;
            if(!$first) $first=$row;
            if($steps<6){$snowNext += (float)($row['data']['next_1_hours']['details']['precipitation_amount'] ?? 0); $steps++;}
            if($steps>=6 && $first) break;
        }
        if(!$first) return null;
        $d=$first['data']['instant']['details']??[]; if(!is_numeric($d['air_temperature'] ?? null)) return null;
        return [
            'temperature'=>(float)$d['air_temperature'],
            'wind'=>is_numeric($d['wind_speed'] ?? null)?round(((float)$d['wind_speed'])*3.6,1):null,
            'precipitation'=>$first['data']['next_1_hours']['details']['precipitation_amount'] ?? null,
            'snowfall'=>null,
            'snowfall_next_6h'=>null,
            'snow_depth'=>null,
            'precipitation_probability'=>null,
            'valid_at'=>$first['time'],
            'issued_at'=>$issued, 'expires'=>max(time()+10800,(int)strtotime((string)wp_remote_retrieve_header($r,'expires'))),
            'source'=>'MET Norway – modelová předpověď'
        ];
    }

    public static function verify_links(): array {
        if(get_transient('arh_links_lock')) return ['checked'=>0,'ok'=>0,'error'=>0];
        set_transient('arh_links_lock',1,300);
        $stats=['checked'=>0,'ok'=>0,'error'=>0];
        try {
            $ids=get_posts(['post_type'=>'arh_resort','post_status'=>'publish','fields'=>'ids','posts_per_page'=>-1,'orderby'=>'ID','order'=>'ASC']);
            if(!$ids) return $stats;
            $offset=(int)get_option('arh_links_offset',0); if($offset>=count($ids)) $offset=0;
            $batch=array_slice($ids,$offset,20); $done=0;
            foreach($batch as $id){
                $done++;
                foreach(['official'=>'_arh_official_url','camera'=>'_arh_camera_url','report'=>'_arh_report_url','piste'=>'_arh_piste_url','price'=>'_arh_price_url','skipass'=>'_arh_skipass_url'] as $slug=>$metaKey){
                    $url=(string)get_post_meta($id,$metaKey,true);
                    if(!$url || !preg_match('~^https://~i',$url)) continue;
                    $stats['checked']++;
                    $ok=self::probe_url($url);
                    update_post_meta($id,'_arh_'.$slug.'_ok', $ok['ok'] ? '1' : '0');
                    update_post_meta($id,'_arh_'.$slug.'_code', (string)$ok['code']);
                    update_post_meta($id,'_arh_'.$slug.'_checked_url',$url);
                    if(!empty($ok['final_url'])) update_post_meta($id,'_arh_'.$slug.'_final_url', $ok['final_url']);
                    if($ok['ok']) $stats['ok']++; else $stats['error']++;
                }
                update_post_meta($id,'_arh_links_checked_at', gmdate('c'));
            }
            update_option('arh_links_offset',$offset+$done,false);
            update_option('arh_links_log',gmdate('c'),false);
        } finally { delete_transient('arh_links_lock'); }
        return $stats;
    }

    private static function probe_url(string $url): array {
        $args=['timeout'=>8,'redirection'=>4,'limit_response_size'=>65536,'user-agent'=>'AdrenalineHory/0.2.3 (+'.home_url('/').')'];
        $r=wp_safe_remote_head($url,$args);
        if(is_wp_error($r) || (int)wp_remote_retrieve_response_code($r) < 200 || (int)wp_remote_retrieve_response_code($r) >= 400){
            $r=wp_safe_remote_get($url,$args);
        }
        if(is_wp_error($r)) return ['ok'=>false,'code'=>0,'final_url'=>''];
        $code=(int)wp_remote_retrieve_response_code($r);
        return ['ok'=>$code>=200 && $code<400,'code'=>$code,'final_url'=>wp_remote_retrieve_header($r,'location') ?: ''];
    }

    public static function catalog(): void {
        $i=(int)get_option('arh_catalog_country',0)%count(self::COUNTRIES);$country=self::COUNTRIES[$i];
        $q='[out:json][timeout:35];area["ISO3166-1"="'.$country.'"][admin_level=2]->.a;(nwr["landuse"="winter_sports"]["name"](area.a);rel["site"="piste"]["name"](area.a););out center tags;';
        $r=wp_safe_remote_post('https://overpass-api.de/api/interpreter',['timeout'=>45,'redirection'=>0,'limit_response_size'=>10000000,'body'=>['data'=>$q],'user-agent'=>'AdrenalineHory/0.2.3 ('.home_url('/').')']);
        if(is_wp_error($r)||wp_remote_retrieve_response_code($r)!==200){update_option('arh_catalog_log',$country.' – chyba API '.gmdate('c'),false);return;}
        $j=json_decode(wp_remote_retrieve_body($r),true);if(!isset($j['elements'])||!is_array($j['elements'])||isset($j['remark']))return;
        $count=0;foreach($j['elements'] as $row){$tags=$row['tags']??[];$name=sanitize_text_field($tags['name']??'');$lat=$row['lat']??$row['center']['lat']??null;$lon=$row['lon']??$row['center']['lon']??null;$key=($row['type']??'').'/'.($row['id']??'');if(!$name||!is_numeric($lat)||!is_numeric($lon)||!preg_match('~^(node|way|relation)/[0-9]+$~',$key))continue;
            if(get_posts(['post_type'=>'arh_resort','post_status'=>'any','posts_per_page'=>1,'meta_key'=>'_arh_osm_id','meta_value'=>$key])||get_posts(['post_type'=>'arh_resort','post_status'=>'any','posts_per_page'=>1,'name'=>sanitize_title($name)]))continue;
            $id=wp_insert_post(['post_type'=>'arh_resort','post_title'=>$name,'post_status'=>'draft'],true);if(is_wp_error($id)||!$id)continue;
            foreach(['osm_id'=>$key,'country'=>$country,'lat'=>$lat,'lng'=>$lon,'official_url'=>esc_url_raw($tags['website']??$tags['contact:website']??'',['https']),'source_name'=>'© OpenStreetMap contributors (ODbL) – kandidát'] as $k=>$v)update_post_meta($id,'_arh_'.$k,$v);$count++;if($count>=100)break;
        }
        if($count<100)update_option('arh_catalog_country',($i+1)%count(self::COUNTRIES),false);update_option('arh_catalog_log',$country.' – '.$count.' nových konceptů '.gmdate('c'),false);
    }
}
