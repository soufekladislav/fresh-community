<?php
define('ABSPATH',__DIR__);define('OBJECT','OBJECT');
class WP_Post {public $ID;function __construct($id){$this->ID=$id;}}
class ARC_Config {static function enabled($s){return true;}static function legacy_site(){return true;}}
class ARC_Access {static function member($id){return $id!==13;}}
class WP_REST_Server{}
class WP_REST_Request {function __construct(private string $route){}function get_route(){return $this->route;}}
class WP_Error {function __construct(public $code,public $message,public $data){}}
function is_wp_error($v){return $v instanceof WP_Error;}
function get_option($k,$d=0){return ['arc_premium_product_id'=>99,'arc_premium_root_id'=>10,'woocommerce_stripe_settings'=>['enabled'=>'yes']][$k]??$d;}
function absint($i){return abs((int)$i);}
function get_post_type($i){return $i===99?'product':(in_array($i,[10,11,12,20],true)?'page':false);}
function get_post_ancestors($i){return $i===12?[11,10]:($i===11?[10]:[]);}
function get_pages($args){return [new WP_Post(11),new WP_Post(12)];}
function get_userdata($id){return $id>0?(object)['ID'=>$id]:false;}
function get_user_meta($id,$key,$single){if($key==='_arc_premium_override')return match($id){16=>['mode'=>'grant','until'=>time()+60],17=>['mode'=>'block'],18=>['mode'=>'grant','until'=>time()-60],default=>''};return $id===14?'1':'';}
function user_can($id,$cap){return $id===15;}
function get_current_user_id(){return $GLOBALS['viewer']??0;}
function home_url($path){return 'https://example.test'.$path;}
function get_permalink($id){return home_url('/premium/');}
function apply_filters($name,$value,...$args){if($name==='arc_premium_entitlements')$value[]='pilot-free';return $value;}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
function do_action(...$a){}
function nocache_headers(){}
class FakeItem {function __construct(private int $id){}function get_product_id(){return $this->id;}function get_variation_id(){return 0;}}
class FakeSub {function __construct(private string $status,private int $end=0,private int $id=99){}function get_status(){return $this->status;}function get_time($key){return $this->end;}function get_items(){return [new FakeItem($this->id)];}}
function wcs_get_users_subscriptions($uid){return match($uid){
  1=>[new FakeSub('active')],2=>[new FakeSub('pending-cancel',time()+60)],3=>[new FakeSub('pending-cancel',time()-60)],4=>[new FakeSub('on-hold')],5=>[new FakeSub('cancelled')],6=>[new FakeSub('active',0,98)],7=>[new FakeSub('pending')],8=>[new FakeSub('expired')],9=>[new FakeSub('active',time()-60)],10=>[new FakeSub('pending-cancel')],13,14,17=>[new FakeSub('active')],default=>[]};}
class FakeProduct {function is_type($t){return $t==='subscription';}function get_status(){return 'publish';}function is_purchasable(){return true;}function get_price(){return 150;}function is_virtual(){return true;}}
class WC_Stripe_API{}
class WC_Subscriptions_Product{
 static function is_subscription($p){return true;}static function get_period($p){return 'month';}static function get_interval($p){return 1;}
 static function get_trial_length($p){return 0;}static function get_sign_up_fee($p){return 0;}static function get_length($p){return 0;}
}
function wc_get_product($id){return $id===99?new FakeProduct():false;}
require __DIR__.'/../includes/class-arc-premium.php';
function check($ok,$msg){if(!$ok){fwrite(STDERR,"FAIL: $msg\n");exit(1);}echo "PASS: $msg\n";}
check(ARC_Premium::has_membership(1),'active subscription');
check(ARC_Premium::has_membership(2),'cancelled at future paid term');
foreach([0,3,4,5,6,7,8,9,10,13,14,15] as $u)check(!ARC_Premium::has_membership($u),'reject ineligible user '.$u);
check(ARC_Premium::can_open(15),'administrator preview');
check(!ARC_Premium::access(11)['enabled']&&!ARC_Premium::access(11)['entitlements'],'pilot filter cannot unlock paid pages');
check(ARC_Premium::access(1)['enabled']&&in_array('ar-hory',ARC_Premium::access(1)['entitlements'],true),'one membership all apps');
check(!ARC_Premium::is_child(10)&&ARC_Premium::is_child(11)&&ARC_Premium::is_child(12)&&!ARC_Premium::is_child(20),'only descendants protected, not root or unrelated pages');
check(ARC_Premium::sale_ready(),'valid virtual monthly product');
check(ARC_Premium::rest_guard(null,new WP_REST_Server(),new WP_REST_Request('/wp/v2/pages/12')) instanceof WP_Error,'anonymous REST direct read blocked');
check(ARC_Premium::rest_guard(null,new WP_REST_Server(),new WP_REST_Request('/wp/v2/pages/10'))===null,'root public');
$r=ARC_Premium::exclude_rest(['post__in'=>[11,20]],null);
check($r['post__in']===[20]&&in_array(12,$r['post__not_in'],true),'REST explicit include cannot bypass restriction');
$viewer=1;check(ARC_Premium::rest_guard(null,new WP_REST_Server(),new WP_REST_Request('/wp/v2/pages/12'))===null,'paid user REST allowed');

check(ARC_Premium::has_membership(16),'manual grant without payment');check(!ARC_Premium::has_membership(17),'manual block overrides paid access');check(!ARC_Premium::has_membership(18),'expired manual grant');
