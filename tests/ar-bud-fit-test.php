<?php
define('ABSPATH',__DIR__);
function add_filter(...$a){}
function add_action(...$a){}
function register_activation_hook(...$a){}
function register_deactivation_hook(...$a){}
function wp_timezone(){return new DateTimeZone('Europe/Prague');}
function wp_json_encode($v,$opts=0){return json_encode($v,$opts);}
function sanitize_textarea_field($v){return trim(strip_tags((string)$v));}
require __DIR__.'/../apps/ar-jidelnicek/ar-jidelnicek.php';
function call_private($name,...$args){$m=new ReflectionMethod(AR_Bud_Fit::class,$name);$m->setAccessible(true);return $m->invoke(null,...$args);}
function check($ok,$msg){if(!$ok){fwrite(STDERR,"FAIL: $msg\n");exit(1);}echo "PASS: $msg\n";}
$dates=call_private('dates');
check(count($dates)===7&&count(array_unique($dates))===7,'seven consecutive distinct local dates');
check((new DateTimeImmutable($dates[0]))->modify('+6 days')->format('Y-m-d')===$dates[6],'rolling date window');
$prefs=call_private('defaults');$prefs['gender']='female';
check(call_private('activity',$prefs,'2026-12-05')==='active'&&call_private('activity',$prefs,'2026-12-06')==='rest','weekday defaults');
$prefs['overrides']['2026-12-05']='rest';
check(call_private('activity',$prefs,'2026-12-05')==='rest','per-date override');
$payload=call_private('payload',$prefs,$dates,[]);
check(count($payload['input_data']['days'])===7&&$payload['output_contract']['type']==='json','seven-day contract');
check(!isset($payload['user_id'],$payload['project_id'])&&!isset($payload['input_data']['email']),'no personal identity');
$day=['date'=>$dates[0],'total_kcal'=>1900,'summary'=>'Orientace','meals'=>[]];
foreach([['Snídaně',500],['Oběd',800],['Večeře',600]] as [$slot,$kcal])$day['meals'][]=['slot'=>$slot,'title'=>'<script>Jídlo</script>','portion'=>'100 g','preparation'=>'Uvařit','kcal'=>$kcal];
$result=call_private('validate',['days'=>[$day]],[$dates[0]],$prefs);
check(isset($result[$dates[0]])&&$result[$dates[0]]['meals'][0]['title']==='Jídlo','validated/sanitized plan');
$bad=$day;$bad['total_kcal']=400;
check(call_private('validate',['days'=>[$bad]],[$dates[0]],$prefs)===null,'unsafe low calorie output rejected');
$bad=$day;$bad['total_kcal']=3000;
check(call_private('validate',['days'=>[$bad]],[$dates[0]],$prefs)===null,'inconsistent energy sum rejected');
$bad=$day;$bad['meals'][1]['slot']='Snídaně';
check(call_private('validate',['days'=>[$bad]],[$dates[0]],$prefs)===null,'duplicate meal slot rejected');
$bad=$day;$bad['date']='2000-01-01';
check(call_private('validate',['days'=>[$bad]],[$dates[0]],$prefs)===null,'wrong date rejected');
check(call_private('validate',['days'=>[$day]],$dates,$prefs)===null,'incomplete week rejected');

$good=['ok'=>true,'code'=>200,'data'=>['status'=>'completed','result_validated'=>true,'result'=>['days'=>[$day]]]];
check(call_private('run_outcome',$good,[$dates[0]],$prefs)['status']==='','synchronous result accepted without stored payload');
$missing=$good;unset($missing['data']['result']);
check(call_private('run_outcome',$missing,[$dates[0]],$prefs)['status']==='invalid','completed response without JSON rejected');
check(call_private('run_outcome',['ok'=>false,'code'=>0,'data'=>[]],[$dates[0]],$prefs)['status']==='uncertain','timeout never blindly resubmitted');
check(call_private('run_outcome',['ok'=>false,'code'=>502,'data'=>[]],[$dates[0]],$prefs)['status']==='uncertain','gateway failure treated as ambiguous');
check(call_private('run_outcome',['ok'=>false,'code'=>402,'data'=>[]],[$dates[0]],$prefs)['status']==='error','credit failure recognized');
check(call_private('run_outcome',['ok'=>true,'code'=>200,'data'=>['status'=>'failed']],[$dates[0]],$prefs)['status']==='error','terminal engine failure recognized');
