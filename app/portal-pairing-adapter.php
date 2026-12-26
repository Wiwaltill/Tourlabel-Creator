<?php
declare(strict_types=1);
require_once __DIR__.'/portal-pairing/Wizard.php';

$pairOld=$config;$pairBase=rtrim((string)setting($db,'base'),'/');
PortalSuitePairing\Wizard::handle([
 'admin'=>($user['role']??'')==='admin','actor'=>(string)($user['id']??''),'csrf'=>$_SESSION['csrf'],'csrf_name'=>'csrf',
 'application'=>'tourlabel-creator','name'=>'Tourlabel Creator','start'=>$pairBase.'/','callback'=>$pairBase.'/portal-login',
 'return'=>'index.php?page=system#portal','return_absolute'=>$pairBase.'/index.php?page=system','team'=>'index.php?page=team','script'=>'assets/portal-pairing.js',
 'current'=>$pairOld?['issuer'=>$pairOld['issuer'],'client_id'=>$pairOld['client_id'],'key'=>$pairOld['key']]:null,
 'save'=>static function(array $c)use($db):void{
  $input=$_POST;try{$_POST=['issuer'=>$c['issuer'],'client_id'=>$c['client_id'],'key'=>$c['key'],'use_brand'=>'1'];configurePortal($db,[]);}finally{$_POST=$input;}
 }
]);
