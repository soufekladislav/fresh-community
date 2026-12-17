<?php
defined('ABSPATH') || exit;
final class ALTV_Updates {
    const BASE='https://www.freshcrackers.cz/wp-content/uploads/fresh-crackers/adrenaline-life-tv/';
    public static function boot():void{
        add_filter('update_plugins_www.freshcrackers.cz',[self::class,'check'],10,4);
        add_filter('upgrader_pre_download',[self::class,'download'],10,4);
    }
    private static function manifest():?array{
        $r=wp_safe_remote_get(self::BASE.'manifest.json',['timeout'=>8,'redirection'=>0,'limit_response_size'=>16384]);
        if(is_wp_error($r)||wp_remote_retrieve_response_code($r)!==200)return null;
        $d=json_decode(wp_remote_retrieve_body($r),true);
        if(!is_array($d)||($d['slug']??'')!=='adrenaline-life-tv'||!preg_match('/^\d+\.\d+\.\d+$/',$d['version']??'')||($d['package']??'')!==self::BASE.'adrenaline-life-tv-'.$d['version'].'.zip'||!preg_match('/^[a-f0-9]{64}$/',$d['sha256']??''))return null;
        return $d;
    }
    public static function check($response,$data,$file,$locales){
        if($file!==plugin_basename(dirname(__DIR__).'/adrenaline-life-tv.php'))return $response;
        $d=self::manifest();if(!$d||version_compare($d['version'],Adrenaline_Life_TV::VERSION,'<='))return $response;
        return ['id'=>'https://www.freshcrackers.cz/adrenaline-life-tv','slug'=>'adrenaline-life-tv','version'=>$d['version'],'package'=>$d['package'],'url'=>'https://www.freshcrackers.cz/','requires_php'=>'7.4','autoupdate'=>false];
    }
    public static function download($reply,$package,$upgrader,$extra){
        if($reply!==false||($extra['plugin']??'')!==plugin_basename(dirname(__DIR__).'/adrenaline-life-tv.php')||($extra['action']??'')!=='update')return $reply;
        $d=self::manifest();if(!$d||$package!==$d['package'])return new WP_Error('altv_untrusted','Nedůvěryhodná aktualizace.');
        if(!function_exists('download_url'))require_once ABSPATH.'wp-admin/includes/file.php';
        $f=download_url($package,120);if(is_wp_error($f))return $f;
        if(!hash_equals($d['sha256'],hash_file('sha256',$f))){@unlink($f);return new WP_Error('altv_hash','Nesouhlasí SHA-256.');}return $f;
    }
}

