<?php
$config=require __DIR__.'/settings.php';
$db=new PDO($config['dsn'],$config['user'],$config['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
function normalizeRule($kind,$value){
    $value=strtolower(trim($value));
    if($kind==='client' && filter_var($value,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)
        && preg_match('/^(10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.)/',$value)) return $value;
    if($kind==='block' && filter_var($value,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)
        && preg_match('/\.[a-z]{2,63}$/D',$value)) return $value;
    throw new InvalidArgumentException('Enter a bare domain or a private IPv4 address in the corresponding field.');
}
function policy($rows){
    $deny=$allow='';
    foreach($rows as [$kind,$value]){
        $value=normalizeRule($kind,$value);
        if($kind==='block') $deny.="acl restrictedSites dstdomain .$value\n";
        else $allow.="acl approvedClients src $value\n";
    }
    return $deny.($deny?"http_access deny restrictedSites\n":"")."http_access deny internal\n".$allow.($allow?"http_access allow approvedClients\n":"")."http_access deny all\n";
}
$rows=$db->query('SELECT kind, entry FROM rules ORDER BY kind, entry')->fetchAll(PDO::FETCH_NUM);
$rules=policy($rows);
