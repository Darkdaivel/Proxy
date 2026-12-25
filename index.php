<?php
require dirname(__DIR__).'/common.php';
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; form-action 'self'");
session_start(['cookie_httponly'=>true,'cookie_samesite'=>'Strict','use_strict_mode'=>true]);
function h($s){return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}
$token=$_SESSION['token']??=bin2hex(random_bytes(24));
function csrf(){global $token;echo "<input type=hidden name=token value='$token'>";}
$admin=($_SESSION['until']??0)>time();
if($admin) $_SESSION['until']=time()+1800;
if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!hash_equals($token,$_POST['token']??'')){http_response_code(403);exit('Reload this page and try again.');}
    $action=$_POST['action']??'';
    if($action==='login'){
        if(password_verify($_POST['password']??'',$config['hash'])){
            session_regenerate_id(true);
            $_SESSION=['until'=>time()+1800];
        }else{sleep(1);$_SESSION['notice']='Incorrect password.';}
    }elseif($action==='logout'){$_SESSION=[];session_destroy();}
    elseif($admin && in_array($action,['add','remove'],true)){
        try{
            $kind=$_POST['kind'];
            $entry=normalizeRule($kind,$_POST['entry']);
            $stmt=$db->prepare($action==='add'?'INSERT INTO rules(kind,entry) VALUES (?,?)':'DELETE FROM rules WHERE kind=? AND entry=?');
            $stmt->execute([$kind,$entry]);
            $_SESSION['notice']='Saved. New connections will use the updated rules after sync.';
        }catch(InvalidArgumentException $e){$_SESSION['notice']=$e->getMessage();}
        catch(PDOException $e){$_SESSION['notice']=$e->getCode()==='23000'?'This rule already exists.':'Database error. Check the service log.';}
    }
    header('Location: /',true,303);exit;
}
$state=@file_get_contents('/run/coreline.status');
$status=match($state){
    'error'=>'Sync failed','offline'=>'Offline',false=>'Waiting for sync',
    hash('sha256',$rules)=>time()-filemtime('/run/coreline.status')<30?'In sync':'Sync overdue',
    default=>'Pending sync'
};
?>
<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Coreline · Proxy Manager</title><link rel="stylesheet" href="/style.css">
<header><nav><strong><i>◈</i> Coreline</strong> Proxy Manager
<?php if($admin):?><form method="post"><?php csrf();?><button name="action" value="logout">Sign out</button></form><?php endif;?></nav></header>
<main>
<?php if(isset($_SESSION['notice'])): ?><aside><?=h($_SESSION['notice'])?></aside><?php unset($_SESSION['notice']);endif;?>
<?php if(!$admin):?>
<section class="login"><small>ADMINISTRATOR</small><h1>Sign in</h1>
<form method="post"><?php csrf();?><input type="password" name="password" required placeholder="Admin password" aria-label="Admin password" autocomplete="current-password"><button name="action" value="login">Sign in</button></form></section>
<?php else:?>
<small>SQUID &nbsp; / &nbsp; TCP 3128</small>
<h1>Access control</h1>
<p><b><?=h($status)?></b> &nbsp; Rules sync every 5 seconds. <a href="/">Refresh status</a></p>
<div class="grid">
<?php foreach(['block'=>['Blocked domains','example.com','Includes subdomains. Enter a domain without https:// or paths.','Unblock'],
'client'=>['Approved clients','192.168.1.20','Only listed private IPv4 addresses may use this proxy.','Revoke']] as $kind=>[$title,$hint,$desc,$remove]):
$list=array_column(array_filter($rows,fn($r)=>$r[0]===$kind),1);?>
<section><h2><?=$title?> <span><?=count($list)?></span></h2><p><?=$desc?></p>
<form method="post"><?php csrf();?><input type="hidden" name="kind" value="<?=$kind?>"><input name="entry" aria-label="<?=$title?>" placeholder="<?=$hint?>" maxlength="253" required><button name="action" value="add">+ Add</button></form>
<?php if(!$list):?><footer><?=$kind==='block'?'No domains blocked':'All clients denied'?></footer><?php endif;?>
<?php foreach($list as $value):?>
<form class="row" method="post"><?php csrf();?><input type="hidden" name="kind" value="<?=$kind?>"><input type="hidden" name="entry" value="<?=h($value)?>"><code><?=h($value)?></code><button name="action" value="remove"><?=$remove?></button></form>
<?php endforeach;?></section><?php endforeach;?></div>
<footer>Only traffic sent through Squid is filtered. Existing connections may stay open until disconnected.</footer>
<?php endif;?></main></html>
