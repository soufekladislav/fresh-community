<?php
/** Minimal PHP-level smoke tests; these do not substitute for WordPress staging. */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
const ABSPATH = '/tmp/';
const OBJECT = 'OBJECT';
class WP_Post {public $ID; public function __construct($id=0){$this->ID=$id;}}
class WP_Error {public function __construct(private string $message){}public function get_error_message():string{return $this->message;}}
class ARC_Premium {public static function can_open(int $id): bool {return $id === 7;}public static function root_id():int{return 101;}public static function root_url():string{return 'https://test.invalid/premium/';}}
function add_action(...$a){}function add_filter(...$a){}function add_shortcode(...$a){}function register_activation_hook(...$a){}function register_deactivation_hook(...$a){}
function absint($value){return abs((int)$value);}function home_url($path=''){return 'https://test.invalid'.$path;}
function get_page_by_path($path,$output,$type){return $path==='premium/hory'?new WP_Post(102):null;}
function get_permalink($p){return 'https://test.invalid/premium/hory/';}
function current_user_can($permission){return !empty($GLOBALS['admin']);}function get_current_user_id(){return $GLOBALS['user']??0;}
function is_wp_error($item){return $item instanceof WP_Error;}
function esc_url_raw($url,$protocols=[]){return $url;}function get_option($k,$d=null){return $d;}
function wp_safe_remote_get($url,$args){return $GLOBALS['response'];}
function wp_remote_retrieve_response_code($r){return $r['status']??500;}
function wp_remote_retrieve_header($r,$k){return $r['headers'][$k]??'';}
function wp_remote_retrieve_body($r){return $r['body']??'';}
function update_post_meta($id,$key,$val){$GLOBALS['meta'][$id][$key]=$val;}
function delete_post_meta($id,$key){unset($GLOBALS['meta'][$id][$key]);}
function get_post_meta($id,$key,$one){return $GLOBALS['meta'][$id][$key]??'';}
function check($ok,$msg){if(!$ok){fwrite(STDERR,"FAIL $msg\n");exit(1);}echo "PASS $msg\n";}
require dirname(__DIR__).'/ar-hory.php';
$apps=ARH_Hory::register_premium_app([['key'=>'ar-hory','label'=>'Připravujeme','status'=>'planned'],['key'=>'fit','status'=>'available']]);
check(count($apps)===2,'app placeholder replaced without duplication');
check($apps[0]['status']==='available' && $apps[0]['url']==='https://test.invalid/premium/hory/','app URL and status');
$apps2=ARH_Hory::register_premium_app([['key'=>'fit']]);
check(count($apps2)===2,'app inserted when absent');
$can = new ReflectionMethod(ARH_Hory::class,'can_open');
$GLOBALS['user']=0;check($can->invoke(null)===false,'anonymous blocked');
$GLOBALS['user']=7;check($can->invoke(null)===true,'paid member allowed');
$GLOBALS['user']=3;$GLOBALS['admin']=true;check($can->invoke(null)===true,'administrator preview allowed');
$GLOBALS['admin']=false;
$feed=new ReflectionMethod(ARH_Hory::class,'import_feed');
$GLOBALS['response']=['status'=>200,'headers'=>['content-type'=>'application/json; charset=utf-8'],
    'body'=>json_encode(['status'=>'open','snow_cm'=>0,'slopes_open'=>1,'lifts_total'=>2,
        'updated_at'=>'2026-12-02T07:00:00+01:00'])];
check($feed->invoke(null,10,'https://api.example.test/live')==='', 'valid feed imported');
check(($GLOBALS['meta'][10]['_arh_snow_cm']??'')==='0','zero snow is preserved');
check(($GLOBALS['meta'][10]['_arh_report_updated_at']??'')==='2026-12-02T06:00:00+00:00','source timestamp preserved in UTC');
$GLOBALS['response']['body']=json_encode(['status'=>'open','snow_cm'=>9999,'updated_at'=>'2037-01-01T10:00:00Z']);
check(str_contains($feed->invoke(null,10,'https://api.example.test/live'),'Neplatný čas'), 'future source timestamp rejected');
check(($GLOBALS['meta'][10]['_arh_snow_cm']??'')==='0','invalid feed cannot overwrite good data');
$GLOBALS['response']['body']=json_encode(['status'=>'partial','snow_cm'=>12]);
check($feed->invoke(null,10,'https://api.example.test/live')==='', 'timestamp-less feed accepted, time not invented');
check(!isset($GLOBALS['meta'][10]['_arh_report_updated_at']),'timestamp without source is removed');
echo "Smoke tests passed.\n";
function sanitize_text_field($s){return trim(strip_tags($s));}
function wp_parse_url($u,$c=-1){return parse_url($u,$c);}
check(ARH_Extras::money('1 250 Kč','CZ')==='1 250 CZK','CZK price');
check(ARH_Extras::money('66,10 €','FR')==='66,1 EUR','EUR price');
check(ARH_Extras::money('od 89 CHF','CH')==='od 89 CHF','CHF minimum');
check(ARH_Extras::money('120 zł','PL')==='120 PLN','PLN price');
check(ARH_Extras::money('100–200 Kč','CZ')===null,'price range not silently accepted');
$y=(int)gmdate('Y')-((int)gmdate('n')<7?1:0);$season=$y.'/'.($y+1);
$t=[['context'=>'Zimní ceník','rows'=>[['Doba','Dospělý'],['1 den','1 250 Kč']]]];
check(ARH_Extras::parse_price($t,'CZ','example.test',$season)['text']==='1 250 CZK · 1 den / dospělý','explicit current winter adult day price');
check(ARH_Extras::parse_price($t,'CZ','example.test','2020/21')===null,'old price rejected');
check(ARH_Extras::facebook_profile('https://www.facebook.com/ski.resort/')==='https://www.facebook.com/ski.resort/','public FB profile');
check(ARH_Extras::facebook_profile('https://www.facebook.com/sharer.php?u=example')==='','sharing URL not profile');
$f=['type'=>'Feature','geometry'=>['type'=>'Point','coordinates'=>[15,50]],'properties'=>['id'=>'demo','name'=>'Demo','status'=>'operating','runConvention'=>'europe','places'=>[['iso3166_1Alpha2'=>'CZ']],'statistics'=>['runs'=>['byActivity'=>['downhill'=>['byDifficulty'=>['easy'=>['lengthInKm'=>2,'count'=>3],'intermediate'=>['lengthInKm'=>1.5,'count'=>1],'advanced'=>['lengthInKm'=>1,'count'=>1],'expert'=>['lengthInKm'=>0.5,'count'=>1]]]]],'lifts'=>['byType'=>['chair_lift'=>['count'=>3]]]]]];
$row=ARH_Terrain::parse($f);check($row['total_km']===5.0&&$row['length']['black']===1.5&&$row['length']['blue']===2.0&&$row['lifts']===3,'terrain colors and total lengths');
$fp=fopen('php://temp','w+');fwrite($fp,json_encode(['type'=>'FeatureCollection','features'=>[$f,$f]]));rewind($fp);check(count(iterator_to_array(ARH_Terrain::features($fp)))===2,'stream features');fclose($fp);
$now=strtotime('2026-12-03T10:00:00Z');
$wsi='0-203-0-11606';$snow=['data'=>['data'=>['header'=>'STATION,ELEMENT,VTYPE,DT,VAL,FLAG,QUALITY','values'=>[[$wsi,'SCE','D','2026-12-03T06:00:00Z',0,'',0],[$wsi,'SNO','D','2026-12-02T06:00:00Z',2,'',0],[$wsi,'SCE','D','2026-12-03T08:00:00Z',99,'','invalid']]]]];
$v=ARH_Live::parse_snow($snow,$wsi,$now);check($v['cm']===0.0&&$v['new_cm']===null,'snow zero preserved; mismatched date and invalid quality ignored');
check(ARH_Live::parse_snow($snow,$wsi,$now+4*86400)===null,'expired snow rejected');
$camera=ARH_Live::parse_cameras('<h2>Test camera</h2><p>Position: 47.25, 13.56</p><img src="https://www.foto-webcam.eu/webcam/test/current/720.jpg">');check(count($camera)===1&&$camera[0]['name']==='Test camera','permitted camera index parsed');
$GLOBALS['meta'][10]['_arh_camera_checked_url']='https://example.test/old';$GLOBALS['meta'][10]['_arh_camera_code']=404;
check(ARH_Live::url(10,'camera_url','https://example.test/old')===''&&ARH_Live::url(10,'camera_url','https://example.test/new')!=='','only exact broken URL suppressed');
$GLOBALS['meta'][10]['_arh_camera_code']=403;check(ARH_Live::url(10,'camera_url','https://example.test/old')!=='','403 does not prove broken link');
check(ARH_Gallery::valid_license('CC BY-SA 4.0','https://creativecommons.org/licenses/by-sa/4.0/'),'gallery accepted attribution/share alike license');
check(!ARH_Gallery::valid_license('CC BY-NC 4.0','https://creativecommons.org/licenses/by-nc/4.0/'),'gallery rejects noncommercial license');
check(!ARH_Gallery::valid_license('CC BY 4.0','https://creativecommons.org/licenses/by-sa/4.0/'),'gallery rejects mismatched license');
$photo=['title'=>'File:Winter ski slope.jpg','imageinfo'=>[['mime'=>'image/jpeg','width'=>1600,'height'=>900,'thumburl'=>'https://upload.wikimedia.org/wikipedia/commons/thumb/a/ab/example.jpg/960px-example.jpg','descriptionurl'=>'https://commons.wikimedia.org/wiki/File:Example.jpg','extmetadata'=>['Artist'=>['value'=>'<a>Example author</a>'],'LicenseShortName'=>['value'=>'CC BY 4.0'],'LicenseUrl'=>['value'=>'https://creativecommons.org/licenses/by/4.0/'],'Categories'=>['value'=>'Ski pistes'],'DateTimeOriginal'=>['value'=>'2020-02-01']]]]];
$parsed=ARH_Gallery::parse(['query'=>['pages'=>[$photo]]]);check(count($parsed)===1&&$parsed[0]['author']==='Example author'&&$parsed[0]['date']==='2020-02-01','gallery parses author and photograph date');
$photo['title']='File:Portrait at ski slope.jpg';check(ARH_Gallery::parse(['query'=>['pages'=>[$photo]]])===[],'gallery skips portrait');
$photo['title']='File:Town hall.jpg';$photo['imageinfo'][0]['extmetadata']['Categories']['value']='Town halls';check(ARH_Gallery::parse(['query'=>['pages'=>[$photo]]])===[],'gallery rejects unrelated nearby photo');
check(count(ARH_Gallery::flachau_photos())===3&&ARH_Gallery::flachau_photos()[0]['author']==='Vitold Muratov','curated Flachau photos with credits');
$season=ARH_Prices::season();
$tariff=[['context'=>'Online','scope'=>'Zimní sezóna '.$season,'rows'=>[['Doba','Dospělí','Děti'],['1 den (9-17)','740 Kč','560 Kč'],['2 dny','1 460 Kč','1 100 Kč'],['4 hodiny','640 Kč','480 Kč']]],['context'=>'Pokladna','scope'=>'Zimní sezóna '.$season,'rows'=>[['Doba','Dospělí','Děti'],['1 den','810 Kč','610 Kč']]]];
$p=ARH_Prices::parse($tariff,'CZ','Zima '.$season);check(count($p['rows']??[])===3,'structured online and cash prices, excludes hourly rates');
check($p['rows'][0]['adult']==='740 CZK'&&$p['rows'][0]['child']==='560 CZK','adult and child price matched');
check(ARH_Prices::parse($tariff,'CZ','Zima 2020/21')===null,'structured stale season rejected');
check(ARH_Prices::parse([['context'=>'Léto','rows'=>$tariff[0]['rows']]],'CZ','Zima '.$season)===null,'summer tariff excluded');
check(ARH_Prices::parse([['context'=>'Online','rows'=>[['Doba','Dospělí'],['1 den','740 Kč'],['1 den','810 Kč']]]],'CZ','Zima '.$season)===null,'ambiguous unlabeled tariffs rejected');
check(ARH_Prices::duration('1 den (9-17)')===1&&ARH_Prices::duration('5/7 dnů')===null,'exact duration only');
check(ARH_Prices::related('tickets.snow-space.com','snow-space.com')&&!ARH_Prices::related('fake-snow-space.com','snow-space.com'),'related price source domain');
