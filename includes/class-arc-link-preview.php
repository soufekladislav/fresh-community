<?php
defined('ABSPATH') || exit;
/** One local content resolver; never fetch remote URLs in the feed. */
final class ARC_Link_Preview {
    public static function local_url(string $url): bool {
        $parts=wp_parse_url($url);$home=wp_parse_url(home_url('/'));
        if(!is_array($parts)||!in_array($parts['scheme']??'',['http','https'],true)||empty($parts['host'])||isset($parts['user'])||isset($parts['pass']))return false;
        if(strtolower($parts['host'])!==strtolower($home['host']??'') || (int)($parts['port']??0)!==(int)($home['port']??0))return false;
        $path=(string)($parts['path']??'');
        if(preg_match('~/(?:wp-admin|wp-json|wp-login\.php|xmlrpc\.php)(?:/|$)~i',$path))return false;
        foreach(['myaccount','cart','checkout'] as $name){
            if(!function_exists('wc_get_page_permalink'))break;
            $page=wc_get_page_permalink($name);
            $base=trim((string)wp_parse_url($page,PHP_URL_PATH),'/');
            if($base!=='' && (trim($path,'/')===$base || str_starts_with(trim($path,'/'),$base.'/')))return false;
        }
        return true;
    }
    public static function valid(WP_Post $p,string $type): bool {
        return in_array($type,['article','product','page'],true) && $p->post_type===($type==='article'?'post':$type) && $p->post_status==='publish' && $p->post_password==='' && self::local_url((string)get_permalink($p));
    }
    public static function for_post(WP_Post $p,int $sharer,string $original_url=''): ?array {
        $type=$p->post_type==='post'?'article':$p->post_type;
        if(!self::valid($p,$type))return null;
        $url=$original_url?:(string)get_permalink($p);
        if(!$original_url && ARC_Integrations::referral_partner_active($sharer) && class_exists('Fresh_Affiliate_Tracker'))$url=Fresh_Affiliate_Tracker::referral_url(ARC_Integrations::affiliate($sharer),$url);
        $image=get_the_post_thumbnail_url($p,'large')?:'';
        $description=$p->post_excerpt?:$p->post_content;
        $label=$type==='product'?'Produkt':($type==='article'?'Článek':'Stránka');
        if($type==='product' && function_exists('wc_get_product')){
            $product=wc_get_product($p->ID);
            if(!$product)return null;
            $description=$product->get_short_description()?:$product->get_description();
            if(!$image && $product->get_image_id())$image=wp_get_attachment_image_url($product->get_image_id(),'large')?:'';
            if(!$image){$gallery=$product->get_gallery_image_ids();$image=$gallery?(wp_get_attachment_image_url($gallery[0],'large')?:''):'';}
            if(class_exists('Fresh_Event_Helpers') && Fresh_Event_Helpers::is_event($p->ID))$label='Událost';
        }
        $author=absint(get_post_meta($p->ID,'_arc_verified_author_user_id',true));
        $authorAlias=$author && ARC_Profile::visibility($author)==='public' && !get_user_meta($author,'_arc_community_suspended',true)?ARC_Profile::display_alias($author):ARC_Config::name().' Magazín';
        return ['type'=>$type,'id'=>(int)$p->ID,'title'=>get_the_title($p),'excerpt'=>wp_trim_words(wp_strip_all_tags(strip_shortcodes($description)),30),'url'=>esc_url_raw($url),'image'=>esc_url_raw($image),'label'=>$label,'author_alias'=>$type==='article'?$authorAlias:'','date'=>get_post_time('c',true,$p)];
    }
    /** Recover old text-only shares only from an exact, unique published product title. */
    private static function legacy_product(string $body,int $sharer): ?array {
        if(!function_exists('wc_get_product') || !preg_match('/^([^\r\n]{3,180})\s+—\s+\S/u',trim(wp_strip_all_tags($body)),$m))return null;
        $title=trim($m[1]);global $wpdb;
        $ids=$wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type='product' AND post_status='publish' AND post_password='' AND post_title=%s LIMIT 2",$title));
        if(count($ids)!==1)return null;
        $p=get_post((int)$ids[0]);
        return $p instanceof WP_Post?self::for_post($p,$sharer):null;
    }
    public static function from_body(string $body,int $sharer): ?array {
        if(!preg_match_all('~https?://[^\s<>"\']+~i',$body,$matches))return self::legacy_product($body,$sharer);
        foreach(array_slice($matches[0],0,3) as $raw){
            $url=esc_url_raw(rtrim($raw,'.!,;)'));
            $parts=wp_parse_url($url);$host=strtolower((string)($parts['host']??''));$own=strtolower((string)wp_parse_url(home_url('/'),PHP_URL_HOST));
            if(!$host || isset($parts['user'])||isset($parts['pass'])||!in_array($parts['scheme']??'',['http','https'],true))continue;
            if($host===$own){
                if(!self::local_url($url))continue;
                $id=url_to_postid(remove_query_arg(['fa_share','ref','affiliate','utm_source','utm_medium','utm_campaign'],$url));$p=$id?get_post($id):null;
                if($p instanceof WP_Post){$preview=self::for_post($p,$sharer,$url);if($preview)return $preview;continue;}
            }
            return ['type'=>'page','id'=>0,'title'=>$host,'excerpt'=>'','url'=>$url,'image'=>'','label'=>'Odkaz','author_alias'=>'','date'=>''];
        }
        return null;
    }
}
