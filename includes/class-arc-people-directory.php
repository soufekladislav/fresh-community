<?php
defined('ABSPATH') || exit;
/** Public professional directory. No affiliate/customer data or relationship lookups. */
final class ARC_People_Directory {
    private const PAGE = 12;
    private const BATCH = 48;
    /** Seek pagination by immutable WP user ID; never scan all user records per request. */
    public static function page(int $before=0): array {
        global $wpdb;
        $cursor=max(0,$before);$cards=[];$hasMore=false;
        for($batch=0;$batch<3;$batch++){
            $sql="SELECT u.ID FROM {$wpdb->users} u
                WHERE EXISTS (SELECT 1 FROM {$wpdb->usermeta} m WHERE m.user_id=u.ID
                AND m.meta_key=%s AND m.meta_value=%s)";
            $args=['_arc_profile_visibility','public'];
            if($cursor){$sql.=" AND u.ID < %d";$args[]=$cursor;}
            $sql.=" ORDER BY u.ID DESC LIMIT %d";$args[]=self::BATCH+1;
            $ids=array_map('intval',$wpdb->get_col($wpdb->prepare($sql,$args)));
            if(!$ids){$hasMore=false;break;}
            $extra=count($ids)>self::BATCH;$ids=array_slice($ids,0,self::BATCH);
            if(function_exists('cache_users'))cache_users($ids);
            update_meta_cache('user',$ids);
            foreach($ids as $i=>$id){
                $cursor=$id;
                // Explicit public visibility is required even for the owner/admin.
                if(ARC_Profile::visibility($id)!=='public' || get_user_meta($id,'_arc_community_suspended',true) || !ARC_Access::member($id))continue;
                $cards[]=self::card($id);
                if(count($cards)>=self::PAGE){
                    $hasMore=$extra||$i<count($ids)-1;
                    return ['html'=>implode('',$cards),'count'=>count($cards),'next'=>$hasMore?$cursor:0];
                }
            }
            $hasMore=$extra;if(!$extra)break;
        }
        return ['html'=>implode('',$cards),'count'=>count($cards),'next'=>$hasMore?$cursor:0];
    }
    private static function plain(string $text,int $limit): string {
        $text=trim(preg_replace('/\s+/u',' ',html_entity_decode(wp_strip_all_tags($text),ENT_QUOTES,'UTF-8'))??'');
        return mb_strlen($text)>$limit?mb_substr($text,0,$limit-1).'…':$text;
    }
    private static function card(int $id): string {
        $name=ARC_Profile::display_alias($id);
        $url=ARC_Data::member_url($id);
        $avatar=ARC_Profile::avatar_url($id,'medium');
        $profession=ARC_Config::enabled('sport_fields')?self::plain((string)get_user_meta($id,'_arc_sport_profession',true),160):'';
        $experience=ARC_Config::enabled('sport_fields')?self::plain((string)get_user_meta($id,'_arc_sport_experience',true),250):'';
        $bio=self::plain((string)get_user_meta($id,ARC_Data::META_BIO,true),220);
        $interests=self::plain((string)get_user_meta($id,ARC_Data::META_INTERESTS,true),180);
        $photo=$avatar?'<img src="'.esc_url($avatar).'" alt="" width="96" height="96" loading="lazy" decoding="async">':'<span aria-hidden="true">'.esc_html(mb_strtoupper(mb_substr($name,0,1))).'</span>';
        $html='<article class="arc-person-card" data-arc-person="'.esc_attr((string)$id).'"><div class="arc-person-head"><a class="arc-person-photo" href="'.esc_url($url).'" aria-label="'.esc_attr('Profil: '.$name).'">'.$photo.'</a><div class="arc-person-heading"><h3><a href="'.esc_url($url).'">'.esc_html($name).'</a></h3>';
        $html.='<p class="arc-person-profession">'.esc_html($profession?:'Člen komunity').'</p></div></div>';
        if($experience!=='')$html.='<p class="arc-person-description">'.esc_html($experience).'</p>';
        if($bio!=='' && $bio!==$experience)$html.='<p class="arc-person-bio">'.esc_html($bio).'</p>';
        if($interests!==''){
            $html.='<div class="arc-person-tags" aria-label="Sportovní zájmy">';
            foreach(array_slice(array_filter(array_map('trim',preg_split('/[,;]+/u',$interests)?:[])),0,5) as $tag)$html.='<span>'.esc_html($tag).'</span>';
            $html.='</div>';
        }
        return $html.'<a class="arc-person-link" href="'.esc_url($url).'">Zobrazit profil <span aria-hidden="true">→</span></a></article>';
    }
    public static function rest(WP_REST_Request $request): WP_REST_Response|WP_Error {
        if(ARC_Access::invite_only()&&!ARC_Access::member())return new WP_Error('arc_members_only','Tato komunita je pouze pro členy.',['status'=>403]);
        $result=new WP_REST_Response(self::page(absint($request->get_param('before'))));
        $result->header('Cache-Control','private, no-store, max-age=0');
        return $result;
    }
    public static function render(): string {
        wp_enqueue_style('arc-people-directory',ARC_URL.'assets/people-directory.css',[],ARC_VERSION);
        wp_enqueue_script('arc-people-directory',ARC_URL.'assets/people-directory.js',[],ARC_VERSION,true);
        $before=isset($_GET['arc_people_before'])?absint(wp_unslash($_GET['arc_people_before'])):0;
        $data=self::page($before);
        $nonce=ARC_Access::invite_only()?wp_create_nonce('wp_rest'):'';
        $html='<section class="arc-people-directory" data-arc-people-directory data-endpoint="'.esc_url(rest_url('ar-community/v1/people-directory')).'" data-nonce="'.esc_attr($nonce).'" data-next="'.esc_attr((string)$data['next']).'"><h2>Lidé a profily</h2><p class="arc-people-intro">Poznej lidi z komunity, jejich zkušenosti, služby a sportovní zájmy.</p><div class="arc-people-cards" data-arc-people-cards>'.$data['html'].'</div>';
        if(!$data['count']&&!$data['next'])$html.='<p>Žádné další veřejné profily.</p>';
        if($before)$html.='<p><a href="'.esc_url(remove_query_arg('arc_people_before')).'">Zpět na začátek přehledu</a></p>';
        $html.='<div class="arc-people-footer"><p data-arc-people-status role="status" aria-live="polite"></p>';
        if($data['next'])$html.='<a class="arc-people-more" data-arc-people-more href="'.esc_url(add_query_arg('arc_people_before',$data['next'])).'">Načíst další profily</a><div data-arc-people-sentinel aria-hidden="true"></div>';
        return $html.'</div></section>';
    }
}
