<?php
defined('ABSPATH') || exit;
/** Open-licensed resort photographs, independent of live webcams. */
final class ARH_Gallery {
    const CRON='arh_gallery_tick';
    const API='https://commons.wikimedia.org/w/api.php';
    const SEED='arh_seeded_025_at';
    public static function schedule():void {if(!wp_next_scheduled(self::CRON))wp_schedule_event(time()+30,'arh_five_minutes',self::CRON);}
    private static function plain($s):string{return trim(html_entity_decode(strip_tags((string)$s),ENT_QUOTES|ENT_HTML5,'UTF-8'));}
    public static function valid_license(string $name,string $url):bool {
        return (bool)preg_match('~^CC BY(?:-SA)? [34]\.0$~i',$name) && (bool)preg_match('~^https?://creativecommons\.org/licenses/by(?:-sa)?/[34]\.0/?$~i',$url)
            && str_contains(strtolower($url),str_contains(strtolower($name),'-sa')?'/by-sa/':'/by/') && str_contains($url,substr($name,-3));
    }
    private static function thumb_ok(string $url):bool {return (bool)preg_match('~^https://(?:upload|thumb)\.wikimedia\.org/wikipedia/commons/~i',$url);}
    /** Geographic proximity alone is not sufficient: accept winter-sport landscape titles/categories only. */
    public static function parse(array $payload,bool $curated=false):array {
        $out=[];foreach($payload['query']['pages']??[] as $p){
            $i=$p['imageinfo'][0]??[];$m=$i['extmetadata']??[];
            $title=(string)($p['title']??'');$thumb=(string)($i['thumburl']??'');$source=(string)($i['descriptionurl']??'');
            $license=self::plain($m['LicenseShortName']['value']??'');$licenseUrl=self::plain($m['LicenseUrl']['value']??'');$artist=self::plain($m['Artist']['value']??'');$credit=self::plain($m['Credit']['value']??'');$attribution=self::plain($m['Attribution']['value']??'');
            $categories=self::plain($m['Categories']['value']??'');$desc=self::plain($m['ImageDescription']['value']??'');$context=$title.' '.$categories.' '.$desc;
            if(!in_array($i['mime']??'',['image/jpeg','image/png'],true)||($i['width']??0)<640||($i['height']??0)<360||!self::thumb_ok($thumb)||!preg_match('~^https://commons\.wikimedia\.org/wiki/File:~i',$source))continue;
            if(!$artist||!self::valid_license($license,$licenseUrl)||!empty($m['Restrictions']['value']))continue;
            if(!$curated&&(!preg_match('~ski(?:ing|gebiet|resort|area|lift|slope)|skigebiet|skiare[aá]l|sjezdov|piste|pisten|zjazd|lyžiarsk|lyžov|chairlift|sessellift|seilbahn|lanovk|télésiège|snowpark~iu',$context)||!preg_match('~winter|snow|schnee|ski|piste|zima|sníh|sneh|neige|ś nieg|śnieg~iu',$title.' '.$desc)))continue;
            if(!$curated&&preg_match('~portrait|selfie|logo|flag|map\b|karte\b|schild|sign\b|ticket|poster|advertis|people in|athlete|podium|medal|world cup|weltcup|race bib~iu',$title.' '.$categories))continue;
            $out[$source]=['title'=>str_replace('_',' ',preg_replace('~^File:|\.(jpe?g|png)$~i','',$title)),'image'=>$thumb,'source'=>$source,'author'=>$attribution?:$artist,'credit'=>$credit,'license'=>$license,'license_url'=>preg_replace('~^http:~','https:',$licenseUrl),'date'=>self::plain($m['DateTimeOriginal']['value']??'')];
            if(count($out)>=5)break;
        }return array_values($out);
    }
    private static function query(array $q):?array {
        $q+=['action'=>'query','format'=>'json','formatversion'=>2,'prop'=>'imageinfo','iiprop'=>'url|mime|size|extmetadata','iiurlwidth'=>960,'iiextmetadatafilter'=>'Artist|Credit|Attribution|LicenseShortName|LicenseUrl|DateTimeOriginal|ImageDescription|Categories|Restrictions','maxlag'=>5];
        $r=wp_safe_remote_get(self::API.'?'.http_build_query($q,'','&',PHP_QUERY_RFC3986),['timeout'=>12,'redirection'=>0,'limit_response_size'=>1600000,'user-agent'=>'AdrenalineHory/0.2.6 (https://adrenalinerace.eu/; contact: '.get_option('admin_email').')','headers'=>['Accept'=>'application/json']]);
        if(is_wp_error($r)||wp_remote_retrieve_response_code($r)!==200)return null;
        $j=json_decode(wp_remote_retrieve_body($r),true);return is_array($j)&&!isset($j['error'])?$j:null;
    }
    public static function tick():void {
        if(get_transient('arh_gallery_lock'))return;set_transient('arh_gallery_lock',1,180);
        try{
            $ids=get_posts(['post_type'=>'arh_resort','post_status'=>'publish','fields'=>'ids','posts_per_page'=>2,'orderby'=>'ID','order'=>'ASC','meta_query'=>['relation'=>'OR',['key'=>'_arh_gallery_checked','compare'=>'NOT EXISTS'],['key'=>'_arh_gallery_checked','value'=>time()-30*86400,'compare'=>'<','type'=>'NUMERIC']]]);
            foreach($ids as $id){
                $lat=get_post_meta($id,'_arh_lat',true);$lon=get_post_meta($id,'_arh_lng',true);
                if(!is_numeric($lat)||!is_numeric($lon)||abs((float)$lat)>90||abs((float)$lon)>180){update_post_meta($id,'_arh_gallery_checked',time());continue;}
                $p=self::query(['generator'=>'geosearch','ggscoord'=>round((float)$lat,5).'|'.round((float)$lon,5),'ggsradius'=>2500,'ggsnamespace'=>6,'ggsprimary'=>'all','ggslimit'=>30]);
                if($p===null){update_post_meta($id,'_arh_gallery_error','Commons API nedostupné');update_post_meta($id,'_arh_gallery_checked',time()-29*86400);continue;}
                $images=self::parse($p);if(!$images){$wide=self::query(['generator'=>'geosearch','ggscoord'=>round((float)$lat,5).'|'.round((float)$lon,5),'ggsradius'=>5000,'ggsnamespace'=>6,'ggsprimary'=>'all','ggslimit'=>50]);if($wide!==null)$images=self::parse($wide);}$old=get_post_meta($id,'_arh_gallery',true);$curated=get_post_meta($id,'_arh_gallery_curated',true);
                if(!$curated&&$images)update_post_meta($id,'_arh_gallery',$images);
                // Keep last known licensed images on a transient empty query.
                update_post_meta($id,'_arh_gallery_checked',time());delete_post_meta($id,'_arh_gallery_error');
            }
            update_option('arh_gallery_log',gmdate('c').' · '.count($ids).' areálů',false);
        }finally{delete_transient('arh_gallery_lock');}
    }
    private static function missing(int $id,string $key,$value):void {if($value!==''&&get_post_meta($id,'_arh_'.$key,true)==='')update_post_meta($id,'_arh_'.$key,$value);}
    /** Known Commons files checked individually. Use standardized Commons thumbnail paths, no copied large photos. */
    public static function flachau_photos():array {
        $rows=[['Flachau_4.Piste.jpg','Sjezdovka s výhledem na Dachstein','Vitold Muratov','CC BY-SA 3.0','https://creativecommons.org/licenses/by-sa/3.0/','2011-12'],['Chair_lift_in_Flachau.jpg','Lanovka ve Flachau','Vitold Muratov','CC BY-SA 4.0','https://creativecommons.org/licenses/by-sa/4.0/','2013-12-31'],['Flachau_spacejet3.jpg','Osmisedačka Spacejet 3','Geri610','Public domain','https://commons.wikimedia.org/wiki/File:Flachau_spacejet3.jpg','2006-12-31']];
        $out=[];foreach($rows as [$file,$title,$author,$license,$licenseUrl,$date]){$hash=md5($file);$enc=rawurlencode($file);$out[]=['title'=>$title,'image'=>'https://upload.wikimedia.org/wikipedia/commons/thumb/'.$hash[0].'/'.substr($hash,0,2).'/'.$enc.'/960px-'.$enc,'source'=>'https://commons.wikimedia.org/wiki/File:'.$enc,'author'=>$author,'credit'=>'','license'=>$license,'license_url'=>$licenseUrl,'date'=>$date];}return $out;
    }
    public static function seed_026():void {
        if(get_option('arh_gallery_seed_026'))return;
        $rows=[
            'klinovec'=>[['Jáchymov_Klínovec_lub_2023-02-01.jpg','Zimní sporty na Klínovci','Britta Beck','2023-02-01']],
            'harrachov'=>[['Harrachov,_sníh.jpg','Zimní pohled v Harrachově','Aktron','2019-12-18']],
        ];
        foreach($rows as $slug=>$photos){$ids=get_posts(['post_type'=>'arh_resort','name'=>$slug,'post_status'=>'publish','fields'=>'ids','posts_per_page'=>1]);if(!$ids)continue;$id=(int)$ids[0];$old=get_post_meta($id,'_arh_gallery',true);$list=is_array($old)?$old:[];
            foreach($photos as [$file,$title,$author,$date]){$hash=md5($file);$enc=rawurlencode($file);$source='https://commons.wikimedia.org/wiki/File:'.$enc;if(in_array($source,array_column($list,'source'),true))continue;$list[]=['title'=>$title,'image'=>'https://upload.wikimedia.org/wikipedia/commons/thumb/'.$hash[0].'/'.substr($hash,0,2).'/'.$enc.'/960px-'.$enc,'source'=>$source,'author'=>$author,'credit'=>'','license'=>'CC BY-SA 4.0','license_url'=>'https://creativecommons.org/licenses/by-sa/4.0/','date'=>$date];}
            update_post_meta($id,'_arh_gallery',array_slice($list,0,5));
            // Avoid losing curated photographs on a later refresh; unfilled profiles still use the automated queue.
            update_post_meta($id,'_arh_gallery_curated',1);
        }
        update_option('arh_gallery_seed_026',1,false);
    }
    public static function seed():void {
        if(get_option(self::SEED))return;
        // Approximate locations near entry to the ski areas. Flachau, Saalbach, Planai and Kaprun sources checked 2026-12-03.
        $rows=[
            ['Flachau','Salcbursko',47.349,13.386,'https://www.snow-space.com/en/winter/region/villages/flachau','https://www.snow-space.com/en/winter/information-ski-resort/live/webcams/flachau','https://www.snow-space.com/en/winter/information-ski-resort/live/snow-depth-flachau-wagrain-st.johann','https://www.snow-space.com/en/winter/ski-resort-salzburg/facts/piste-map','https://tickets.snow-space.com/en/winter/support/prices','Východní část Snow Space Salzburg, propojená s Wagrainem a St. Johannem. Celá tato oblast nabízí 120 km tratí; s navazujícími oblastmi přes Panorama Link přibližně 210 km.'],
            ['Saalbach – Hinterglemm','Salcbursko',47.391,12.636,'https://www.saalbach.com/en/winter/ski-resort','','','','','Skicircus Saalbach Hinterglemm Leogang Fieberbrunn: 270 km tratí v celém propojeném areálu.'],
            ['Kitzbühel – KitzSki','Tyrolsko',47.446,12.389,'https://www.kitzski.at/','https://www.kitzski.at/en/current-info/webcams.html','','','','Lyžování v Kitzbühelských Alpách, oblast Hahnenkammu.'],
            ['Schladming – Planai','Štýrsko',47.388,13.694,'https://www.planai.at/en/activities/skiing','https://www.planai.at/en/info-service/webcams-weather/webcam','','https://www.planai.at/en/activities/skiing/slopepanorama','','Planai a Hochwurzen patří k propojené čtyřhorské oblasti Schladming.'],
            ['Kaprun – Kitzsteinhorn','Salcbursko',47.224,12.724,'https://www.kitzsteinhorn.at/en','','','','','Ledovcové lyžování nad Kaprunem, propojení s Maiskogelem.'],
            ['St. Anton am Arlberg','Tyrolsko',47.128,10.264,'https://www.skiarlberg.at/','','','','','Lyžařská oblast Arlberg.'],
            ['Mayrhofen','Tyrolsko',47.162,11.865,'https://www.mayrhofner-bergbahnen.com/','','','','','Lyžování na Penkenu a Ahornu v údolí Zillertal.'],
            ['Hintertuxer Gletscher','Tyrolsko',47.105,11.670,'https://www.hintertuxergletscher.at/en/','','','','','Ledovcový areál na konci údolí Tuxertal.'],
            ['Stubaier Gletscher','Tyrolsko',46.999,11.156,'https://www.stubaier-gletscher.com/','','','','','Vysokohorský ledovcový areál v údolí Stubaital.'],
            ['Serfaus – Fiss – Ladis','Tyrolsko',47.038,10.606,'https://www.serfaus-fiss-ladis.at/','','','','','Propojená lyžařská oblast nad údolím Innu.'],
            ['Hochficht','Horní Rakousko',48.736,13.923,'https://www.hochficht.at/','','','','','Lyžování v oblasti Šumavy nedaleko české hranice.']
        ];
        foreach($rows as [$name,$region,$lat,$lon,$site,$cam,$report,$piste,$price,$intro]){
            $slug=sanitize_title($name);$ids=get_posts(['post_type'=>'arh_resort','name'=>$slug,'post_status'=>'any','fields'=>'ids','posts_per_page'=>1]);
            if(!$ids){$id=wp_insert_post(['post_type'=>'arh_resort','post_title'=>$name,'post_name'=>$slug,'post_status'=>'publish'],true);}else{$id=$ids[0];}
            if(is_wp_error($id)||!$id)continue;$id=(int)$id;
            foreach(['country'=>'AT','region'=>$region,'lat'=>$lat,'lng'=>$lon,'official_url'=>$site,'camera_url'=>$cam,'report_url'=>$report,'piste_url'=>$piste,'price_url'=>$price,'skipass_url'=>$price,'intro'=>$intro] as $k=>$v)self::missing($id,$k,$v);
            if($slug==='flachau'){
                self::missing($id,'gallery',self::flachau_photos());self::missing($id,'gallery_curated',1);
                self::missing($id,'auto_price',['text'=>'od 69 EUR · 1 den / dospělý','note'=>'Hlavní sezóna 2026/27, online včasný nákup; cena se mění podle termínu a poptávky.','url'=>$price,'checked_at'=>'2026-12-03','season'=>'2026/27']);
            }
            if($slug==='saalbach-hinterglemm')foreach(['piste_km'=>'270','blue_km'=>'140','red_km'=>'112','black_km'=>'18'] as $k=>$v)self::missing($id,$k,$v);
        }
        update_option(self::SEED,1,false);
    }
}
