<?php
// Isolated directory logic regression tests, no WordPress runtime required.
define('ABSPATH',__DIR__);
class DirectoryDB {
    public $users='wp_users';public $usermeta='wp_usermeta';
    private $args=[];
    public function prepare($sql,$args){$this->args=$args;return $sql;}
    public function get_col($sql){
        $ids=range(42,1);$args=$this->args;$limit=array_pop($args);
        $before=$args[2]??0;
        return array_slice(array_values(array_filter($ids,fn($id)=>!$before||$id<$before)),0,$limit);
    }
}
$wpdb=new DirectoryDB();
class ARC_Profile {
    static function visibility($id){return in_array($id,[40,39],true)?'network':'public';}
    static function display_alias($id){return $id===42?'Test <script>':'Člen '.$id;}
    static function avatar_url($id,$size){return $id===42?'https://example.test/image.jpg':'';}
}
class ARC_Access {static function member($id=0){return $id!==37;} static function invite_only(){return false;}}
class ARC_Config {static function enabled($key){return true;}}
class ARC_Data {
    const META_BIO='bio';const META_INTERESTS='interests';
    static function member_url($id){return 'https://example.test/profile/?ar_member='.$id;}
}
function get_user_meta($id,$key,$single){if($key==='_arc_community_suspended')return $id===38?'1':'';if($key==='_arc_sport_profession')return 'Trenér';if($key==='_arc_sport_experience')return 'Zkušenost';if($key==='bio')return '<p>O mně</p>';if($key==='interests')return 'Běh, kolo';return '';}
function update_meta_cache($type,$ids){}
function wp_strip_all_tags($s){return strip_tags($s);}
function esc_html($s){return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}
function esc_attr($s){return esc_html($s);}
function esc_url($s){return esc_html($s);}
require __DIR__.'/../includes/class-arc-people-directory.php';
function check($ok,$msg){if(!$ok){fwrite(STDERR,"FAIL: $msg\n");exit(1);}echo "PASS: $msg\n";}
$cursor=0;$seen=[];$pages=0;
do{
    $data=ARC_People_Directory::page($cursor);
    preg_match_all('/data-arc-person="(\d+)"/',$data['html'],$matches);
    $ids=array_map('intval',$matches[1]);
    check(count($ids)===$data['count']&&count($ids)<=12,'bounded page and count');
    check(!array_intersect($seen,$ids),'no duplicates');
    if($pages===0){
        check(str_contains($data['html'],'Test &lt;script&gt;'),'escaped name');
        check(str_contains($data['html'],'image.jpg')&&str_contains($data['html'],'Trenér')&&str_contains($data['html'],'Zkušenost'),'photo and professional info');
    }
    $seen=array_merge($seen,$ids);
    $next=$data['next'];check(!$next||!$cursor||$next<$cursor,'cursor moves forward');
    $cursor=$next;$pages++;
    check($pages<10,'pagination terminates');
}while($cursor);
check(count($seen)===38,'all eligible people reached');
check(!array_intersect($seen,[37,38,39,40]),'nonpublic, suspended and ineligible profiles excluded');
