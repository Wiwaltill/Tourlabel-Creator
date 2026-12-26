<?php
declare(strict_types=1);
namespace PortalSuiteUpdater;
use RuntimeException;
use Throwable;
use ZipArchive;
require_once __DIR__.'/engine.php';

function run(array $config): array {
    if (($config['is_admin'] ?? false)!==true) throw new RuntimeException('Nur Administratoren dürfen Updates verwalten.');
    $error='';$message='';$current='?';$ready=false;
    try {
        options($config);$ready=true;$current=update_version()['version'];
        if (($_SERVER['REQUEST_METHOD'] ?? '')==='POST') {
            $csrf=$_POST[$config['csrf_name']] ?? null;
            if(!is_string($csrf)||!hash_equals($config['csrf'],$csrf)) throw new RuntimeException('Sitzung abgelaufen. Bitte die Seite neu laden.');
            $action=$_POST['suite_action'] ?? '';
            if(!in_array($action,['check','install','restore','download'],true))throw new RuntimeException('Ungültige Updateaktion.');
            if ($action === 'check') {
                update_release();$message='GitHub-Releases wurden geprüft.';
            } else {
                if ($action === 'install') {
                    if (($_POST['confirmed'] ?? '') !== '1') throw new RuntimeException('Bitte die Updateinstallation bestätigen.');
                    if (!class_exists(ZipArchive::class)) throw new RuntimeException('PHP ZipArchive ist für Updates erforderlich.');
                    update_state_directory();
                } elseif (!is_dir(options()['state'])) {
                    throw new RuntimeException('Noch keine Update-Backups vorhanden.');
                }
                if(is_link(data_path('update.lock')))throw new RuntimeException('Unsichere Update-Sperrdatei.');
                $lock=fopen(data_path('update.lock'),'c');
                if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('Ein Updatevorgang läuft bereits. Bitte warten.');
                try {
                    if($action==='install') {
                        if(($_POST['confirmed'] ?? '')!=='1')throw new RuntimeException('Bitte die Updateinstallation bestätigen.');
                        if(!class_exists(ZipArchive::class))throw new RuntimeException('PHP ZipArchive ist für Updates erforderlich.');
                        if(is_file(data_path('update-in-progress.json')))throw new RuntimeException('Zuerst den unterbrochenen Vorgang wiederherstellen.');
                        $release=update_release();
                        if(!is_string($_POST['sha'] ?? null)||!hash_equals($release['sha'],$_POST['sha'])||$release['tag']!==($_POST['tag']??''))throw new RuntimeException('Das Release wurde geändert. Bitte erneut prüfen.');
                        $tmp=tempnam(update_directory('update-work'),'release-');if(!$tmp)throw new RuntimeException('Download konnte nicht vorbereitet werden.');
                        try {update_http('https://codeload.github.com/'.options()['repository'].'/zip/'.$release['sha'],$tmp,256*1024*1024);$result=update_install_archive($tmp,$release['version']);save_json('update-result.json',$result);}
                        finally {if(is_file($tmp))unlink($tmp);}
                        $message='Update installiert. Vorheriger Programmcode wurde gesichert.';$current=update_version()['version'];
                    }
                    if($action==='restore') {
                        if(($_POST['confirmed'] ?? '')!=='1')throw new RuntimeException('Bitte die Wiederherstellung bestätigen.');
                        $managed=load_json_file_path(data_path('update-managed.json'),[]);$pending=load_json_file_path(data_path('update-in-progress.json'),[]);
                        $name=$pending['backup']??$managed['last_backup']??'';
                        if(!$name||!is_string($_POST['backup']??null)||!hash_equals($name,$_POST['backup']))throw new RuntimeException('Nur der letzte oder unterbrochene Updatevorgang kann zurückgesetzt werden.');
                        update_rollback($name);$current=update_version()['version'];$message='Vorheriger Programmcode wiederhergestellt. Nutzdaten wurden nicht zurückgesetzt.';
                    }
                    if($action==='download') {
                        $path=update_backup_path(is_string($_POST['backup']??null)?$_POST['backup']:'');
                        header('Content-Type: application/zip');header('Content-Disposition: attachment; filename="'.basename($path).'"');header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');header('Content-Length: '.filesize($path));readfile($path);exit;
                    }
                } finally {flock($lock,LOCK_UN);fclose($lock);}
            }
        }
    } catch(Throwable $e) {$error=$e->getMessage();}
    if($error==='' && isset($action) && in_array($action,['install','restore'],true) && ($_SERVER['HTTP_X_SUITE_UPDATER']??'')==='1') {
        header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');echo json_encode(['ok'=>true,'message'=>$message,'reload'=>true],JSON_THROW_ON_ERROR);exit;
    }
    $release=[];$pending=[];$managed=[];$backups=[];
    if($ready)try {
        $release=load_json_file_path(data_path('update-release.json'),$_SESSION['suite_update_release'][options()['root']] ?? []);
        $pending=load_json_file_path(data_path('update-in-progress.json'),[]);
        $managed=load_json_file_path(data_path('update-managed.json'),[]);
        $backups=glob(data_path('update-backups').'/update-*.zip')?:[];rsort($backups);
    } catch(Throwable $e) {$error=$error?:$e->getMessage();}
    $state=compact('error','message','current','release','pending','backups','ready');
    $state['recovery']=$pending['backup']??$managed['last_backup']??'';
    $state['available']=isset($release['version'])&&$current!=='?'&&version_compare($release['version'],$current,'>');
    $state['config']=$config;
    if(($_SERVER['HTTP_X_SUITE_UPDATER']??'')==='1'&&($_SERVER['REQUEST_METHOD']??'')==='POST') {
        if($error)http_response_code(422);
        header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
        ob_start();render($state);$html=ob_get_clean();echo json_encode(['ok'=>$error==='','message'=>$error?:$message,'html'=>$html],JSON_THROW_ON_ERROR);exit;
    }
    return $state;
}
function escape(string $value): string{return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function render(array $state): void {require __DIR__.'/view.php';}
