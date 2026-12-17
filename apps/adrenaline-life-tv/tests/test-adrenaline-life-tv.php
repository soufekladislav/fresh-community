<?php
// Standalone parser and settings test, not a WordPress integration test.
define('ABSPATH', __DIR__);
function add_filter(...$args) {}
function add_shortcode(...$args) {}
function add_action(...$args) {}
function wp_parse_url($url) { return parse_url($url); }
$options = [];
function get_option($name, $default = false) { global $options; return $options[$name] ?? $default; }
function update_option($name, $value, $autoload = null) { global $options; $options[$name] = $value; }
function current_user_can($cap) { return true; }
function esc_html($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function esc_attr($s) { return esc_html($s); }
function esc_url($s) { return esc_html($s); }
function selected($a,$b) { if ((string)$a === (string)$b) echo 'selected="selected"'; }
function wp_json_encode($v,$flags=0) { return json_encode($v,$flags); }
function plugins_url($p,$f) { return 'https://test.example/'.$p; }
function wp_register_style(...$a) {}
function wp_register_script(...$a) {}
function wp_enqueue_style(...$a) {}
function wp_enqueue_script(...$a) {}
function sanitize_text_field($s) { return trim(strip_tags($s)); }
function add_settings_error(...$args) {}
require __DIR__ . '/../adrenaline-life-tv.php';
function check($actual, $expected) {
    if ($actual !== $expected) throw new RuntimeException(var_export([$actual, $expected], true));
}
check(Adrenaline_Life_TV::parse_source('https://www.youtube.com/playlist?list=PLTEd1C6fN50xwhBvMoGlqZibdRxcrwko3'), ['kind'=>'playlist','ids'=>['PLTEd1C6fN50xwhBvMoGlqZibdRxcrwko3']]);
check(Adrenaline_Life_TV::parse_source("https://youtu.be/T0Q1qKXPFw4\nhttps://www.youtube.com/shorts/T0Q1qKXPFw4"), ['kind'=>'videos','ids'=>['T0Q1qKXPFw4']]);
check(Adrenaline_Life_TV::parse_source('https://youtube.com.evil.example/watch?v=T0Q1qKXPFw4'), null);
check(Adrenaline_Life_TV::parse_source('https://youtube.com@evil.example/watch?v=T0Q1qKXPFw4'), null);
check(Adrenaline_Life_TV::parse_source('javascript:alert(1)'), null);
check(Adrenaline_Life_TV::parse_source("https://www.youtube.com/playlist?list=PLTEd1C6fN50xwhBvMoGlqZibdRxcrwko3\nhttps://youtu.be/T0Q1qKXPFw4"), null);
check(Adrenaline_Life_TV::parse_source(implode("\n",array_fill(0,151,'T0Q1qKXPFw4'))), null);
check(count(Adrenaline_Life_TV::channels()),7);
foreach (Adrenaline_Life_TV::channels() as $row) {
    if (!Adrenaline_Life_TV::parse_source($row['source'])) throw new RuntimeException('Invalid default source');
    check(Adrenaline_Life_TV::creator_url($row['creator_url']),$row['creator_url']);
}
$header = file_get_contents(__DIR__ . '/../adrenaline-life-tv.php', false, null, 0, 2048);
foreach (['Fresh Console: yes','Fresh Admin Slug: options-general.php?page=adrenaline-life-tv','Fresh Icon: dashicons-video-alt3','Fresh Tabs: Nastavení|options-general.php?page=adrenaline-life-tv'] as $entry) {
    if (strpos($header,$entry) === false) throw new RuntimeException('Missing console header: '.$entry);
}
$defaults = Adrenaline_Life_TV::channels();
check(count(array_unique(array_column($defaults,'theme'))),5);
check(count(array_unique(array_column($defaults,'creator_url'))),5);
check(Adrenaline_Life_TV::creator_url('https://youtube.com.evil.example/@creator'),'');
check(Adrenaline_Life_TV::creator_url('https://www.youtube.com/@creator'),'https://www.youtube.com/@creator');
$legacy = [
    ['title'=>'Cestování','credit'=>$defaults[0]['credit'],'source'=>$defaults[0]['source']],
    ['title'=>'Můj vlastní kanál','credit'=>'Moje tvorba','source'=>'https://youtu.be/T0Q1qKXPFw4'],
];
$merged = Adrenaline_Life_TV::merge_catalog($legacy);
check(count($merged),5);
check($merged[0]['title'],'Cestování a expedice');
check($merged[0]['creator'],'Tomík na cestách');
check($merged[1],$legacy[1]);
check(Adrenaline_Life_TV::merge_catalog($merged),$merged);
$options[Adrenaline_Life_TV::OPTION] = $legacy;
Adrenaline_Life_TV::upgrade_catalog();
check(Adrenaline_Life_TV::channels(),$merged);
$options[Adrenaline_Life_TV::OPTION] = [];
Adrenaline_Life_TV::upgrade_catalog();
check(Adrenaline_Life_TV::channels(),[]);
unset($options[Adrenaline_Life_TV::OPTION]);
$many = [];
for ($i=0;$i<50;$i++) $many[] = ['title'=>'Kanál '.$i,'credit'=>'Autor','source'=>'https://youtu.be/T0Q1qKXPFw4'];
check(count(Adrenaline_Life_TV::sanitize($many)),50);
$many[] = $many[0];
check(count(Adrenaline_Life_TV::sanitize($many)),50);
check(Adrenaline_Life_TV::sanitize([['title'=>'Neplatný','source'=>'https://evil.example/']]), Adrenaline_Life_TV::channels());
check(count(Adrenaline_Life_TV::merge_catalog($many,true)),50);
if (in_array('--fixture',$argv,true)) {
    $fixture=$defaults;
    for($i=7;$i<50;$i++) $fixture[]=['title'=>'Kanál '.($i+1),'credit'=>'Test','theme'=>'other','source'=>'https://youtu.be/T0Q1qKXPFw4'];
    $options[Adrenaline_Life_TV::OPTION]=$fixture;
    echo Adrenaline_Life_TV::shortcode();
    exit;
}
$markup = Adrenaline_Life_TV::shortcode();
foreach (['altv-sidebar','Deflector Bushcraft','data-index="6"','Outdoor a survival'] as $entry) {
    if (strpos($markup,$entry) === false) throw new RuntimeException('Missing shortcode output: '.$entry);
}
echo "PASS: source parser, duplicate handling, URL allowlist, 50 channel limit, invalid settings preservation, catalog migration, five themes and creators, shortcode markup\n";

if (strpos($markup,'altv-creator-grid')!==false || strpos($markup,'<a ')!==false) throw new RuntimeException('Unexpected links');
function plugin_basename($file){return basename(dirname($file)).'/'.basename($file);}
function wp_safe_remote_get($url,$args){if($url!==ALTV_Updates::BASE.'manifest.json') throw new RuntimeException('URL'); return true;}
function wp_remote_retrieve_response_code($r){return 200;}
function wp_remote_retrieve_body($r){return json_encode($GLOBALS['test_manifest']);}
function is_wp_error($v){return false;}
$test_manifest=['version'=>'0.1.5','slug'=>'adrenaline-life-tv','package'=>ALTV_Updates::BASE.'adrenaline-life-tv-0.1.5.zip','sha256'=>str_repeat('a',64)];
$file='adrenaline-life-tv/adrenaline-life-tv.php';
if ((ALTV_Updates::check(false,[],$file,[])['version']??'')!=='0.1.5') throw new RuntimeException('Update failed');
$test_manifest['package']='https://example.org/file.zip';
if (ALTV_Updates::check(false,[],$file,[])!==false) throw new RuntimeException('External URL');
