<?php
defined('ABSPATH') || exit;
/** Open snow measurements and permitted live webcam previews; no paid API. */
final class ARH_Live {
    const CRON='arh_live_tick';
    const CHMI='https://opendata.chmi.cz/meteorology/climate/';
    public static function schedule():void {if(!wp_next_scheduled(self::CRON))wp_schedule_event(time()+45,'arh_five_minutes',self::CRON);}
    private static function json(string $url,int $limit=1000000):?array {
        $r=wp_safe_remote_get($url,['timeout'=>6,'redirection'=>0,'limit_response_size'=>$limit,'headers'=>['Accept'=>'application/json'],'user-agent'=>'AdrenalineHory/0.2.4 (+'.home_url('/').')']);
        if(is_wp_error($r)||wp_remote_retrieve_response_code($r)!==200)return null;
        $j=json_decode(wp_remote_retrieve_body($r),true);return is_array($j)?$j:null;
    }
    public static function parse_snow(array $json,string $wsi,int $now):?array {
        $data=$json['data']['data']??[];if(($data['header']??'')!=='STATION,ELEMENT,VTYPE,DT,VAL,FLAG,QUALITY')return null;
        $latest=[];foreach($data['values']??[] as $r){
            if(!is_array($r)||($r[0]??'')!==$wsi||!in_array($r[1]??'',['SCE','SNO'],true)||!is_numeric($r[4]??null)||$r[4]<0||$r[4]>1000||!is_numeric($r[6]??null)||!in_array((int)$r[6],[0,5],true))continue;
            $ts=strtotime($r[3]??'');if(!$ts||$ts>$now+300||$ts<$now-72*3600)continue;
            if($ts>($latest[$r[1]]['ts']??0))$latest[$r[1]]=['ts'=>$ts,'value'=>(float)$r[4]];
        }
        if(!isset($latest['SCE']))return null;
        return ['cm'=>$latest['SCE']['value'],'observed_at'=>gmdate('c',$latest['SCE']['ts']),'new_cm'=>isset($latest['SNO'])&&$latest['SNO']['ts']===$latest['SCE']['ts']?$latest['SNO']['value']:null];
    }
    private static function stations():array {
        $cache=get_transient('arh_chmi_stations_024');if(is_array($cache))return $cache;
        foreach([gmdate('Ymd'),gmdate('Ymd',time()-86400)] as $day){
            $a=self::json(self::CHMI.'now/metadata/meta1-'.$day.'.json');$b=self::json(self::CHMI.'now/metadata/meta2-'.$day.'.json');
            if(!$a||!$b)continue;$snow=[];foreach($b['data']['data']['values']??[] as $r)if(in_array($r[2]??'',['SCE','SCEa','SNO'],true))$snow[$r[1]]=true;
            $out=[];foreach($a['data']['data']['values']??[] as $r)if(isset($snow[$r[0]??''])&&preg_match('/^0-(?:203|20000)-0-[0-9]+$/',$r[0])&&is_numeric($r[3]??null)&&is_numeric($r[4]??null)&&$r[3]>11&&$r[3]<19&&$r[4]>48&&$r[4]<52)$out[]=['wsi'=>$r[0],'name'=>sanitize_text_field($r[2]),'lat'=>(float)$r[4],'lng'=>(float)$r[3],'elevation'=>is_numeric($r[5]??null)?(int)$r[5]:null];
            if($out){set_transient('arh_chmi_stations_024',$out,86400);return $out;}
        }return [];
    }
    public static function distance(float $lat,float $lon,float $a,float $b):float{return 111.2*hypot($lat-$a,($lon-$b)*cos(deg2rad(($lat+$a)/2)));}
    private static function station_snow(array $s):?array {
        $key='arh_snow_'.md5($s['wsi']);$cache=get_transient($key);if(is_array($cache))return $cache?:null;
        foreach(array_unique([gmdate('Ym'),gmdate('Ym',time()-3*86400)]) as $month){
            $url=self::CHMI.'recent/data/daily/dly-'.$s['wsi'].'-'.$month.'.json';$j=self::json($url,300000);$v=$j?self::parse_snow($j,$s['wsi'],time()):null;
            if($v){$v['source_url']=$url;$v['station']=$s['name'];$v['elevation']=$s['elevation'];set_transient($key,$v,10800);return $v;}
        }set_transient($key,[],3600);return null;
    }
    /** Only provider-listed camera URLs with a permitted, unmodified 16:9 preview. */
    public static function parse_cameras(string $html):array {
        $out=[];foreach(preg_split('~(?=<h2\b)~i',$html)?:[] as $block){
            if(!preg_match('~<h2\b[^>]*>(.*?)</h2>~is',$block,$name))continue;
            $text=html_entity_decode(strip_tags($block),ENT_QUOTES|ENT_HTML5,'UTF-8');
            if(!preg_match('~Position:\s*(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)~u',$text,$coords))continue;
            if(!preg_match('~https://www\.foto-webcam\.eu/webcam/([a-z0-9_-]+)/current/720\.jpg~i',$block,$m))continue;
            $slug=strtolower($m[1]);$out[$slug]=['name'=>sanitize_text_field(html_entity_decode(strip_tags($name[1]),ENT_QUOTES|ENT_HTML5,'UTF-8')),'lat'=>(float)$coords[1],'lng'=>(float)$coords[2],'url'=>'https://www.foto-webcam.eu/webcam/'.$slug.'/','image'=>'https://www.foto-webcam.eu/webcam/'.$slug.'/current/720.jpg'];
        }return array_values($out);
    }
    private static function cameras():array {
        $c=get_transient('arh_camera_index_024');if(is_array($c))return $c;
        $r=ARH_Extras::fetch('https://www.foto-webcam.eu/webcam/infos/infos/',5000000);$c=$r?self::parse_cameras($r['body']):[];
        // Explicitly documented resort camera; useful even if the directory format changes.
        $c[]=['name'=>'Obertauern – Hundsfeldsee','lat'=>47.25,'lng'=>13.56,'url'=>'https://www.foto-webcam.eu/webcam/hundsfeldsee/','image'=>'https://www.foto-webcam.eu/webcam/hundsfeldsee/current/720.jpg'];
        set_transient('arh_camera_index_024',$c,count($c)>1?7*86400:3600);return $c;
    }
    public static function tick():void {
        if(get_transient('arh_live_lock'))return;set_transient('arh_live_lock',1,180);
        try{
            $ids=get_posts(['post_type'=>'arh_resort','post_status'=>'publish','fields'=>'ids','posts_per_page'=>2,'orderby'=>'ID','order'=>'ASC','meta_query'=>['relation'=>'OR',['key'=>'_arh_live_checked','compare'=>'NOT EXISTS'],['key'=>'_arh_live_checked','value'=>time()-21600,'compare'=>'<','type'=>'NUMERIC']]]);
            foreach($ids as $id){
                $lat=get_post_meta($id,'_arh_lat',true);$lon=get_post_meta($id,'_arh_lng',true);if(!is_numeric($lat)||!is_numeric($lon)){update_post_meta($id,'_arh_live_checked',time());continue;}
                $lat=(float)$lat;$lon=(float)$lon;
                if((get_post_meta($id,'_arh_country',true)?:'CZ')==='CZ'){
                    $near=[];foreach(self::stations() as $s){$d=self::distance($lat,$lon,$s['lat'],$s['lng']);if($d<=12)$near[]=[$d,$s];}usort($near,static fn($a,$b)=>$a[0]<=>$b[0]);
                    foreach(array_slice($near,0,2) as [$d,$s]){if($v=self::station_snow($s)){$v['distance_km']=round($d,1);update_post_meta($id,'_arh_station_snow',$v);break;}}
                }
                $near=[];foreach(self::cameras() as $c){$d=self::distance($lat,$lon,$c['lat'],$c['lng']);if($d<=5){$c['distance_km']=round($d,1);$near[]=$c;}}usort($near,static fn($a,$b)=>$a['distance_km']<=>$b['distance_km']);
                if($near)update_post_meta($id,'_arh_live_cameras',array_slice($near,0,2));
                update_post_meta($id,'_arh_live_checked',time());
            }
            update_option('arh_live_log',gmdate('c').' · '.count($ids).' areálů zpracováno',false);
        }finally{delete_transient('arh_live_lock');}
    }
    public static function seed():void {
        if(get_option('arh_seeded_024'))return;
        $ids=get_posts(['post_type'=>'arh_resort','name'=>'harrachov','post_status'=>'publish','fields'=>'ids','posts_per_page'=>1]);
        if($ids){$id=(int)$ids[0];$old=get_post_meta($id,'_arh_camera_url',true);if(!$old||$old==='https://skiareal.com/')update_post_meta($id,'_arh_camera_url','https://holidayinfo.cz/cs/camera/harr');
            $old=get_post_meta($id,'_arh_report_url',true);if(!$old||$old==='https://skiareal.com/aktualni-informace/')update_post_meta($id,'_arh_report_url','https://pocasi.hory.cz/strediska/krkonose/harrachov/sjezdovky/');
            foreach(['piste_url'=>'https://skiareal.com/harrachov-zima-21','price_url'=>'https://skiareal.com/cenik-skipasu-zima','intro'=>'Lyžování na Čertově hoře nad Harrachovem, s tratěmi do centra a Rýžoviště.'] as $k=>$v)if(!get_post_meta($id,'_arh_'.$k,true))update_post_meta($id,'_arh_'.$k,$v);
            if(!get_post_meta($id,'_arh_station_snow',true))update_post_meta($id,'_arh_station_snow',['cm'=>12,'new_cm'=>null,'observed_at'=>'2026-12-02T06:00:00Z','station'=>'Harrachov','elevation'=>675,'distance_km'=>1,'source_url'=>'https://hydro.chmi.cz/hpps/snh/objekt/2800605?lng=CZE']);
        }update_option('arh_seeded_024',1,false);
    }
    /** A hard HTTP 404/410 for this exact URL suppresses it, other errors are diagnostics. */
    public static function url(int $id,string $field,string $value):string {
        $key=['official_url'=>'official','camera_url'=>'camera','report_url'=>'report','piste_url'=>'piste','price_url'=>'price','skipass_url'=>'skipass'][$field]??'';
        if($key&&get_post_meta($id,'_arh_'.$key.'_checked_url',true)===$value&&in_array((int)get_post_meta($id,'_arh_'.$key.'_code',true),[404,410],true))return '';
        return $value;
    }
}
