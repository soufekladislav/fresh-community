<?php
// Standalone parser and settings test, not a WordPress integration test.
define('ABSPATH', __DIR__);
function add_shortcode(...$args) {}
function add_action(...$args) {}
function wp_parse_url($url) { return parse_url($url); }
function get_option($name, $default) { return $default; }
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
check(count(Adrenaline_Life_TV::channels()),4);
foreach (Adrenaline_Life_TV::channels() as $row) {
    if (!Adrenaline_Life_TV::parse_source($row['source'])) throw new RuntimeException('Invalid default source');
}
$header = file_get_contents(__DIR__ . '/../adrenaline-life-tv.php', false, null, 0, 2048);
foreach (['Fresh Console: yes','Fresh Admin Slug: options-general.php?page=adrenaline-life-tv','Fresh Icon: dashicons-video-alt3','Fresh Tabs: Nastavení|options-general.php?page=adrenaline-life-tv'] as $entry) {
    if (strpos($header,$entry) === false) throw new RuntimeException('Missing console header: '.$entry);
}
$many = [];
for ($i=0;$i<50;$i++) $many[] = ['title'=>'Kanál '.$i,'credit'=>'Autor','source'=>'https://youtu.be/T0Q1qKXPFw4'];
check(count(Adrenaline_Life_TV::sanitize($many)),50);
$many[] = $many[0];
check(count(Adrenaline_Life_TV::sanitize($many)),50);
check(Adrenaline_Life_TV::sanitize([['title'=>'Neplatný','source'=>'https://evil.example/']]), Adrenaline_Life_TV::channels());
echo "PASS: source parser, duplicate handling, URL allowlist, 50 channel limit, invalid settings preservation and defaults\n";
