<?php
declare(strict_types=1);
require __DIR__.'/../app/saml/SamlSp.php';
use PortalSuiteSaml\SamlSp;
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function rejects(callable $fn):void{try{$fn();}catch(Throwable){return;}throw new RuntimeException('Invalid SAML operation accepted');}
$dir=$argv[1]??'';$mode=$argv[2]??'verify';
$metadata=json_decode(file_get_contents($dir.'/metadata.json'),true,512,JSON_THROW_ON_ERROR);
$issuer=$metadata['entity_id'];$callback=$metadata['acs_url'];$binding=hash('sha256','synthetic connection');
if($mode==='begin'){
    $_SESSION=[];$requests=[];
    for($i=0;$i<2;$i++){
        $url=SamlSp::begin($issuer,$callback,$metadata,$binding,'/projects/12?tab=files');
        parse_str(parse_url($url,PHP_URL_QUERY),$query);$requests[]=$query;
    }
    check($requests[0]['RelayState']!==$requests[1]['RelayState'],'Tabs reused state');
    file_put_contents($dir.'/requests.json',json_encode($requests,JSON_THROW_ON_ERROR));
    file_put_contents($dir.'/session.json',json_encode($_SESSION,JSON_THROW_ON_ERROR));
    echo "PASS independent SAML requests and session-only state\n";exit;
}
$_SERVER=['HTTPS'=>'on','HTTP_HOST'=>'app.example.org','SERVER_PORT'=>443,'SCRIPT_NAME'=>'/portal-login','REQUEST_URI'=>'/portal-login','REQUEST_METHOD'=>'POST'];
$session=json_decode(file_get_contents($dir.'/session.json'),true,512,JSON_THROW_ON_ERROR);
$responses=json_decode(file_get_contents($dir.'/responses.json'),true,512,JSON_THROW_ON_ERROR);
foreach(array_reverse($responses) as $response){
    $post=['SAMLResponse'=>$response['xml'],'RelayState'=>$response['state']];
    foreach(['connection','request','issuer','audience','destination','expiry','signature'] as $invalid){
        $_SESSION=$session;$state=$response['state'];
        if($invalid==='connection')$_SESSION['portal_saml'][$state]['connection']='changed';
        if($invalid==='request')$_SESSION['portal_saml'][$state]['id']='different';
        if($invalid==='issuer')$_SESSION['portal_saml'][$state]['settings']['idp']['entityId']='https://other.example.org/';
        if($invalid==='audience')$_SESSION['portal_saml'][$state]['settings']['sp']['entityId']='https://other.example.org/';
        if($invalid==='destination')$_SERVER['REQUEST_URI']='/different';
        if($invalid==='expiry')$_SESSION['portal_saml'][$state]['expires']=time()-1;
        $bad=$post;
        if($invalid==='signature')$bad['SAMLResponse']=base64_encode(str_replace('sample','changed',base64_decode($response['xml'],true)));
        rejects(fn()=>SamlSp::consume($binding,$bad));
        $_SERVER['REQUEST_URI']='/portal-login';
    }
    $_SESSION=$session;
    $claim=SamlSp::consume($binding,$post);
    check($claim['sub']==='7'&&$claim['return_to']==='/projects/12?tab=files','Identity or return target changed');
    rejects(fn()=>SamlSp::consume($binding,$post));
    $session=$_SESSION;
    check(SamlSp::identity($claim,['iss'=>$issuer,'sub'=>'7'],$issuer)['sub']==='7','Backend identity mismatch');
    rejects(fn()=>SamlSp::identity($claim,['iss'=>$issuer,'sub'=>'8'],$issuer));
}
foreach(['//other.example.org/','https://other.example.org/','/\\other.example.org/','/portal-login','index.php?page=login',"/test\r\nX: bad"] as $target)check(SamlSp::returnTarget($target,'/')==='/','Unsafe or looping return accepted');
check(SamlSp::returnTarget('/projects/12?tab=files','/')==='/projects/12?tab=files','Local return discarded');
echo "PASS signatures, issuer, audience, destination, request correlation, expiration, parallel tabs, replay and identity binding\n";
