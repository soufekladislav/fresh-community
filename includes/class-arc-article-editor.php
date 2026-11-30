<?php
defined('ABSPATH') || exit;
/** Frontend publication of ordinary WordPress posts; no media library access. */
final class ARC_Article_Editor {
    private const MIMES = ['jpg|jpeg|jpe'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp','gif'=>'image/gif'];
    public static function boot(): void {
        add_action('wp_enqueue_scripts',[self::class,'assets'],25);
        add_action('template_redirect',static function(){if(self::editor_request() && is_user_logged_in()){if(!defined('DONOTCACHEPAGE'))define('DONOTCACHEPAGE',true);nocache_headers();}},5);
    }
    private static function editor_request(): bool {
        if(isset($_GET['arc_articles']) && (ARC_Config::is_app_page() || (function_exists('is_wc_endpoint_url') && is_wc_endpoint_url('ar-community'))))return true;
        $p=get_queried_object();
        if(!$p instanceof WP_Post || !is_singular())return false;
        return has_shortcode($p->post_content,'ar_community_submit_article') || strpos((string)get_post_meta($p->ID,'_elementor_data',true),'ar_community_submit_article')!==false;
    }
    public static function assets(): void {
        if(!self::editor_request() || !ARC_Publisher::allowed(get_current_user_id()))return;
        wp_enqueue_style('arc-community');
        wp_enqueue_style('arc-publisher',ARC_URL.'assets/publisher.css',['arc-community'],ARC_VERSION);
        wp_enqueue_editor();
    }
    public static function url(int $id=0): string {
        $base=function_exists('wc_get_account_endpoint_url')?wc_get_account_endpoint_url('ar-community'):ARC_Config::app_url();
        $url=add_query_arg('arc_articles',1,$base);
        return $id?add_query_arg('arc_edit_article',$id,$url):$url;
    }
    public static function editable(int $id,int $uid): bool {
        $p=get_post($id);
        return $p instanceof WP_Post && $p->post_type==='post' && (int)$p->post_author===$uid
            && in_array($p->post_status,['publish','draft','pending'],true) && $p->post_password==='';
    }
    private static function clean(string $html): string {
        $tags=['p'=>[],'br'=>[],'strong'=>[],'b'=>[],'em'=>[],'i'=>[],'u'=>[],'s'=>[],'h2'=>[],'h3'=>[],'h4'=>[],'ul'=>[],'ol'=>[],'li'=>[],'blockquote'=>[],'a'=>['href'=>true,'title'=>true]];
        return wp_kses(strip_shortcodes($html),$tags,['http','https','mailto']);
    }
    private static function legacy_media(string $html): bool { return (bool)preg_match('~<(?:img|picture|figure|video|audio|iframe|object|embed|svg)\b|\[gallery\b|\[caption\b|<!--\s*wp:~i',$html); }
    private static function protected_tokens(string $html): array {
        // All existing non-basic markup, block comments and shortcodes must survive unchanged.
        preg_match_all('~<!--.*?-->|<[^>]+>|\[[^\]\r\n]+\]~s',$html,$matches);
        $basic='~^</?(?:p|br|strong|b|em|i|u|s|h2|h3|h4|ul|ol|li|blockquote)\s*/?>$~i';
        return array_values(array_filter($matches[0],static fn($tag)=>!preg_match($basic,$tag) && !preg_match('~^</a>$|^<a\s+href=["\'][^"\']*["\']\s*>$~i',$tag)));
    }
    public static function form(): string {
        ARC_Shortcodes::assets();
        if (!is_user_logged_in()) return '<p>Pro publikování se přihlas.</p>';
        $uid=get_current_user_id();
        if (!ARC_Publisher::allowed($uid)) return '<p>Publikování je dostupné členům s veřejným profilem a povoleným publisherem.</p>';
        $categories=ARC_Publisher::category_ids();
        if (!$categories && empty($_GET['arc_edit_article'])) return '<p>Správce zatím nenastavil kategorii magazínu.</p>';
        $id=absint($_GET['arc_edit_article']??0);
        if ($id && !self::editable($id,$uid)) return '<p>Článek není dostupný pro úpravy.</p>';
        $post=$id?get_post($id):null;
        $legacy=$post && (self::legacy_media($post->post_content)||self::protected_tokens($post->post_content)!==[]);
        $page=isset($_GET['arc_articles'])?self::url():(get_permalink(get_queried_object_id())?:self::url());
        wp_enqueue_style('arc-publisher',ARC_URL.'assets/publisher.css',['arc-community'],ARC_VERSION);
        ob_start();
        echo '<section class="arc-publisher-form"><h2>'.($id?'Upravit článek':'Publikovat článek do magazínu').'</h2>';
        if (isset($_GET['arc_article_id']) && self::editable(absint($_GET['arc_article_id']),$uid)) echo '<p role="status">Článek byl uložen. <a href="'.esc_url(get_permalink(absint($_GET['arc_article_id']))).'">Zobrazit článek</a></p>';
        echo '<form method="post" enctype="multipart/form-data" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="arc_submit_article"><input type="hidden" name="article_id" value="'.$id.'"><input type="hidden" name="return_url" value="'.esc_attr($page).'">';
        wp_nonce_field('arc_submit_article','arc_nonce');
        echo '<label for="arc-publisher-title">Nadpis</label><input id="arc-publisher-title" name="title" type="text" maxlength="180" required value="'.esc_attr($post?$post->post_title:'').'">';
        echo '<label for="arc-publisher-category">Kategorie</label><select id="arc-publisher-category" name="category_id" required><option value="'.($id?'0':'').'">'.($id?'Ponechat stávající kategorie':'— vyberte kategorii —').'</option>';
        $current=$id?array_intersect(wp_get_post_categories($id),$categories):[];
        foreach($categories as $cat){$t=get_term($cat,'category');if($t instanceof WP_Term)echo '<option value="'.$cat.'" '.selected(0,$cat,false).'>'.esc_html($t->name).'</option>';}
        echo '</select><label for="arc-publisher-featured">Úvodní fotografie</label>';
        if($id && has_post_thumbnail($id))echo get_the_post_thumbnail($id,'medium',['class'=>'arc-article-current-cover']);
        echo '<input id="arc-publisher-featured" type="file" name="featured_image" accept="image/jpeg,image/png,image/webp,image/gif"><p class="description">JPG, PNG, WebP, GIF; maximálně 8 MB. Bez přístupu ke knihovně médií.</p><label for="arc_publisher_content">Obsah</label>';
        if($legacy){echo '<p>Starší článek obsahuje média nebo bloky. Text lze upravit v HTML, existující značky a média je nutné ponechat beze změny. Nové obrázky nelze vložit.</p><textarea id="arc_publisher_content" name="content" rows="16" style="width:100%">'.esc_textarea($post->post_content).'</textarea>';}else{
            wp_editor($post?$post->post_content:'','arc_publisher_content',['textarea_name'=>'content','textarea_rows'=>16,'media_buttons'=>false,'teeny'=>true,'quicktags'=>false,'tinymce'=>['toolbar1'=>'bold,italic,bullist,numlist,blockquote,link,unlink,undo,redo','toolbar2'=>'','paste_as_text'=>true]]);
        }
        if(!$id)echo '<label class="arc-publisher-terms"><input type="checkbox" name="arc_publish_rules" value="1" required> Souhlasím s pravidly komunitních článků. Redakce může nevhodný článek skrýt.</label>';
        echo '<button type="submit">'.($id?'Uložit změny':'Publikovat článek').'</button></form><hr><h3>Moje články</h3>';
        $pg=max(1,absint($_GET['arc_articles_page']??1));
        $q=new WP_Query(['post_type'=>'post','author'=>$uid,'post_status'=>['publish','draft','pending'],'posts_per_page'=>20,'paged'=>$pg,'has_password'=>false]);
        foreach($q->posts as $item)echo '<p>'.esc_html($item->post_title).' · <a href="'.esc_url(add_query_arg('arc_edit_article',$item->ID,$page)).'">Upravit</a></p>';
        if($pg>1)echo '<a href="'.esc_url(add_query_arg('arc_articles_page',$pg-1,$page)).'">Předchozí</a> ';
        if($q->max_num_pages>$pg)echo '<a href="'.esc_url(add_query_arg('arc_articles_page',$pg+1,$page)).'">Další</a>';
        return (string)ob_get_clean().'</section>';
    }
    public static function submit(): void {
        $uid=get_current_user_id();
        if(!$uid || !ARC_Publisher::allowed($uid))wp_die('Publikování není povoleno.','',['response'=>403]);
        check_admin_referer('arc_submit_article','arc_nonce');
        $id=absint($_POST['article_id']??0);
        if($id && !self::editable($id,$uid))wp_die('Cizí nebo nepovolený článek.','',['response'=>403]);
        if(!$id && empty($_POST['arc_publish_rules']))wp_die('Potvrď pravidla.','',['response'=>400]);
        $cat=absint($_POST['category_id']??0);
        if(!($id && $cat===0) && !in_array($cat,ARC_Publisher::category_ids(),true))wp_die('Nepovolená kategorie.','',['response'=>403]);
        $count=(int)get_transient('arc_article_daily_'.$uid);
        if(!$id && $count>=3)wp_die('Limit tří nových článků za den.','',['response'=>429]);
        $old=$id?get_post($id):null;
        if(!is_string($_POST['title']??null) || !is_string($_POST['content']??null))wp_die('Neplatná data článku.','',['response'=>400]);
        $title=mb_substr(sanitize_text_field(wp_unslash($_POST['title'])),0,180);
        $raw=(string)wp_unslash($_POST['content']??'');
        $legacy=$old && (self::legacy_media($old->post_content)||self::protected_tokens($old->post_content)!==[]);
        if(!$legacy && self::legacy_media($raw))wp_die('Do textu nelze vkládat média.','',['response'=>400]);
        if($legacy){
            // Legacy media are preserved, not reinserted via the media library. Reject new markup before saving.
            if(self::protected_tokens($raw)!==self::protected_tokens($old->post_content))wp_die('Značky, bloky a média staršího článku nesmí být změněny.','',['response'=>400]);
            $content=wp_kses_post($raw);
            if(self::protected_tokens($content)!==self::protected_tokens($old->post_content))wp_die('Tento starší článek vyžaduje bezpečnou úpravu v redakci.','',['response'=>400]);
        }else $content=self::clean($raw);
        if(mb_strlen(trim($title))<5 || (mb_strlen(trim(wp_strip_all_tags($content)))<80 || mb_strlen($content)>50000))wp_die('Zkontroluj nadpis a obsah (80–50 000 znaků).','',['response'=>400]);
        $has=!empty($_FILES['featured_image']['name']);$attachment=0;
        if($has){
            $f=$_FILES['featured_image'];
            if((int)$f['error']!==UPLOAD_ERR_OK || (int)$f['size']>8*1024*1024 || !is_uploaded_file($f['tmp_name']))wp_die('Neplatný obrázek nebo velikost přes 8 MB.','',['response'=>400]);
            require_once ABSPATH.'wp-admin/includes/file.php';require_once ABSPATH.'wp-admin/includes/media.php';require_once ABSPATH.'wp-admin/includes/image.php';
            $type=wp_check_filetype_and_ext($f['tmp_name'],$f['name'],self::MIMES);
            if(empty($type['type']) || !in_array($type['type'],self::MIMES,true) || !wp_get_image_mime($f['tmp_name']))wp_die('Nepodporovaný obrázek.','',['response'=>400]);
            $attachment=media_handle_upload('featured_image',$id, ['post_author'=>$uid], ['test_form'=>false,'mimes'=>self::MIMES]);
            if(is_wp_error($attachment))wp_die('Obrázek nebyl uložen.','',['response'=>400]);
        }
        $cats=$id&&$cat===0?wp_get_post_categories($id):[$cat];
        if($id && $cat!==0){$previous=wp_get_post_categories($id);$cats=in_array($cat,$previous,true)?$previous:array_merge(array_diff($previous,ARC_Publisher::category_ids()),[$cat]);}
        $data=['post_type'=>'post','post_title'=>$title,'post_content'=>$content,'post_author'=>$uid,'post_status'=>$old?$old->post_status:'draft','post_category'=>array_values($cats)];
        // Never republish a draft/pending article hidden by moderation. Existing status is preserved.
        if($id){if(!self::editable($id,$uid)){if($attachment)wp_delete_attachment($attachment,true);wp_die('Oprávnění se mezitím změnilo.','',['response'=>409]);}$data['ID']=$id;unset($data['post_author'],$data['post_status']);}
        $saved=$id?wp_update_post(wp_slash($data),true):wp_insert_post(wp_slash($data),true);
        if(is_wp_error($saved)||!$saved){if($attachment)wp_delete_attachment($attachment,true);wp_die('Článek se nepodařilo uložit.','',['response'=>500]);}
        if($attachment){wp_update_post(['ID'=>$attachment,'post_parent'=>$saved]);set_post_thumbnail($saved,$attachment);}
        update_post_meta($saved,'_arc_community_submitted',1);update_post_meta($saved,'_arc_verified_author_user_id',$uid);
        if(!$id){
            $published=wp_update_post(['ID'=>$saved,'post_status'=>'publish'],true);
            if(is_wp_error($published)||!$published){if($attachment)wp_delete_attachment($attachment,true);wp_delete_post($saved,true);wp_die('Článek se nepodařilo publikovat.','',['response'=>500]);}
            set_transient('arc_article_daily_'.$uid,$count+1,DAY_IN_SECONDS);
        }
        $return=wp_validate_redirect((string)wp_unslash($_POST['return_url']??''),home_url('/'));
        wp_safe_redirect(add_query_arg('arc_article_id',$saved,remove_query_arg('arc_edit_article',$return)));exit;
    }
}
