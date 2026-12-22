<?php
declare(strict_types=1);
require __DIR__.'/../app/portal-updater/engine.php';
require __DIR__.'/../app/portal-updater/controller.php';
require __DIR__.'/../app/portal-updater/footer.php';
require __DIR__.'/../app/portal-updater/bootstrap-guard.php';
use function PortalSuiteUpdater\{options,update_allowed_path,update_release,update_stage,update_install_archive,update_rollback,update_remove_tree,update_backup_path,load_json_file_path,data_path,save_json,update_write};
function updater_assert(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);}
function updater_fails(callable $fn):void {try{$fn();}catch(Throwable $e){return;}throw new RuntimeException('Expected updater rejection');}
$root=sys_get_temp_dir().'/portal-suite-test-'.bin2hex(random_bytes(6));
mkdir($root.'/public/uploads',0700,true);mkdir($root.'/src',0700,true);
$options=['root'=>$root,'webroot'=>$root.'/public','state'=>$root.'/private','repository'=>'Wiwaltill/sso','manifest'=>'portal-version.json','allowed'=>['public/','src/','portal-version.json'],'protected'=>['public/uploads/'],'retired'=>['src/legacy.php'],'required'=>['public/index.php','src/entry.php','portal-version.json']];
options($options);
file_put_contents($root.'/portal-version.json',json_encode(['version'=>'1.0.0','php_min'=>'8.2']));
file_put_contents($root.'/public/index.php','<?php // original');file_put_contents($root.'/src/entry.php','<?php // original');
file_put_contents($root.'/src/legacy.php','<?php // retired updater');
file_put_contents($root.'/public/uploads/photo.jpg','private-photo');file_put_contents($root.'/config.local.php','private-secret');
function archive(string $root,string $version,array $extra=[]):string {
    $name=$root.'/test-'.bin2hex(random_bytes(4)).'.zip';$zip=new ZipArchive();$zip->open($name,ZipArchive::CREATE);
    foreach(array_replace(['public/index.php'=>'<?php // updated','src/entry.php'=>'<?php // updated','src/new.php'=>'<?php // new','portal-version.json'=>json_encode(['version'=>$version,'php_min'=>'8.2']),'config.local.php'=>'overwrite secret','public/uploads/photo.jpg'=>'overwrite photo'],$extra) as $path=>$body)if($body!==null)$zip->addFromString('repo-source/'.$path,$body);
    $zip->close();return $name;
}
try {
    mkdir($root.'/guard-case',0700);
    updater_assert(PortalSuiteUpdater\ensure_private_root_guard($root.'/guard-case'),'Missing root guard was not created');
    updater_assert(file_get_contents($root.'/guard-case/.htaccess')==="Require all denied\n",'Unexpected root guard content');
    file_put_contents($root.'/guard-case/.htaccess',"# custom rule\n");
    updater_assert(PortalSuiteUpdater\ensure_private_root_guard($root.'/guard-case')&&file_get_contents($root.'/guard-case/.htaccess')==="# custom rule\n",'Existing server configuration was overwritten');
    updater_assert(!PortalSuiteUpdater\ensure_private_root_guard($root.'/does-not-exist'),'Nonexistent application root accepted');
    ob_start();PortalSuiteUi\footer('Test & Tool','Wiwaltill/sso','index.php?page=updates');$footer=ob_get_clean();
    updater_assert(substr_count($footer,'<svg')===2&&str_contains($footer,'aria-label="Updates"')&&str_contains($footer,'Test &amp; Tool')&&!str_contains($footer,'Aktuell'),'Shared admin footer is inconsistent');
    updater_assert(str_contains($footer,'d-flex flex-nowrap justify-content-between')&&!str_contains($footer,'flex-wrap')&&str_contains($footer,'d-none d-sm-inline')&&str_contains($footer,'aria-label="GitHub (öffnet in einem neuen Tab)"'),'Footer must stay compact on mobile with accessible icon links');
    ob_start();PortalSuiteUi\footer('Test','Wiwaltill/sso',null);$footer=ob_get_clean();
    updater_assert(!str_contains($footer,'aria-label="Updates"'),'Non-admin footer exposes updater');
    foreach(['../private.php','public/../config.local.php','public/uploads/photo.jpg','.git/config','config.local.php','public/.env','src/foo.sqlite'] as $path)updater_assert(!update_allowed_path($path),'Protected path accepted: '.$path);
    updater_assert(update_allowed_path('src/new.php'),'Code path rejected');
    $release=update_release(static fn($path)=>$path==='releases/latest'?['tag_name'=>'v2.0.0','draft'=>false,'body'=>'Release']:['object'=>['type'=>'commit','sha'=>str_repeat('a',40)]]);
    updater_assert($release['version']==='2.0.0'&&$release['sha']===str_repeat('a',40),'Release must be pinned to commit');
    updater_fails(fn()=>update_release(static fn()=>['tag_name'=>'2.0.0-rc1']));
    updater_fails(fn()=>PortalSuiteUpdater\update_http('https://example.org/untrusted.zip',$root.'/untrusted',10));
    updater_fails(fn()=>update_backup_path('../../config.local.php'));
    $_SERVER['REQUEST_METHOD']='POST';$_POST=['suite_action'=>'install','csrf'=>'wrong'];
    $state=PortalSuiteUpdater\run($options+['is_admin'=>true,'name'=>'Test','url'=>'index.php?page=updates','csrf_name'=>'csrf','csrf'=>'expected']);
    updater_assert(str_contains($state['error'],'Sitzung abgelaufen'),'Invalid CSRF must reject updater mutations');
    $_SERVER['REQUEST_METHOD']='GET';
    $state=PortalSuiteUpdater\run($options+['is_admin'=>true,'name'=>'Test','url'=>'index.php?page=updates','csrf_name'=>'csrf','csrf'=>'expected']);
    ob_start();PortalSuiteUpdater\render($state);$html=ob_get_clean();
    updater_assert(str_contains($html,'data-suite-confirm')&&str_contains($html,'Auf Updates prüfen'),'Common view is missing confirmation or version check');
    $archive=archive($root,'2.0.0',['src/legacy.php'=>'<?php // obsolete code in release']);
    $result=update_install_archive($archive,'2.0.0');
    updater_assert(file_get_contents($root.'/public/index.php')==='<?php // updated','Code not installed');
    updater_assert(!is_file($root.'/src/legacy.php'),'Retired updater was not removed on first installation');
    updater_assert(file_get_contents($root.'/config.local.php')==='private-secret'&&file_get_contents($root.'/public/uploads/photo.jpg')==='private-photo','User data overwritten');
    updater_assert(is_file(update_backup_path($result['code_backup'])),'Backup missing');
    file_put_contents($root.'/public/uploads/photo.jpg','new user data');
    update_rollback($result['code_backup']);
    updater_assert(file_get_contents($root.'/public/index.php')==='<?php // original'&&!is_file($root.'/src/new.php'),'Rollback did not restore original code');
    updater_assert(file_get_contents($root.'/public/uploads/photo.jpg')==='new user data','Rollback changed user data');
    updater_assert(is_file($root.'/src/legacy.php'),'Rollback did not restore retired code');
    $writes=0;
    updater_fails(function()use($archive,&$writes){update_install_archive($archive,'2.0.0',static function($from,$to)use(&$writes){if(++$writes===2)throw new RuntimeException('Simulated disk failure');update_write($from,$to);});});
    updater_assert(file_get_contents($root.'/public/index.php')==='<?php // original'&&!is_file(data_path('update-in-progress.json')),'Automatic rollback after failed write did not finish');
    mkdir($root.'/stage',0700);
    updater_fails(fn()=>update_stage(archive($root,'2.0.0',['../escape.php'=>'<?php']),$root.'/stage','2.0.0'));
    updater_fails(fn()=>update_stage(archive($root,'2.0.0',['src/entry.php'=>null]),$root.'/stage','2.0.0'));
    updater_fails(fn()=>update_stage(archive($root,'3.0.0'),$root.'/stage','2.0.0'));
    updater_fails(fn()=>update_stage(archive($root,'2.0.0',['src/entry.php'=>'<?php function broken( {']),$root.'/stage','2.0.0'));
    updater_fails(fn()=>update_stage(archive($root,'2.0.0',['portal-version.json'=>json_encode(['version'=>'2.0.0','php_min'=>'999.0'])]),$root.'/stage','2.0.0'));
    $linked=archive($root,'2.0.0');$zip=new ZipArchive();$zip->open($linked);$zip->addFromString('repo-source/src/link.php','/etc/passwd');$zip->setExternalAttributesName('repo-source/src/link.php',ZipArchive::OPSYS_UNIX,0120777<<16);$zip->close();
    updater_fails(fn()=>update_stage($linked,$root.'/stage','2.0.0'));
    $config=$options;$config['state']=$root.'/public/unsafe';updater_fails(fn()=>options($config));
    echo "Unified updater ZIP, protected-data, pinned-release and rollback tests passed.\n";
} finally {update_remove_tree($root);}
