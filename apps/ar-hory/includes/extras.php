<?php
defined('ABSPATH') || exit;
/** Source-based enrichment; manual values remain separate and have priority. */
final class ARH_Extras {
    private static function set_missing(int $id,string $key,$value):void {if($value!==''&&(($old=get_post_meta($id,'_arh_'.$key,true))===''||(is_string($old)&&ARH_Live::url($id,$key,$old)==='')))update_post_meta($id,'_arh_'.$key,$value);}
    public static function seed():void {
        if(get_option('arh_seeded_023'))return;
        // Coordinates are approximate resort positions. The official links below were checked against public operator pages.
        $rows=[
            ['Białka Tatrzańska – Kotelnica','Podhalí',49.390,20.103,'https://bialkatatrzanska.pl/','https://bialkatatrzanska.pl/kamery/','https://bialkatatrzanska.pl/warunki-narciarskie/','https://bialkatatrzanska.pl/zima/cennik/',''],
            ['Czarna Góra Resort','Králický Sněžník',50.258,16.817,'https://czarnagora.pl/','https://czarnagora.pl/kamery','https://czarnagora.pl/en/komunikat-narciarski','https://czarnagora.pl/cennik','https://czarnagora.pl/mapa'],
            ['Zieleniec Sport Arena','Orlické hory',50.338,16.390,'https://zieleniec.pl/','','','https://zieleniec.pl/zima/cennik',''],
            ['Rusiń-Ski','Podhalí',49.352,20.117,'https://www.rusin-ski.pl/','https://www.rusin-ski.pl/kamera-rusin-ski','','',''],
            ['Kasprowy Wierch','Tatry',49.232,19.982,'https://www.pkl.pl/kasprowy-wierch/kasprowy.html','','https://www.pkl.pl/pistes.html?setlang=2','','']
        ];
        foreach($rows as [$name,$region,$lat,$lng,$site,$cam,$report,$price,$map]){
            $slug=sanitize_title($name);$ids=get_posts(['post_type'=>'arh_resort','name'=>$slug,'post_status'=>'any','fields'=>'ids','posts_per_page'=>1]);
            $id=$ids[0]??wp_insert_post(['post_type'=>'arh_resort','post_title'=>$name,'post_name'=>$slug,'post_status'=>'publish'],true);if(is_wp_error($id)||!$id)continue;
            foreach(['country'=>'PL','region'=>$region,'lat'=>$lat,'lng'=>$lng,'official_url'=>$site,'camera_url'=>$cam,'report_url'=>$report,'price_url'=>$price,'piste_url'=>$map,'skipass_url'=>$price] as $k=>$v)self::set_missing((int)$id,$k,$v);
        }
        // Concrete, dated reference prices from the operators. A failed refresh never invents or changes a price.
        $known=[
            'klinovec'=>['https://klinovec.cz/cenik/','1 250 CZK · 1 den / dospělý','Ceník denního jízdného; cena při pokladně, online se může lišit.'],
            'zermatt'=>['https://www.matterhornparadise.ch/en/information/tickets-prices/ski-passes','od 89 CHF · 1 den / dospělý','Zima 2026/27, Zermatt bez Cervinie; minimum platí jen ve vybraných termínech.'],
            'val-thorens'=>['https://www.valthorens.com/en/ski/forfaits/forfait-journee/','66,10 EUR / 73,50 EUR · 1 den / dospělý','Val Thorens–Orelle: 21.11.–18.12.2026 / 19.12.2026–2.5.2027.']
        ];
        foreach($known as $slug=>[$url,$text,$note]){
            $ids=get_posts(['post_type'=>'arh_resort','name'=>$slug,'post_status'=>'publish','fields'=>'ids','posts_per_page'=>1]);if(!$ids)continue;$id=(int)$ids[0];
            self::set_missing($id,'price_url',$url);self::set_missing($id,'skipass_url',$url);
            self::set_missing($id,'auto_price',['text'=>$text,'note'=>$note,'url'=>$url,'checked_at'=>'2026-12-03','season'=>'2026/27']);
        }
        update_option('arh_seeded_023',1,false);
    }
    public static function host(string $url):string {return preg_replace('/^www\./','',strtolower((string)wp_parse_url($url,PHP_URL_HOST)))??'';}
    public static function absolute(string $base,string $url):string {
        $url=trim($url);if($url===''||$url[0]==='#')return '';
        if(str_starts_with($url,'//'))$url='https:'.$url;
        if(!preg_match('~^[a-z][a-z0-9+.-]*:~i',$url)){
            $host=wp_parse_url($base,PHP_URL_HOST);if(!$host)return '';
            if(str_starts_with($url,'/'))$url='https://'.$host.$url;
            else{$p=(string)wp_parse_url($base,PHP_URL_PATH);$dir=str_ends_with($p,'/')?$p:dirname($p).'/';$url='https://'.$host.'/'.ltrim($dir.$url,'/');}
        }
        if(!preg_match('~^https://~i',$url))return '';
        return esc_url_raw($url,['https']);
    }
    /** Follow only same-site HTTPS redirects; WordPress validates external IPs. */
    public static function fetch(string $url,int $max):?array {
        $host=self::host($url);if(!$host||!preg_match('~^https://~i',$url))return null;
        for($i=0;$i<=2;$i++){
            $r=wp_safe_remote_get($url,['timeout'=>6,'redirection'=>0,'limit_response_size'=>$max,'user-agent'=>'AdrenalineHory/0.2.3 (+'.home_url('/').')']);
            if(is_wp_error($r))return null;$code=wp_remote_retrieve_response_code($r);
            if($code===200)return ['body'=>wp_remote_retrieve_body($r),'url'=>$url];
            if(!in_array($code,[301,302,303,307,308],true))return null;
            $url=self::absolute($url,(string)wp_remote_retrieve_header($r,'location'));if(!$url||self::host($url)!==$host)return null;
        }return null;
    }
    public static function facebook_profile(string $url):string {
        if(self::host($url)!=='facebook.com'&&self::host($url)!=='m.facebook.com')return '';
        $path=trim((string)wp_parse_url($url,PHP_URL_PATH),'/');
        if(!preg_match('~^[a-zA-Z0-9._-]+$~',$path)||preg_match('~^(share|sharer\.php|share\.php|profile\.php|login|dialog|plugins|help|watch|reel|posts|groups|events|permalink\.php|photo\.php|privacy|pages|people)$~i',$path))return '';
        return 'https://www.facebook.com/'.$path.'/';
    }
    public static function discover(int $id,string $url,DOMDocument $doc):void {
        $host=self::host($url);
        foreach($doc->getElementsByTagName('a') as $a){
            $href=self::absolute($url,$a->getAttribute('href'));if(!$href)continue;$h=self::host($href);$path=(string)wp_parse_url($href,PHP_URL_PATH);$label=$path.' '.$a->textContent;
            $fb=self::facebook_profile($href);if($fb){self::set_missing($id,'facebook_url',$fb);continue;}
            if($h==='instagram.com'&&preg_match('~^/[a-zA-Z0-9._]+/?$~',$path)&&!preg_match('~^/(p|reel|accounts|explore|stories)/?$~i',$path)){self::set_missing($id,'instagram_url',$href);continue;}
            if($host!==$h)continue;
            if(preg_match('~web.?cam|web.?kamer|livecam|kamera|kamer[ay]|caméra~iu',$label))self::set_missing($id,'camera_url',$href);
            if(preg_match('~snow.?report|sněhové zpravodajství|snehov[eé] spr[aá]vy|schneebericht|bulletin neige|warunki narciarskie|komunikat narciarski|ski conditions~iu',$label))self::set_missing($id,'report_url',$href);
            if(preg_match('~skipass|ski.?pass|skipas|forfait|lift.?ticket|karnet~iu',$label)&&!preg_match('~pujcov|půjčov|rental|skischool|ski school|lyžařsk[aá] škola|summer|l[eé]to|bike|grupp|group|szko[lł]|school~iu',$label))self::set_missing($id,'skipass_url',$href);
            if(preg_match('~piste.?map|mapa sjezdovek|mapa areálu|pistenplan|plan des pistes|mapa ośrodka~iu',$label))self::set_missing($id,'piste_url',$href);
            if(preg_match('~c[eé]n[ií]k|cennik|price.?list|prices|tarifs?|preise|tickets-prices~iu',$label)&&preg_match('~ski.?pass|skipas|forfait|karnet|zima|winter|cenik/?$|cennik/?$~iu',$label)&&!preg_match('~pujcov|půjčov|rental|skischool|ski school|summer|l[eé]to|bike|grupp|group|szko[lł]|school|ubytov|accommodation~iu',$label))self::set_missing($id,'price_url',$href);
        }
        foreach($doc->getElementsByTagName('link') as $node){$type=$node->getAttribute('type');if(str_contains(strtolower($node->getAttribute('rel')),'alternate')&&preg_match('~application/(rss|atom)\+xml~i',$type)){$feed=self::absolute($url,$node->getAttribute('href'));if(self::host($feed)===$host&&!str_contains($feed,'comments')){self::set_missing($id,'news_feed_url',$feed);break;}}}
    }
    public static function doc(string $html):?DOMDocument {
        if(!class_exists('DOMDocument')||$html==='')return null;
        $d=new DOMDocument();if(!@$d->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING))return null;return $d;
    }
    private static function clean(string $s):string{return trim(preg_replace('/\s+/u',' ',str_replace(["\xc2\xa0","\xe2\x80\xaf"],' ',$s))??'');}
    public static function tables(DOMDocument $d):array {
        $tables=[];$xp=new DOMXPath($d);
        foreach($d->getElementsByTagName('table') as $t){
            $rows=[];foreach($t->getElementsByTagName('tr') as $r){$cells=[];foreach($r->childNodes as $cell)if($cell instanceof DOMElement&&in_array(strtolower($cell->tagName),['td','th'],true)){$cells[]=self::clean($cell->textContent);if((int)$cell->getAttribute('colspan')>1)$cells=array_merge($cells,array_fill(0,min(10,(int)$cell->getAttribute('colspan')-1),''));}if($cells)$rows[]=$cells;}
            $h=$xp->query('preceding::*[self::h2 or self::h3 or self::h4][1]',$t);$context=$h&&$h->length?self::clean($h->item(0)->textContent):'';
            $scope=[]; $heads=$xp->query('preceding::*[self::h1 or self::h2 or self::h3 or self::h4]',$t);if($heads){for($i=max(0,$heads->length-5);$i<$heads->length;$i++)$scope[]=self::clean($heads->item($i)->textContent);}
            if($rows)$tables[]=['rows'=>$rows,'context'=>$context,'scope'=>implode(' · ',$scope)];
        }return $tables;
    }
    /** Accept explicit currency and one price, not ranges, deposit or multi-day amounts. */
    public static function money(string $v,string $country):?string {
        $v=self::clean($v);$symbol=['CZ'=>'(?:CZK|Kč)','PL'=>'(?:PLN|zł)','CH'=>'CHF','SK'=>'(?:EUR|€)','AT'=>'(?:EUR|€)','DE'=>'(?:EUR|€)','FR'=>'(?:EUR|€)'][$country]??'';
        if(!$symbol)return null;$num='(?:\d{1,3}(?:[ .\x{2019}\x27]\d{3})+|\d+)(?:[,.]\d{1,2})?';
        if(!preg_match('~^(?:(od|from|ab|à partir de)\s+)?(?:('.$symbol.')\s*('.$num.')|('.$num.')\s*('.$symbol.'))\s*[°*]?\s*$~iu',$v,$m))return null;
        $raw=($m[3]??'')?:($m[4]??'');$normalized=str_replace([' ',"'",'’'],'',$raw);$normalized=preg_replace('/[.](?=\d{3}(?:[.,]|$))/','',$normalized);$n=(float)str_replace(',','.',$normalized);
        if($n<=0||$n>20000)return null;
        $cur=['CZ'=>'CZK','PL'=>'PLN','CH'=>'CHF'][$country]??'EUR';
        return (!empty($m[1])?'od ':'').rtrim(rtrim(number_format($n,2,',',' '),'0'),',').' '.$cur;
    }
    public static function parse_price(array $tables,string $country,string $host,string $page_text):?array {
        // Avoid silently using a previous winter's price. Explicit current-season marker required.
        $year=(int)gmdate('Y');if((int)gmdate('n')<7)$year--;$next=$year+1;
        $season=$year.'/'.substr((string)$next,-2);
        $seasonPattern='~'.$year.'\s*[/–—-]\s*(?:'.$next.'|'.substr((string)$next,-2).')~u';
        if(!preg_match($seasonPattern,$page_text))return null;
        $prices=[];
        foreach($tables as $t){$rows=$t['rows'];$context=$t['context'];if(preg_match('~group|skupin|szkol|school|schule|grupp|rent|pujcov|půjčov|summer|sommer|l[eé]to|bike|beginner|easy.?rider|extension|prolong~iu',$context))continue;
            $col=null;$localRows=[];
            foreach($rows as $cells){
                // Country-specific adapters for source layouts with explicit domains.
                if($host==='matterhornparadise.ch'&&preg_match('~^days$~i',$cells[0]??'')&&preg_match('~^Zermatt$~i',$cells[1]??''))$col=1;
                else foreach($cells as $i=>$c)if($i>0&&preg_match('~^(?:dosp[eě]l[ýí]|dospel[ýí]|adult[s]?|adulte[s]?|erwachsene[rn]?|normalny|doro[sś]li)(?:\b|\s|$)~iu',$c)){$col=$i;break;}
                if($col===null||!isset($cells[$col]))continue;
                $day=preg_match('~^(?:1\s*(?:den|deň|day|tag|jour|dzie[ńn])|jednodenní|celodenní|celodenný|day pass|tageskarte|1)$~iu',$cells[0]??'');
                if($host==='valthorens.com'&&preg_match('~1 day ski pass Val Thorens.Orelle~i',$context)&&preg_match('~^From\s+.+\s+to\s+.+$~i',$cells[0]??''))$day=true;
                if(!$day)continue;$money=self::money($cells[$col],$country);if(!$money)continue;
                $localRows[]=['amount'=>$money,'period'=>$cells[0]];
            }
            if(!$localRows)continue;
            if($host==='klinovec.cz'&&preg_match('~jednodenní|hodinové~iu',$context.' '.($rows[0][0]??'')))return ['text'=>$localRows[0]['amount'].' · 1 den / dospělý','note'=>'Denní jízdné; online cena se může lišit.','season'=>$season];
            if($host==='matterhornparadise.ch'&&preg_match('~^days$~i',$rows[0][0]??'')&&preg_match('~^Zermatt$~i',$rows[0][1]??''))return ['text'=>$localRows[0]['amount'].' · 1 den / dospělý','note'=>'Zermatt bez Cervinie; nejnižší cena jen ve vybraných termínech, viz ceník.','season'=>$season];
            if($host==='valthorens.com'&&preg_match('~1 day ski pass Val Thorens.Orelle~i',$context))return ['text'=>implode(' / ',array_column($localRows,'amount')).' · 1 den / dospělý','note'=>implode('; ',array_map(static fn($v)=>$v['period'].': '.$v['amount'],$localRows)),'season'=>$season];
            foreach($localRows as $v)$prices[$v['amount']]=true;
        }
        // Generic fallback deliberately requires exactly one unambiguous result from the winter ceník.
        if(count($prices)!==1)return null;
        return ['text'=>array_key_first($prices).' · 1 den / dospělý','note'=>'Orientační cena; dostupnost a termín ověř v ceníku.','season'=>$season];
    }
    public static function refresh_price(int $id,string $official):void {
        $url=(string)get_post_meta($id,'_arh_price_url',true);if(!$url)$url=(string)get_post_meta($id,'_arh_skipass_url',true);if(!$url||!ARH_Prices::related(self::host($url),self::host($official)))return;
        if(!preg_match('~^https://~i',$url)||preg_match('~\.(pdf|jpg|png)(?:\?|$)~i',$url))return;
        $r=self::fetch($url,1600000);if(!$r)return;
        $d=self::doc($r['body']);if(!$d)return;
        $tables=self::tables($d);$country=(string)get_post_meta($id,'_arh_country',true)?:'CZ';$text=self::clean($d->textContent);
        $p=ARH_Prices::parse($tables,$country,$text);
        if(!$p&&in_array(self::host($url),['klinovec.cz','matterhornparadise.ch','valthorens.com'],true))$p=self::parse_price($tables,$country,self::host($url),$text);
        if(!$p){update_post_meta($id,'_arh_price_error','Ceník nemá jednoznačnou aktuální denní cenu.');return;}
        $old=get_post_meta($id,'_arh_auto_price',true);if(is_array($old)&&!empty($old['rows'])&&empty($p['rows'])&&($old['season']??'')===($p['season']??''))return;
        $p['url']=$url;$p['checked_at']=gmdate('c');update_post_meta($id,'_arh_auto_price',$p);delete_post_meta($id,'_arh_price_error');
    }
    public static function parse_news(string $xml,string $official):array {
        if(!class_exists('DOMDocument')||stripos($xml,'<!DOCTYPE')!==false||strlen($xml)>1500000)return [];
        $d=new DOMDocument();if(!@$d->loadXML($xml,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING))return [];
        $xp=new DOMXPath($d);$out=[];
        foreach($xp->query('//*[local-name()="item" or local-name()="entry"]') as $item){
            $title=$xp->evaluate('string(*[local-name()="title"][1])',$item);
            $date=$xp->evaluate('string(*[local-name()="pubDate" or local-name()="published" or local-name()="date"][1])',$item);
            $ln=$xp->query('*[local-name()="link" and (not(@rel) or @rel="alternate")][1]',$item);$link=$ln&&$ln->length?($ln->item(0)->getAttribute('href')?:$ln->item(0)->textContent):'';
            $link=self::absolute($official,$link);$ts=strtotime($date);if(!$title||!$link||!$ts||$ts>time()+3600||$ts<time()-86400*90||self::host($link)!==self::host($official))continue;
            $out[$link]=['title'=>sanitize_text_field($title),'url'=>$link,'published_at'=>gmdate('c',$ts)];
        }
        uasort($out,static fn($a,$b)=>strcmp($b['published_at'],$a['published_at']));return array_slice(array_values($out),0,3);
    }
    public static function refresh_news(int $id,string $official):void {
        $url=(string)get_post_meta($id,'_arh_news_feed_url',true);if(!$url||self::host($url)!==self::host($official)||!preg_match('~^https://~i',$url))return;
        $r=self::fetch($url,1500000);if(!$r)return;
        $items=self::parse_news($r['body'],$official);update_post_meta($id,'_arh_news',$items);
    }
}
