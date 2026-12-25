<?php
require __DIR__.'/common.php';
$file='/etc/squid/coreline.rules';
$status='/run/coreline.status';
function reportState($state){
    global $status;
    file_put_contents($status.'.tmp',$state);
    rename($status.'.tmp',$status);
}
$old=file_get_contents($file);
$hash=hash('sha256',$rules);
if($old!==$rules || @file_get_contents($status)!==$hash){
    file_put_contents($file.'.new',$rules);
    rename($file.'.new',$file);
    system('/usr/sbin/squid -k parse 2>&1 && systemctl reload-or-restart squid',$rc);
    if($rc){
        file_put_contents($file,$old);
        system('systemctl restart squid');
        reportState('error');
        exit(1);
    }
}
system('systemctl is-active --quiet squid',$rc);
reportState($rc?'offline':$hash);
