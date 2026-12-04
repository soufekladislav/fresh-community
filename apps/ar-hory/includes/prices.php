<?php
defined('ABSPATH') || exit;
/** Structured public winter tariffs. Preserve dates, duration and price categories. */
final class ARH_Prices {
    public static function season():string {$y=(int)gmdate('Y')-((int)gmdate('n')<7?1:0);return $y.'/'.substr((string)($y+1),-2);}
    public static function duration(string $s):?int {
        $s=trim($s);
        if(preg_match('~^(?:jednodenní|celodenní|celodenný|day pass|tageskarte|1 day ski pass)$~iu',$s))return 1;
        if(preg_match('~^([1-7])\s*(?:den|deň|dny|dnů|dni|dní|day[s]?|tag[e]?|jour[s]?|dzie[ńn])(?:\s*\(\d{1,2}(?::\d{2})?\s*[-–]\s*\d{1,2}(?::\d{2})?\))?$~iu',$s,$m))return (int)$m[1];
        return null;
    }
    public static function category(string $s):?string {
        $s=trim($s);if(preg_match('~slev|discount|guest|hosta|family|rodin|group|skupin|special|karte|card|online|cash|poklad|school|schule~iu',$s))return null;
        if(preg_match('~junior.{0,8}senior|senior.{0,8}junior~iu',$s))return null;
        foreach(['adult'=>'dosp[eě]l[ýí]|dospel[ýí]|adults?|adultes?|erwachsene[rn]?|normalny|doro[sś]li','youth'=>'ml[aá]de[žz]|junior[s]?|youth|adolescents?|jugend(?:liche)?|m[lł]odzie[żz]','child'=>'d[eě]t[ií]|d[ií]t[eě]|deti|dieťa|child(?:ren)?|kinder?|enfants?|dzieci','senior'=>'senior[s]?|senio[řr]i|senioren'] as $k=>$re)if(preg_match('~^(?:'.$re.')(?:\b|\s|$)~iu',$s))return $k;
        return null;
    }
    public static function parse(array $tables,string $country,string $page):?array {
        $season=self::season();$year=(int)substr($season,0,4);$next=$year+1;
        // Current winter or explicit range spanning the two years. No archives from other winters.
        $pat='~'.$year.'\s*[/–—-]\s*(?:'.$next.'|'.substr((string)$next,-2).')\b~u';
        $dates='~\d{1,2}\.\s*\d{1,2}\.\s*'.$year.'\s*[-–—]\s*\d{1,2}\.\s*\d{1,2}\.\s*'.$next.'~u';
        if(!preg_match($pat,$page)&&!preg_match($dates,$page))return null;
        $archives=preg_match_all('~\b(20\d{2})\s*[/–—-]\s*(?:20\d{2}|\d{2})\b~u',$page,$matches)&&count(array_unique($matches[1]))>1;
        $out=[];$keys=[];$conflicts=[];
        foreach($tables as $t){
            $context=trim((string)($t['context']??''));$scope=trim((string)($t['scope']??$context));
            if(preg_match('~group|skupin|szkol|school|schule|grupp|rent|pujcov|půjčov|summer|sommer|l[eé]to|bike|beginner|easy.?rider|extension|prolong|touring|skialp|training|family|rodinn~iu',$scope))continue;
            if($archives&&!preg_match($pat,$scope)&&!preg_match($dates,$scope))continue;
            if(preg_match('~\b(20\d{2})\s*[/–—-]\s*(?:20\d{2}|\d{2})\b~u',$scope,$m)&&(int)$m[1]!==$year)continue;
            $label=trim(preg_replace('/\s+/u',' ',$context)??'');$label=self::clip($label,140);
            $cols=[];
            foreach($t['rows']??[] as $cells){
                $headers=[];foreach($cells as $i=>$c)if($i>0&&($cat=self::category((string)$c))&&!isset($headers[$cat]))$headers[$cat]=$i;
                if(isset($headers['adult'])){$cols=$headers;continue;}
                $days=self::duration((string)($cells[0]??''));if(!$days||!isset($cols['adult']))continue;
                $row=['duration'=>$days===1?'1 den':($days<5?$days.' dny':$days.' dnů'),'context'=>$label];
                foreach($cols as $cat=>$i){$value=ARH_Extras::money((string)($cells[$i]??''),$country);if($value!==null)$row[$cat]=$value;}
                if(!isset($row['adult']))continue;
                $key=$days.'|'.$label;
                if(isset($keys[$key])&&$keys[$key]!==$row){$conflicts[$key]=true;continue;}
                $keys[$key]=$row;
            }
        }
        foreach($keys as $k=>$row)if(!isset($conflicts[$k]))$out[]=$row;
        $day=array_values(array_filter($out,static fn($r)=>$r['duration']==='1 den'));
        if(!$day||count($out)>40)return null;
        $prices=array_values(array_unique(array_column($day,'adult')));
        // Multiple tariffs only if distinct, descriptive contexts survive; never invent a minimum.
        $text=count($prices)===1?$prices[0].' · 1 den / dospělý':'Denní skipas · více tarifů';
        return ['text'=>$text,'note'=>'Zima '.$season.' · ceny podle ceníku a uvedeného tarifu; před nákupem ověř termín.','season'=>$season,'rows'=>array_slice($out,0,20)];
    }
    private static function clip(string $s,int $max):string {return function_exists('mb_substr')?mb_substr($s,0,$max):implode('',array_slice(preg_split('//u',$s,-1,PREG_SPLIT_NO_EMPTY)?:[],0,$max));}
    public static function related(string $a,string $b):bool {return $a!==''&&$b!==''&&($a===$b||str_ends_with($a,'.'.$b)||str_ends_with($b,'.'.$a));}
    public static function seed():void {
        if(get_option('arh_prices_seed_026'))return;
        $rows=[
            'benecko'=>['https://www.benecko.info/cenik/','740 CZK online / 810 CZK pokladna · 1 den / dospělý','Zima 2026/27. Denní skipas 9–17 h; bez slevy na kartu hosta.',[
                ['duration'=>'1 den','context'=>'Online','adult'=>'740 CZK','child'=>'560 CZK'],['duration'=>'1 den','context'=>'Pokladna','adult'=>'810 CZK','child'=>'610 CZK'],['duration'=>'2 dny','context'=>'Online','adult'=>'1 460 CZK','child'=>'1 100 CZK'],['duration'=>'2 dny','context'=>'Pokladna','adult'=>'1 620 CZK','child'=>'1 210 CZK'],['duration'=>'6 dnů','context'=>'Online','adult'=>'3 770 CZK','child'=>'2 810 CZK'],['duration'=>'6 dnů','context'=>'Pokladna','adult'=>'4 150 CZK','child'=>'3 100 CZK']]],
            'saalbach-hinterglemm'=>['https://www.saalbach.com/en/winter/skitickets/peak-season','82 EUR · 1 den / dospělý','Ski ALPIN CARD · hlavní sezóna 19. 12. 2026 – 12. 3. 2027; nikoli dnešní cena.',[
                ['duration'=>'1 den','adult'=>'82 EUR','youth'=>'61,50 EUR','child'=>'41 EUR'],['duration'=>'2 dny','adult'=>'161 EUR','youth'=>'120,50 EUR','child'=>'80,50 EUR'],['duration'=>'3 dny','adult'=>'240 EUR','youth'=>'180 EUR','child'=>'120 EUR'],['duration'=>'6 dnů','adult'=>'440 EUR','youth'=>'330 EUR','child'=>'220 EUR']]],
            'lipno'=>['https://www.lipno.info/cenik.html','od 690 CZK · celodenní skipas','Dynamická cena pro celý areál; závisí na termínu a době nákupu. Ověř v e-shopu.',[]],
        ];
        foreach($rows as $slug=>[$url,$text,$note,$tariffs]){
            $ids=get_posts(['post_type'=>'arh_resort','name'=>$slug,'post_status'=>'publish','fields'=>'ids','posts_per_page'=>1]);if(!$ids)continue;$id=(int)$ids[0];
            if(!get_post_meta($id,'_arh_price_url',true))update_post_meta($id,'_arh_price_url',$url);
            if(!get_post_meta($id,'_arh_auto_price',true))update_post_meta($id,'_arh_auto_price',['text'=>$text,'note'=>$note,'url'=>$url,'checked_at'=>'2026-12-04','season'=>'2026/27','rows'=>$tariffs]);
        }
        update_option('arh_prices_seed_026',1,false);
    }
}
