<?php
declare(strict_types=1);
// SAML IdP and SP run separately, as on independent application servers.
$root=getenv('SSO_ROOT');
if(!$root || !is_file($root.'/tests/saml.php')){echo "SKIP: Set SSO_ROOT to a portal checkout.\n";exit;}
$dir=sys_get_temp_dir().'/portal-saml-'.bin2hex(random_bytes(12));mkdir($dir,0700,true);
try{
    foreach([[$root.'/tests/saml.php','init'],[__DIR__.'/saml.php','begin'],[$root.'/tests/saml.php','issue'],[__DIR__.'/saml.php','verify']] as [$test,$mode]){
        $process=proc_open([PHP_BINARY,$test,$dir,$mode],[0=>STDIN,1=>STDOUT,2=>STDERR],$pipes);
        if(!is_resource($process)||proc_close($process)!==0)throw new RuntimeException('SAML interoperability check failed.');
    }
}finally{
    foreach(new FilesystemIterator($dir) as $file)unlink($file->getPathname());rmdir($dir);
}
