<?php
defined('ABSPATH') || exit;
/** OpenSkiData (ODbL): only independently matched mapped terrain statistics. */
final class ARH_Terrain {
    const URL='https://tiles.openskimap.org/geojson/ski_areas.geojson';
    const CREDIT='OpenSkiData / OpenSkiMap.org, © OpenStreetMap contributors (ODbL), Skimap.org, Who’s On First, © Mapterhorn';
    const CRON='arh_terrain_daily';
    public static function schedule():void {
        if(!wp_next_scheduled(self::CRON))wp_schedule_event(time()+90,'daily',self::CRON);
    }
    private static function norm(string $s):string {
        return preg_replace('/[^a-z0-9]+/','',strtolower(remove_accents($s)))??'';
    }
    private static function name_keys(string $name):array {
        $parts=[$name];
        $parts[]=preg_replace('~^(ski\s*area|ski\s*resort|skiareál|skiareal|lyžiarske stredisko|ośrodek narciarski|skigebiet)\s+~iu','',$name)??$name;
        return array_values(array_unique(array_filter(array_map([self::class,'norm'],$parts))));
    }
    /** Bounded stream parser: memory is proportional to the largest single feature, not the file. */
    public static function features($f):Generator {
        $started=false;$ended=false;$buffer='';$depth=0;$quoted=false;$escaped=false;$obj='';$count=0;$bytes=0;
        while(!feof($f)){
            $chunk=fread($f,65536);if($chunk===false)throw new RuntimeException('Čtení GeoJSON selhalo.');$bytes+=strlen($chunk);if($bytes>67108864)throw new RuntimeException('Rozbalený GeoJSON překročil limit.');
            if(!$started){$buffer.=$chunk;if(!preg_match('/"features"\s*:\s*\[/',$buffer,$m,PREG_OFFSET_CAPTURE)){if(strlen($buffer)>65536)throw new RuntimeException('Chybí pole features.');continue;} $chunk=substr($buffer,$m[0][1]+strlen($m[0][0]));$buffer='';$started=true;}
            $n=strlen($chunk);
            for($i=0;$i<$n;$i++){
                $c=$chunk[$i];
                if(!$depth){if($c==='{' ){$depth=1;$obj='{';}elseif($c===']'){$ended=true;break;}elseif(!ctype_space($c)&&$c!==',')throw new RuntimeException('Neplatné pole GeoJSON.');continue;}
                $obj.=$c;
                if(strlen($obj)>3000000)throw new RuntimeException('Příliš velká jednotlivá geometrie.');
                if($quoted){if($escaped)$escaped=false;elseif($c==='\\')$escaped=true;elseif($c==='"')$quoted=false;continue;}
                if($c==='"'){$quoted=true;continue;}
                if($c==='{')$depth++;
                elseif($c==='}'&&--$depth===0){$p=json_decode($obj,true,64,JSON_THROW_ON_ERROR);$obj='';if(!is_array($p))throw new RuntimeException('Neplatný prvek.');$count++;yield $p;}
            }
            if($ended)break;
        }
        if(!$started||!$ended||$depth||!$count)throw new RuntimeException('Neúplný GeoJSON soubor.');
    }
    public static function parse(array $feature):?array {
        $p=$feature['properties']??[];$name=$p['name']??null;
        $b=$p['statistics']['runs']['byActivity']['downhill']['byDifficulty']??null;
        if(!is_string($name)||trim($name)===''||!is_array($b)||!$b||($p['runConvention']??'')!=='europe'||($p['status']??'')!=='operating')return null;
        $countries=[];foreach($p['places']??[] as $place){$c=strtoupper((string)($place['iso3166_1Alpha2']??''));if(in_array($c,ARH_Data::COUNTRIES,true))$countries[]=$c;}
        if(!$countries)return null;
        $center=$p['viewportHint']['center']??(($feature['geometry']['type']??'')==='Point'?$feature['geometry']['coordinates']??null:null);
        if(!is_array($center)||!is_numeric($center[0]??null)||!is_numeric($center[1]??null))return null;
        $sum=0.;$length=[];$counts=[];
        $colors=['novice'=>'green','easy'=>'blue','intermediate'=>'red','advanced'=>'black','expert'=>'black','freeride'=>'orange','extreme'=>'orange','other'=>'other'];
        foreach($b as $difficulty=>$stats){$v=$stats['lengthInKm']??null;if(!is_numeric($v)||$v<0||$v>1500)continue;$v=(float)$v;$sum+=$v;$color=$colors[$difficulty]??'other';$length[$color]=($length[$color]??0)+$v;if(is_numeric($stats['count']??null)&&$stats['count']>=0)$counts[$color]=($counts[$color]??0)+(int)$stats['count'];}
        if($sum<=0||$sum>2000)return null;
        $lifts=0;$hasLifts=false;foreach($p['statistics']['lifts']['byType']??[] as $v)if(is_numeric($v['count']??null)&&$v['count']>=0){$hasLifts=true;$lifts+=(int)$v['count'];}
        $res=['name'=>sanitize_text_field($name),'countries'=>array_values(array_unique($countries)),'lat'=>(float)$center[1],'lng'=>(float)$center[0],'total_km'=>round($sum,2),'length'=>array_map(static fn($v)=>round($v,2),$length),'counts'=>$counts,'lifts'=>$hasLifts?$lifts:null,'min_elevation'=>is_numeric($p['statistics']['minElevation']??null)?(int)$p['statistics']['minElevation']:null,'max_elevation'=>is_numeric($p['statistics']['maxElevation']??null)?(int)$p['statistics']['maxElevation']:null,'source_url'=>!empty($p['id'])?'https://openskimap.org/?obj='.rawurlencode((string)$p['id']):'https://openskimap.org/'];
        if(abs($res['lat'])>90||abs($res['lng'])>180)return null;
        return $res;
    }
    private static function km(float $a,float $b,float $c,float $d):float {return 111.2*hypot($a-$c,($b-$d)*cos(deg2rad(($a+$c)/2)));}
    public static function tick():void {
        if(get_transient('arh_terrain_lock')||(int)get_option('arh_terrain_attempt',0)>time()-86400)return;
        set_transient('arh_terrain_lock',1,600);update_option('arh_terrain_attempt',time(),false);
        $file='';$f=null;
        try{
            if(!function_exists('wp_tempnam'))require_once ABSPATH.'wp-admin/includes/file.php';
            $file=wp_tempnam('arh-ski-areas.geojson');if(!$file)throw new RuntimeException('Nelze vytvořit dočasný soubor.');
            $r=wp_safe_remote_get(self::URL,['timeout'=>65,'redirection'=>0,'stream'=>true,'filename'=>$file,'limit_response_size'=>33554432,'headers'=>['Accept'=>'application/geo+json, application/json','Accept-Encoding'=>'identity'],'user-agent'=>'AdrenalineHory/0.2.3 (+'.home_url('/').')']);
            if(is_wp_error($r)||wp_remote_retrieve_response_code($r)!==200)throw new RuntimeException('OpenSkiData: HTTP nebo síťová chyba.');
            $f=fopen($file,'rb');if(!$f)throw new RuntimeException('Soubor nelze otevřít.');
            if(fread($f,2)==="\x1f\x8b"){fclose($f);$f=fopen('compress.zlib://'.$file,'rb');if(!$f)throw new RuntimeException('Gzip nelze otevřít.');}else rewind($f);
            $rows=[];foreach(self::features($f) as $feature){$row=self::parse($feature);if(!$row)continue;foreach($row['countries'] as $c)foreach(self::name_keys($row['name']) as $n)$rows[$c][$n][]=$row;}
            if(!$rows)throw new RuntimeException('Zdroj neobsahuje podporovaná data.');
            $ids=get_posts(['post_type'=>'arh_resort','post_status'=>'publish','fields'=>'ids','posts_per_page'=>-1]);$matched=0;$export=[];
            foreach($ids as $id){$c=(string)get_post_meta($id,'_arh_country',true)?:'CZ';$lat=get_post_meta($id,'_arh_lat',true);$lon=get_post_meta($id,'_arh_lng',true);if(!is_numeric($lat)||!is_numeric($lon))continue;$possible=[];
                foreach(self::name_keys(get_the_title($id)) as $n)foreach($rows[$c][$n]??[] as $row){$dist=self::km((float)$lat,(float)$lon,$row['lat'],$row['lng']);if($dist<=8)$possible[$row['source_url']]=[$dist,$row];}
                $possible=array_values($possible);usort($possible,static fn($a,$b)=>$a[0]<=>$b[0]);if(count($possible)!==1){$old=get_post_meta($id,'_arh_terrain',true);if(is_array($old)&&isset($old['source_url']))$export[]=$old;continue;} // do not silently merge similarly named areas
                $row=$possible[0][1];$row['checked_at']=gmdate('c');$row['country']=$c;
                update_post_meta($id,'_arh_terrain',$row);$export[]=$row;$matched++;
            }
            update_option('arh_terrain_export',$export,false);
            update_option('arh_terrain_log',gmdate('c').' · '.$matched.' areálů spárováno.',false);
        }catch(Throwable $e){update_option('arh_terrain_log',gmdate('c').' · '.$e->getMessage(),false);}
        finally{if(is_resource($f))fclose($f);if($file&&is_file($file))@unlink($file);delete_transient('arh_terrain_lock');}
    }
    public static function rest():void {
        // Static derived ODbL terrain data only; no membership, personal or paid-only live data.
        register_rest_route('arh/v1','/open-terrain',['methods'=>'GET','permission_callback'=>'__return_true','callback'=>static fn()=>rest_ensure_response(['license'=>'https://opendatacommons.org/licenses/odbl/1-0/','attribution'=>self::CREDIT,'source'=>self::URL,'areas'=>get_option('arh_terrain_export',[])])]);
    }
}
