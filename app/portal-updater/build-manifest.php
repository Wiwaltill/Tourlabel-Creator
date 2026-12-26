<?php
declare(strict_types=1);
// Development command only; never executes Git or exposes inventory over HTTP.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/cleanup.php';
use PortalSuiteMaintenance\Cleanup;
$policy=require __DIR__.'/cleanup-policy.php';
$root=dirname(__DIR__,$policy['root_levels']);unset($policy['root_levels']);
$manifestFile=__DIR__.'/program-files.php';$manifestRelative=substr($manifestFile,strlen($root)+1);
$process=proc_open(['git','ls-files','--cached','-z'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$root);
if(!is_resource($process))throw new RuntimeException('Git inventory unavailable.');
fclose($pipes[0]);$names=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
if(proc_close($process)!==0)throw new RuntimeException('Git inventory failed.');
$files=[];
foreach(array_unique(explode("\0",$names)) as $path){
    if($path===$manifestRelative||!Cleanup::eligible($path,$policy)||!file_exists($root.'/'.$path))continue;
    $target=$root;foreach(explode('/',$path) as $part){$target.='/'.$part;if(is_link($target))throw new RuntimeException('Program symlinks are not supported.');}
    if(!is_file($target))continue;
    $size=filesize($target);if($size>64*1024*1024)throw new RuntimeException('Program file exceeds inventory limit.');
    $hash=hash_init('sha256');$chunks=[];$stream=fopen($target,'rb');if(!$stream)throw new RuntimeException('Program file unreadable.');
    try{
        do{$bytes=fread($stream,Cleanup::CHUNK);if($bytes===false)throw new RuntimeException('Program file unreadable.');if($bytes!==''||!$chunks){hash_update($hash,$bytes);$chunks[]=hash('sha256',$bytes);}}while(!feof($stream));
    }finally{fclose($stream);}
    $files[$path]=['sha256'=>hash_final($hash),'size'=>$size,'chunks'=>$chunks];
}
ksort($files);
$old=is_file($manifestFile)?Cleanup::decode($manifestFile):[];
if($old&&$old['repository']!==$policy['repository'])throw new RuntimeException('Wrong application inventory.');
if(($argv[1]??'')==='--check'){
    if(!$old||$old['files']!==$files||$old['scope']!==$policy['scope']||$old['protected']!==$policy['protected'])throw new RuntimeException('Program inventory is stale. Run this command without --check before committing.');
    echo count($files)." program files verified; inventory is current.\n";exit;
}
$retired=$old['retired']??[];
foreach($old['files']??[] as $path=>$entry)if((!isset($files[$path])||$files[$path]['sha256']!==$entry['sha256'])&&Cleanup::eligible($path,$policy)){
    $versions=$retired[$path]??[];$versions[$entry['sha256']]=$entry;
    $unique=[];foreach($versions as $version)$unique[$version['sha256']]=$version;
    $retired[$path]=array_values(array_slice($unique,-16,null,true));
}
foreach($retired as $path=>$entries)if(!Cleanup::eligible($path,$policy))unset($retired[$path]);
ksort($retired);
$data=['schema'=>1,'repository'=>$policy['repository'],'scope'=>$policy['scope'],'protected'=>$policy['protected'],'files'=>$files,'retired'=>$retired];
$data['generation']=hash('sha256',json_encode($data,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
$raw=Cleanup::PREFIX.base64_encode(json_encode($data,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)).Cleanup::SUFFIX;
if(strlen($raw)>16*1024*1024)throw new RuntimeException('Program inventory exceeds size limit.');
if(file_put_contents($manifestFile,$raw)!==strlen($raw))throw new RuntimeException('Program inventory cannot be written.');
echo count($files)." program files inventoried; product version unchanged.\n";
