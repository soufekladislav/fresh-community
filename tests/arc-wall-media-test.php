<?php
define('ABSPATH',__DIR__.'/');
function wp_parse_url($url,$component=-1){return parse_url($url,$component);}
require __DIR__.'/../includes/class-arc-wall.php';
function check_media($ok,$label){if(!$ok){fwrite(STDERR,"FAIL: ".$label."\n");exit(1);}echo "OK: ".$label."\n";}
check_media(ARC_Wall::youtube_id('https://www.youtube.com/watch?v=abcdefghijk')==='abcdefghijk','watch ID');
check_media(ARC_Wall::youtube_id('https://youtu.be/abcdefghijk')==='abcdefghijk','short URL ID');
check_media(ARC_Wall::youtube_id('https://www.youtube.com/shorts/abcdefghijk')==='abcdefghijk','Shorts ID');
check_media(ARC_Wall::youtube_id('https://example.com/watch?v=abcdefghijk')==='','reject foreign host');
check_media(ARC_Wall::youtube_id('https://www.youtube.com/watch?v[]=abcdefghijk')==='','reject malformed ID');
check_media(ARC_Wall::thumbnail_orientation(480,360,static fn($x,$y)=>$x<135||$x>=345?[0,0,0]:[72,129,180])==='portrait','legacy pillarboxed portrait');
check_media(ARC_Wall::thumbnail_orientation(480,360,static fn($x,$y)=>[72,129,180])==='landscape','landscape');
check_media(ARC_Wall::thumbnail_orientation(480,360,static fn($x,$y)=>[0,0,0])==='unknown','dark thumbnail not classified');
check_media(ARC_Wall::thumbnail_orientation(360,480,static fn($x,$y)=>[72,129,180])==='portrait','native portrait');
check_media(ARC_Wall::thumbnail_orientation(480,360,static fn($x,$y)=>$x<150?[0,0,0]:[72,129,180])==='unknown','asymmetric dark image not classified');
