<?php
if(PHP_SAPI!=='cli')exit;define('ABSPATH','/');
function add_filter(...$a){}function add_action(...$a){}function register_activation_hook(...$a){}function register_deactivation_hook(...$a){}function current_user_can($x){return $GLOBALS['admin']??false;}function get_current_user_id(){return $GLOBALS['uid']??0;}
class ARC_Premium {static function can_open($uid){return $uid===7;}}
require dirname(__DIR__).'/ar-zoo.php';
function ck($x,$msg){if(!$x)throw new RuntimeException($msg);echo "PASS $msg\n";}
$s=require dirname(__DIR__).'/includes/seed.php';ck(count($s)===44,'44 seed profiles');ck(count(array_unique(array_column($s,0)))===6,'six countries');ck(count(array_filter($s,fn($r)=>!empty($r[10])))===9,'nine seeded opening schedules');ck(count(array_filter($s,fn($r)=>!empty($r[11])))===6,'six seeded tariffs');
ck(!ARZ_Zoo::allowed(),'anonymous denied');$GLOBALS['uid']=7;ck(ARZ_Zoo::allowed(),'premium accepted');$GLOBALS['uid']=1;$GLOBALS['admin']=true;ck(ARZ_Zoo::allowed(),'admin preview accepted');
$p=['query'=>['pages'=>[['title'=>'File:Prague Zoo.jpg','imageinfo'=>[['mime'=>'image/jpeg','width'=>1200,'thumburl'=>'https://upload.wikimedia.org/wikipedia/commons/thumb/a/ab/test.jpg','descriptionurl'=>'https://commons.wikimedia.org/wiki/File:Prague_Zoo.jpg','extmetadata'=>['Artist'=>['value'=>'Author'],'LicenseShortName'=>['value'=>'CC BY-SA 4.0'],'LicenseUrl'=>['value'=>'https://creativecommons.org/licenses/by-sa/4.0/']]]]]]]];
ck(count(ARZ_Data::photos($p))===1,'licensed photo accepted');ck(count(ARZ_Data::photos($p,'Berlin'))===0,'unrelated location excluded');$p['query']['pages'][0]['imageinfo'][0]['extmetadata']['LicenseShortName']['value']='All rights reserved';ck(count(ARZ_Data::photos($p))===0,'unlicensed photo rejected');
if(class_exists('DOMDocument')){ck(count(ARZ_Data::prices('<table><tr><td>Adult</td><td>€30</td></tr><tr><td>Children</td><td>€15</td></tr></table>','AT'))===2,'simple table prices');ck(ARZ_Data::structured_hours('<script type="application/ld+json">{"@type":"Zoo","openingHours":"Mo-Su 09:00-17:00"}</script>')==='Mo-Su 09:00-17:00','structured hours');}else echo "SKIP DOM parser (PHP DOM extension absent)\n";

ck(count(ARZ_Seed_Extra::additions())===11,'eleven additional zoo profiles');
ck(count(ARZ_Seed_Extra::photos())===11,'eleven curated gallery profiles');
ck(ARZ_News::same('https://www.example.org/','https://example.org/article'),'same host accepted');
ck(!ARZ_News::same('https://example.org/','https://example.org.evil.test/article'),'foreign host rejected');
ck(ARZ_News::date('13.11.2026')==='2026-11-13','Czech published date');
ck(ARZ_News::date('tomorrow')==='','relative date rejected');
ck(ARZ_News::newest([['date'=>'2025-01-01'],['date'=>'2026-11-13']])['date']==='2026-11-13','newest article selected');
