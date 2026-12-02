<?php
define('ABSPATH',__DIR__);
function add_filter(...$a){}
function add_action(...$a){}
function register_activation_hook(...$a){}
require __DIR__.'/../apps/fresh-subscriptions/fresh-subscriptions.php';
function check($ok,$msg){if(!$ok){fwrite(STDERR,"FAIL: $msg\n");exit(1);}echo "PASS: $msg\n";}
check(Fresh_Subscriptions::amount(15000,1)===15000,'monthly 150');
check(Fresh_Subscriptions::amount(15000,6)===76500,'half-year 765');
check(Fresh_Subscriptions::amount(15000,12)===126000,'annual 1260');
check(Fresh_Subscriptions::amount(15000,2)===0,'unsupported period rejected');
$body='{"id":"evt_test"}';$now=time();$secret='whsec_test';$sig=hash_hmac('sha256',$now.'.'.$body,$secret);
check(Fresh_Subscriptions::verify_signature($body,"t=$now,v1=$sig",$secret,$now),'valid signature');
check(!Fresh_Subscriptions::verify_signature($body.'x',"t=$now,v1=$sig",$secret,$now),'tampered body');
check(!Fresh_Subscriptions::verify_signature($body,"t=$now,v1=$sig",$secret,$now+301),'expired signature');
$row=(object)['amount'=>15000,'months'=>1];
$i=['status'=>'paid','paid'=>true,'currency'=>'czk','amount_paid'=>15000,'payment_intent'=>'pi_test','customer'=>'cus_test','lines'=>['data'=>[['type'=>'subscription','amount'=>15000,'price'=>['recurring'=>['interval'=>'month','interval_count'=>1]],'period'=>['start'=>100,'end'=>200]]]]];
$pi=['status'=>'succeeded','currency'=>'czk','amount_received'=>15000,'id'=>'pi_test','customer'=>'cus_test'];
check(Fresh_Subscriptions::invoice_valid($i,$pi,$row),'settled matching invoice');
$bad=$i;$bad['paid_out_of_band']=true;check(!Fresh_Subscriptions::invoice_valid($bad,$pi,$row),'manual mark-paid rejected');
$bad=$i;$bad['amount_paid']=14000;check(!Fresh_Subscriptions::invoice_valid($bad,$pi,$row),'incorrect amount rejected');
$bad=$pi;$bad['status']='requires_action';check(!Fresh_Subscriptions::invoice_valid($i,$bad,$row),'SCA incomplete rejected');
$bad=$pi;$bad['customer']='cus_other';check(!Fresh_Subscriptions::invoice_valid($i,$bad,$row),'other customer rejected');
$bad=$i;$bad['lines']['data'][0]['price']['recurring']['interval_count']=6;check(!Fresh_Subscriptions::invoice_valid($bad,$pi,$row),'wrong period rejected');
