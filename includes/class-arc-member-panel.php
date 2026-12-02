<?php
defined('ABSPATH') || exit;
/** Administrative composition only; source data remain in their original modules. */
final class ARC_Member_Panel {
    public static function boot(): void {add_action('admin_post_arc_member_content',[self::class,'content_action']);}
    public static function url(int $uid,string $tab='profile'): string {return add_query_arg(['page'=>'arc-members','user_id'=>$uid,'member_tab'=>$tab],admin_url('admin.php'));}
    private static function guard(int $uid): void {if(!get_userdata($uid)||!current_user_can('manage_options')||!current_user_can('edit_user',$uid))wp_die('Nedostatečné oprávnění.','',['response'=>403]);}
    public static function render(int $uid): void {
        self::guard($uid);$u=get_userdata($uid);
        $tabs=['profile'=>'Profil a síť','content'=>'Obsah','orders'=>'Objednávky'];
        foreach(['premium'=>'Premium','affiliate'=>'Affiliate','lifetime'=>'Lifetime','events'=>'Eventy'] as $k=>$label)if(has_action('arc_member_panel_'.$k))$tabs[$k]=$label;
        $tab=sanitize_key($_GET['member_tab']??'profile');if(!isset($tabs[$tab]))$tab='profile';
        echo '<p><a href="'.esc_url(admin_url('admin.php?page=arc-members')).'">← Všichni členové</a> | <a href="'.esc_url(get_edit_user_link($uid)).'">Nativní účet WordPress</a></p><h2>'.esc_html($u->display_name).' (#'.$uid.')</h2><p>'.esc_html($u->user_email).'</p><nav class="nav-tab-wrapper">';
        foreach($tabs as $k=>$label)echo '<a class="nav-tab '.($tab===$k?'nav-tab-active':'').'" href="'.esc_url(self::url($uid,$k)).'">'.esc_html($label).'</a>';echo '</nav>';
        if($tab==='profile')echo ARC_Management::member_quick_form($uid,true);
        elseif($tab==='content')self::content($uid);
        elseif($tab==='orders')self::orders($uid);
        else do_action('arc_member_panel_'.$tab,$uid);
    }
    private static function content(int $uid): void {
        echo '<h3>Články člena</h3>';
        foreach(['create'=>'Vytvořit koncept článku','assign'=>'Přiřadit existující článek'] as $mode=>$label){
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="arc_member_content"><input type="hidden" name="user_id" value="'.$uid.'"><input type="hidden" name="mode" value="'.$mode.'">';wp_nonce_field('arc_member_content_'.$uid);
            if($mode==='assign')echo '<label>ID článku <input type="number" min="1" name="post_id" required></label> <label>Důvod přiřazení <input name="reason" required maxlength="200"></label> <label><input type="checkbox" name="confirmed" required> Potvrzuji skutečné autorství</label> ';
            echo '<button class="button">'.esc_html($label).'</button></form><p></p>';
        }
        $page=max(1,absint($_GET['content_page']??1));$q=new WP_Query(['post_type'=>['post',ARC_Wall::TYPE],'post_status'=>['publish','pending','draft','private'],'author'=>$uid,'posts_per_page'=>25,'paged'=>$page]);
        echo '<table class="widefat striped"><thead><tr><th>ID</th><th>Název / obsah</th><th>Typ</th><th>Stav</th></tr></thead><tbody>';
        foreach($q->posts as $p){$url=get_edit_post_link($p->ID,'raw');echo '<tr><td>'.$p->ID.'</td><td>'.($url?'<a href="'.esc_url($url).'">':'').esc_html($p->post_title?:wp_trim_words(wp_strip_all_tags($p->post_content),12)).($url?'</a>':'').'</td><td>'.esc_html($p->post_type).'</td><td>'.esc_html($p->post_status).'</td></tr>';}
        echo '</tbody></table>';if($page>1)echo '<a class="button" href="'.esc_url(add_query_arg('content_page',$page-1,self::url($uid,'content'))).'">Předchozí</a> ';if($q->max_num_pages>$page)echo '<a class="button" href="'.esc_url(add_query_arg('content_page',$page+1,self::url($uid,'content'))).'">Další</a>';
    }
    public static function content_action(): void {
        $uid=absint($_POST['user_id']??0);self::guard($uid);check_admin_referer('arc_member_content_'.$uid);if(!current_user_can('edit_posts'))wp_die('Nedostatečné oprávnění.','',['response'=>403]);
        $mode=sanitize_key($_POST['mode']??'');
        if($mode==='create'){$cats=ARC_Publisher::category_ids();$id=wp_insert_post(['post_type'=>'post','post_status'=>'draft','post_author'=>$uid,'post_title'=>'Nový článek','post_category'=>$cats?[reset($cats)]:[]],true);if(is_wp_error($id)||!$id)wp_die('Koncept se nepodařilo vytvořit.');}
        elseif($mode==='assign'){$id=absint($_POST['post_id']??0);$p=get_post($id);$reason=sanitize_text_field(wp_unslash($_POST['reason']??''));if(!$p||$p->post_type!=='post'||!current_user_can('edit_post',$id)||empty($_POST['confirmed'])||strlen($reason)<4)wp_die('Neplatné přiřazení.','',['response'=>400]);$result=wp_update_post(['ID'=>$id,'post_author'=>$uid],true);if(is_wp_error($result)||!$result)wp_die('Článek se nepodařilo přiřadit.');add_post_meta($id,'_arc_author_assignment_log',['old'=>(int)$p->post_author,'new'=>$uid,'actor'=>get_current_user_id(),'reason'=>$reason,'at'=>current_time('mysql',true)]);}
        else wp_die('Neplatná akce.','',['response'=>400]);
        update_post_meta($id,'_arc_verified_author_user_id',$uid);wp_safe_redirect(get_edit_post_link($id,'raw')?:self::url($uid,'content'));exit;
    }
    private static function orders(int $uid): void {
        if(!function_exists('wc_get_orders')){echo '<p>WooCommerce není aktivní.</p>';return;}
        $page=max(1,absint($_GET['orders_page']??1));$q=wc_get_orders(['customer_id'=>$uid,'limit'=>20,'page'=>$page,'paginate'=>true,'orderby'=>'date','order'=>'DESC']);
        echo '<h3>Objednávky zákazníka</h3><table class="widefat striped"><thead><tr><th>Objednávka</th><th>Stav</th><th>Celkem</th></tr></thead><tbody>';
        foreach($q->orders as $o)echo '<tr><td><a href="'.esc_url($o->get_edit_order_url()).'">#'.esc_html($o->get_order_number()).'</a></td><td>'.esc_html(wc_get_order_status_name($o->get_status())).'</td><td>'.wp_kses_post($o->get_formatted_order_total()).'</td></tr>';
        echo '</tbody></table>';if($page>1)echo '<a class="button" href="'.esc_url(add_query_arg('orders_page',$page-1,self::url($uid,'orders'))).'">Předchozí</a> ';if($q->max_num_pages>$page)echo '<a class="button" href="'.esc_url(add_query_arg('orders_page',$page+1,self::url($uid,'orders'))).'">Další</a>';
    }
}
