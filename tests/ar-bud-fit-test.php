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

$week=[];foreach($dates as $date)$week[$date]=['date'=>$date,'total_kcal'=>1900,'meals'=>[]];
$target=$dates[3];$new=[$target=>['date'=>$target,'total_kcal'=>2100,'meals'=>[]]];
check(call_private('requested_dates',$dates,$week,$target)===[$target],'regeneration selects exactly one date even with a complete plan');
$partial=$week;unset($partial[$dates[6]]);
check(call_private('requested_dates',$dates,$partial,$target)===[$target],'selected regeneration does not batch other missing dates');
check(call_private('requested_dates',$dates,$partial,'')===[$dates[6]],'rolling fill still works');
$merged=call_private('replace_days',$week,$new,$dates);
check(count($merged)===7&&$merged[$target]['total_kcal']===2100&&array_diff_key($merged,$new)===array_diff_key($week,$new),'only selected day replaced');

$energyPrefs=call_private('defaults');$energyPrefs['gender']='male';$energyPrefs['week']=array_fill(0,7,'normal');
check(call_private('energy_balance',$energyPrefs,$target,$week[$target])['burn']===2700,'male baseline works without inputs');
$energyPrefs['gender']='female';
check(call_private('expenditure',$energyPrefs,$target)===2150,'female normal reference');
$energyPrefs['overrides'][$target]='active';
check(call_private('expenditure',$energyPrefs,$target)===2450,'female active reference');
$energyPrefs['overrides'][$target]='rest';
check(call_private('expenditure',$energyPrefs,$target)===1900,'female rest reference');
$energyPrefs['gender']='male';
check(call_private('expenditure',$energyPrefs,$target)===2350,'male rest reference');
$energyPrefs['overrides'][$target]='active';$energyPrefs['expenditure']=2400;
$balance=call_private('energy_balance',$energyPrefs,$target,$week[$target]);
check($balance['burn']===3050&&$balance['difference']===1150&&$balance['reference'],'male active reference not replaced by ordinary-day override');
$energyPrefs['expenditure_active']=2800;
$balance=call_private('energy_balance',$energyPrefs,$target,$week[$target]);
check($balance['burn']===2800&&$balance['difference']===900&&!$balance['reference'],'activity-specific override');
$payload=call_private('payload',$energyPrefs,[$target],$week);
check(count($payload['input_data']['days'])===1&&$payload['input_data']['days'][0]['estimated_total_daily_expenditure_kcal']===2800&&$payload['input_data']['days'][0]['expenditure_source']==='user_estimate','custom energy supplied to engine');
$energyPrefs['expenditure_active']='';
$payload=call_private('payload',$energyPrefs,[$target],$week);
check($payload['input_data']['days'][0]['estimated_total_daily_expenditure_kcal']===3050&&$payload['input_data']['days'][0]['expenditure_source']==='population_reference','population reference supplied with explicit source');
$dayForSum=['total_kcal'=>2000,'meals'=>[['kcal'=>500],['kcal'=>700],['kcal'=>700]]];
check(call_private('energy_balance',$energyPrefs,$target,$dayForSum)['intake']===1900,'displayed intake equals meal sum');

$old=$energyPrefs;$new=$old;$new['likes']='ryze';
$work=call_private('preference_refresh',$old,$new,$dates,[],[]);
check($work['refresh']===$dates&&$work['hidden']===[],'preferences queue replacement without deleting stored plans');
check(call_private('requested_dates',$dates,$week,'',$work['refresh'])===$dates,'complete week can refresh without being erased');
$new['dislikes']='orechy';
$work=call_private('preference_refresh',$old,$new,$dates,[],[]);
check($work['hidden']===$dates&&call_private('visible_plan',$week,$work['hidden'])===[],'new exclusions hide old suggestions until replaced');
$new=$old;$new['notice']=!$old['notice'];
check(!call_private('preference_refresh',$old,$new,$dates,[],[])['changed'],'notification change does not regenerate');
check(call_private('requested_dates',$dates,$week,$target,$dates)===[$target],'explicit single day has priority');
check(call_private('balance_direction',500)[0]==='↓'&&call_private('balance_direction',-500)[0]==='↑','neutral directional indicators');
check(call_private('failure_schedule',['status'=>'invalid','retryable'=>true],1,1000)['status']==='retrying','known invalid response retries with backoff');
check(call_private('failure_schedule',['status'=>'uncertain'],1,1000)['status']==='uncertain','uncertain timeout requires explicit retry');
check(call_private('failure_schedule',['status'=>'invalid','retryable'=>true],4,1000)['status']==='invalid','bounded retry count');
$row=(object)['plan_json'=>json_encode($week),'refresh_json'=>json_encode([$target]),'hidden_json'=>'[]','regen_date'=>''];
$a=call_private('public_state',$row,$dates);
$row->plan_json=json_encode($merged);$row->refresh_json='[]';
$b=call_private('public_state',$row,$dates);
check(count($a['plan'])===7&&count($b['plan'])===7&&$a['stamp']!==$b['stamp']&&$b['pending']===[],'poll detects replacement without count change');
