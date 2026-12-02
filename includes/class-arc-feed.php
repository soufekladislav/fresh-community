<?php
defined('ABSPATH') || exit;
/** Bounded, viewer-specific feed snapshots. Authorization is checked again on every page. */
final class ARC_Feed {
    private const PAGE=15;
    private const MAX=750;
    /** Weighted round-robin: 6 friend, 4 public, 3 new article, 2 older per 15 when available. */
    public static function mix(array $buckets): array {
        $sequence=['friend','public','article','friend','older','public','friend','article','friend','public','older','friend','article','public','friend'];
        $index=[];$out=[];$seen=[];
        foreach(array_unique($sequence) as $key)$index[$key]=0;
        do {
            $added=false;
            foreach($sequence as $key){
                while(isset($buckets[$key][$index[$key]])){
                    $item=$buckets[$key][$index[$key]++];$id=$item['type'].':'.$item['id'];
                    if(isset($seen[$id]))continue;
                    $seen[$id]=1;$out[]=$item;$added=true;break;
                }
                if(count($out)>=self::MAX)return $out;
            }
        }while($added);
        return $out;
    }
    private static function posts(array $args): array {
        $q=new WP_Query(array_merge(['no_found_rows'=>true,'ignore_sticky_posts'=>true,'orderby'=>['date'=>'DESC','ID'=>'DESC'],'posts_per_page'=>240,'update_post_term_cache'=>false,'update_post_meta_cache'=>true,'suppress_filters'=>true],$args));
        $authors=array_unique(array_map(static fn($p)=>(int)$p->post_author,$q->posts));
        if($authors)update_meta_cache('user',$authors);
        return $q->posts;
    }
    private static function row(WP_Post $p,string $type): array {return ['id'=>(int)$p->ID,'type'=>$type,'date'=>$p->post_date_gmt];}
    private static function sorted(array $rows): array {
        $unique=[];foreach($rows as $item)$unique[$item['type'].':'.$item['id']]=$item;
        $rows=array_values($unique);usort($rows,static fn($a,$b)=>strcmp($b['date'],$a['date'])?:($b['id']<=>$a['id']));return $rows;
    }
    private static function build(int $viewer,string $filter): array {
        $contacts=$viewer?array_map('absint',ARC_Relations::connected_ids($viewer)):[];
        $following=$viewer?array_map('absint',ARC_Relations::following_ids($viewer)):[];
        $network=$viewer?array_values(array_unique(array_merge($contacts,$following,[$viewer]))):[];
        $social=['post_type'=>ARC_Wall::TYPE,'post_status'=>'private'];
        $article=['post_type'=>'post','post_status'=>'publish','has_password'=>false];
        if($filter==='saved'){
            $saved=$viewer?get_user_meta($viewer,'_arc_saved_wall_items',true):[];$groups=['community'=>[],'article'=>[]];
            foreach(is_array($saved)?$saved:[] as $key){if(is_string($key)&&preg_match('/^(community|article):(\d+)$/D',$key,$m))$groups[$m[1]][]=absint($m[2]);}
            $rows=[];foreach($groups as $type=>$ids){if(!$ids)continue;foreach(self::posts(array_merge($type==='article'?$article:$social,['post__in'=>array_unique($ids),'posts_per_page'=>300])) as $p)$rows[]=self::row($p,$type);}
            return self::sorted($rows);
        }
        if($filter==='articles')return array_map(static fn($p)=>self::row($p,'article'),self::posts(array_merge($article,['posts_per_page'=>self::MAX])));
        if($filter==='following'&&!$viewer)return [];
        $recent=gmdate('Y-m-d H:i:s',time()-30*DAY_IN_SECONDS);
        $freshDate=[['column'=>'post_date_gmt','after'=>$recent,'inclusive'=>true]];
        $oldDate=[['column'=>'post_date_gmt','before'=>$recent,'inclusive'=>false]];
        $publicQuery=['key'=>'_arc_audience','value'=>'public'];
        // Preselect by audience before retrieving metadata, rather than scan the entire private CPT.
        // Fetch network and public separately so a busy public wall cannot crowd out friends.
        $public=self::posts(array_merge($social,['meta_query'=>[$publicQuery],'date_query'=>$freshDate,'posts_per_page'=>220]));
        $oldPublic=$filter==='all'?self::posts(array_merge($social,['meta_query'=>[$publicQuery],'date_query'=>$oldDate,'posts_per_page'=>130])):[];
        $friends=[];$targeted=[];
        if($network){
            $friends=self::posts(array_merge($social,['author__in'=>$network,'posts_per_page'=>250]));
            $targeted=self::posts(array_merge($social,['meta_query'=>[['key'=>'_arc_audience','value'=>'friend_wall'],['key'=>'_arc_wall_target_id','value'=>array_values(array_unique(array_merge($contacts,[$viewer]))),'compare'=>'IN','type'=>'NUMERIC']],'posts_per_page'=>160]));
        }
        $b=['friend'=>[],'public'=>[],'article'=>[],'older'=>[]];$known=[];$contactSet=array_fill_keys($contacts,true);
        foreach(array_merge($friends,$targeted,$public,$oldPublic) as $p){
            if(isset($known[$p->ID]))continue;$known[$p->ID]=true;
            $author=(int)$p->post_author;$scope=(string)get_post_meta($p->ID,'_arc_audience',true);$target=absint(get_post_meta($p->ID,'_arc_wall_target_id',true));
            $inNetwork=in_array($author,$network,true)||($target&&in_array($target,$network,true));
            if($filter==='following'&&!$inNetwork)continue;
            if(!ARC_Wall::can_read($p,$viewer,$contactSet))continue;
            $bucket=$p->post_date_gmt<$recent?'older':($inNetwork?'friend':'public');$b[$bucket][]=self::row($p,'community');
        }
        if($filter==='following')return self::sorted(array_merge($b['friend'],$b['public'],$b['older']));
        foreach(self::posts(array_merge($article,['date_query'=>$freshDate,'posts_per_page'=>180])) as $p)$b['article'][]=self::row($p,'article');
        foreach(self::posts(array_merge($article,['date_query'=>$oldDate,'posts_per_page'=>180])) as $p)$b['older'][]=self::row($p,'article');
        foreach($b as $key=>$rows)$b[$key]=self::sorted($rows);
        return self::mix($b);
    }
    public static function feed(int $viewer,int $page,string $filter,string $token=''): array {
        $filter=in_array($filter,['all','following','articles','saved'],true)?$filter:'all';$page=max(1,min(50,$page));
        $token=preg_match('/^[a-zA-Z0-9]{24}$/D',$token)?$token:'';
        $key=$token?'arc_feed_'.hash('sha256',$viewer.'|'.$filter.'|'.$token):'';
        $rows=$key?get_transient($key):false;
        if(!is_array($rows)){
            if($page>1 && $token)return ['items'=>[],'page'=>$page,'has_more'=>false,'reset'=>true,'snapshot'=>''];
            $rows=self::build($viewer,$filter);$token=wp_generate_password(24,false,false);
            set_transient('arc_feed_'.hash('sha256',$viewer.'|'.$filter.'|'.$token),$rows,30*MINUTE_IN_SECONDS);
        }
        $offset=($page-1)*self::PAGE;$items=[];
        $contacts=$viewer?array_fill_keys(array_map('absint',ARC_Relations::connected_ids($viewer)),true):[];
        foreach(array_slice($rows,$offset,self::PAGE) as $d){
            $p=get_post($d['id']);if(!$p instanceof WP_Post)continue;
            if($d['type']==='community'&&ARC_Wall::can_read($p,$viewer,$contacts))$items[]=ARC_Wall::post_payload($p,$viewer);
            if($d['type']==='article'&&$p->post_type==='post'&&$p->post_status==='publish'&&$p->post_password==='')$items[]=ARC_Wall::article_payload($p,$viewer);
        }
        return ['items'=>$items,'page'=>$page,'has_more'=>$page<50&&count($rows)>$offset+self::PAGE,'snapshot'=>$token];
    }
}
