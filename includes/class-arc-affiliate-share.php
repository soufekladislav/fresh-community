<?php
defined('ABSPATH') || exit;
/** Existing Fresh Affiliate share modal -> Community wall; submitted metadata is never trusted. */
final class ARC_Affiliate_Share {
    public static function boot(): void {add_action('wp_ajax_arc_affiliate_share',[self::class,'submit']);}
    public static function enabled(): bool {
        $uid=get_current_user_id();return $uid>0 && ARC_Access::member($uid) && !get_user_meta($uid,'_arc_community_suspended',true) && ARC_Integrations::referral_partner_active($uid);
    }
    public static function submit(): void {
        if(!self::enabled())wp_send_json_error(['message'=>'Sdílení není pro tento účet povoleno.'],403);
        check_ajax_referer('arc_affiliate_share');
        $target=esc_url_raw((string)wp_unslash($_POST['share_target']??''));
        if(!wp_verify_nonce((string)wp_unslash($_POST['share_target_nonce']??''),'fa_share_target_'.md5($target)) || !ARC_Link_Preview::local_url($target))wp_send_json_error(['message'=>'Odkaz není platný.'],403);
        $uid=get_current_user_id();$scope=sanitize_key($_POST['visibility']??'');
        if(!in_array($scope,['private','network','public'],true)||!ARC_Wall::audience_allowed($uid,$scope))wp_send_json_error(['message'=>'Nepovolená viditelnost.'],403);
        $id=url_to_postid($target);$source=$id?get_post($id):null;
        $message=mb_substr(sanitize_textarea_field((string)wp_unslash($_POST['message']??'')),0,800);
        if($source instanceof WP_Post && ARC_Link_Preview::valid($source,$source->post_type==='post'?'article':$source->post_type)){
            $type=$source->post_type==='post'?'article':$source->post_type;
            $result=ARC_Wall::share($uid,$type,$id,0,$message,$scope);
        }else{
            if($source instanceof WP_Post)wp_send_json_error(['message'=>'Neveřejný obsah nelze sdílet.'],403);
            // Public archive/home links can be shared as text, without remote HTML or forged preview.
            $req=new WP_REST_Request('POST');$req->set_param('body',trim($message."\n".ARC_Integrations::link($uid,$target)));$req->set_param('visibility',$scope);
            $result=ARC_Wall::create($uid,$req);
        }
        if(is_wp_error($result))wp_send_json_error(['message'=>$result->get_error_message()],(int)($result->get_error_data()['status']??400));
        wp_send_json_success(['id'=>$result['id'],'url'=>add_query_arg('arc_post',$result['id'],ARC_Config::app_url())]);
    }
}
