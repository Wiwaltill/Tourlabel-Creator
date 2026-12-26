<?php
declare(strict_types=1);
namespace PortalSuiteMaintenance;

/** Local, opportunistic maintenance. Never accepts paths or actions from HTTP input. */
final class Cleanup
{
    public const PREFIX="<?php\nhttp_response_code(404);\nexit;\n/* portal-program-v1\n";
    public const SUFFIX="\n*/\n";
    public const CHUNK=65536;
    private static array $notes=[];
    private static bool $notesLoaded=false;
    private static bool $notesChanged=false;

    public const WORK_INTERVAL=15;
    public const PROBE_INTERVAL=60;

    public static function register(array $config): void
    {
        if(PHP_SAPI==='cli'||($_SERVER['REQUEST_METHOD']??'')!=='GET'||!is_string($config['state']??null)||!str_starts_with($config['state'],'/'))return;
        // Heartbeats, API responses and background fetches must not schedule filesystem work.
        if(isset($_SERVER['HTTP_X_PORTAL_SESSION_CHECK'])||isset($_SERVER['HTTP_X_REQUESTED_WITH'])||isset($_SERVER['HTTP_X_DIRECTORY_REFRESH'])||isset($_SERVER['HTTP_X_RIDER_SESSION'])||isset($_GET['api'])||str_contains($_SERVER['HTTP_ACCEPT']??'','application/json'))return;
        $directory=rtrim($config['state'],'/').'/cleanup';$probe=$directory.'/probe-after';
        if(is_link($probe)||is_link($directory)||is_link(dirname($directory))||(@filemtime($probe)?:0)>time())return;
        $manifest=$config['manifest']??__DIR__.'/program-files.php';$stamp=self::stamp($manifest);
        if(in_array($stamp,['missing','unreadable'],true))return;
        $deadline=$directory.'/next-run';
        if(is_link($deadline))return;
        if((@filemtime($deadline)?:0)>time()&&self::observed($directory.'/observed-manifest')===$stamp){
            // One small probe per minute; no tree scan or progress rewrite while idle.
            $root=realpath($config['root']??'');$parent=realpath(dirname($config['state']));$web=realpath($config['webroot']??'');$actual=realpath($_SERVER['DOCUMENT_ROOT']??'');
            $state=$parent?$parent.'/'.basename($config['state']):'';
            if(!$root||!$web||!str_starts_with($state,$root.'/')||$state===$web||str_starts_with($state,$web.'/')||($actual&&($state===$actual||str_starts_with($state,$actual.'/'))))return;
            if(is_dir($directory)&&!is_link($probe)){@touch($probe,time()+self::PROBE_INTERVAL);@chmod($probe,0600);}return;
        }
        register_shutdown_function(static function()use($config):void{
            if(session_status()===PHP_SESSION_ACTIVE)@session_write_close();
            if(function_exists('fastcgi_finish_request'))@fastcgi_finish_request();
            self::tick($config);
        });
    }

    private static function stamp(string $file): string
    {
        clearstatcache(true,$file);$s=@lstat($file);
        if(!$s||($s['mode']&0170000)!==0100000)return 'missing';
        // The generation is at the end of the descriptor. Read only a small tail,
        // also detecting equal-size uploads with preserved or coarse timestamps.
        $stream=@fopen($file,'rb');if(!$stream)return 'unreadable';
        try{@fseek($stream,max(0,$s['size']-1024));$tail=(string)@fread($stream,1024);}finally{fclose($stream);}
        return implode(':',[$s['dev'],$s['ino'],$s['size'],$s['mtime'],$s['ctime'],hash('sha256',$tail)]);
    }

    private static function observed(string $path): ?string
    {
        if(is_link($path)||!is_file($path)||(@filesize($path)?:0)>512)return null;
        $value=@file_get_contents($path,false,null,0,512);return is_string($value)?$value:null;
    }

    public static function decode(string $file): array
    {
        if(is_link($file)||!is_file($file)||(@filesize($file)?:0)>16*1024*1024)throw new \RuntimeException('manifest_unavailable');
        $raw=@file_get_contents($file);
        if(!is_string($raw)||!str_starts_with($raw,self::PREFIX)||!str_ends_with($raw,self::SUFFIX))throw new \RuntimeException('manifest_incomplete');
        $json=base64_decode(substr($raw,strlen(self::PREFIX),-strlen(self::SUFFIX)),true);
        $data=is_string($json)?json_decode($json,true,512,JSON_THROW_ON_ERROR):null;
        if(!is_array($data)||($data['schema']??null)!==1||!is_string($data['generation']??null))throw new \RuntimeException('manifest_invalid');
        $generation=$data['generation'];unset($data['generation']);
        if(!hash_equals(hash('sha256',json_encode($data,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)),$generation))throw new \RuntimeException('manifest_invalid');
        if(!is_array($data['files']??null)||!$data['files']||count($data['files'])>20000||!is_array($data['retired']??null)||count($data['retired'])>20000)throw new \RuntimeException('manifest_invalid');
        if(!is_array($data['scope']??null)||!is_array($data['protected']??null)||!is_string($data['repository']??null))throw new \RuntimeException('manifest_invalid');
        foreach($data['files'] as $path=>$entry)if(!self::eligible($path,$data)||!self::entry($entry))throw new \RuntimeException('manifest_invalid');
        foreach($data['retired'] as $path=>$versions){
            if(!self::eligible($path,$data)||!is_array($versions)||count($versions)>16)throw new \RuntimeException('manifest_invalid');
            foreach($versions as $entry)if(!self::entry($entry))throw new \RuntimeException('manifest_invalid');
        }
        $data['generation']=$generation;return $data;
    }

    public static function path(string $path): bool
    {
        return $path!=='' && strlen($path)<=1000 && !preg_match('~[\\\\:\x00-\x1f\x7f]|^/|//|(?:^|/)\.{1,2}(?:/|$)~',$path);
    }

    public static function protected(string $path,array $policy): bool
    {
        if(!self::path($path))return true;
        // These safeguards also apply to historical inventories and locally changed policies.
        if(preg_match('~(?:^|/)(?:\.git|\.env[^/]*|node_modules|uploads|storage|private|data|backups|cache|logs?|\.portal-updater|\.well-known|config)(?:/|$)~i',$path))return true;
        if(preg_match('~(?:^|/)(?:\.htaccess|\.htpasswd|\.user\.ini|php\.ini|web\.config|config(?:\.[^/]*)?\.php|installed\.lock|setup\.key|[^/]*\.(?:sqlite[0-9]*(?:-[^/]*)?|db(?:-[^/]*)?|log|bak|pem|key))$~i',$path))return true;
        foreach($policy['protected']??[] as $prefix)if(is_string($prefix)&&($path===rtrim($prefix,'/')||str_starts_with($path,rtrim($prefix,'/').'/')))return true;
        return false;
    }

    public static function eligible(mixed $path,array $policy): bool
    {
        if(!is_string($path)||self::protected($path,$policy))return false;
        foreach($policy['scope']??[] as $prefix)if(is_string($prefix)&&($path===$prefix||(str_ends_with($prefix,'/')&&str_starts_with($path,$prefix))))return true;
        return false;
    }

    private static function entry(mixed $entry): bool
    {
        if(!is_array($entry)||!preg_match('/\A[a-f0-9]{64}\z/',$entry['sha256']??'')||!is_int($entry['size']??null)||$entry['size']<0||$entry['size']>64*1024*1024||!is_array($entry['chunks']??null)||count($entry['chunks'])!==max(1,(int)ceil($entry['size']/self::CHUNK)))return false;
        foreach($entry['chunks'] as $hash)if(!is_string($hash)||!preg_match('/\A[a-f0-9]{64}\z/',$hash))return false;
        return true;
    }

    private static function target(string $root,string $relative,array $extra=[]): ?string
    {
        if(!self::path($relative))return null;
        $path=$root;
        foreach(explode('/',$relative) as $part){$path.='/'.$part;if(is_link($path))return null;}
        foreach($extra as $protected){$protected=realpath($protected);if($protected&&($path===$protected||str_starts_with($path,$protected.'/')))return null;}
        return $path;
    }

    private static function signature(string $file): ?array
    {
        clearstatcache(true,$file);$s=@lstat($file);
        if(!$s||($s['mode']&0170000)!==0100000||$s['nlink']!==1)return null;
        return [$s['dev'],$s['ino'],$s['size'],$s['mtime'],$s['ctime']];
    }

    private static function read(string $path): array
    {
        if(is_link($path))throw new \RuntimeException('unsafe_state');
        if(!is_file($path))return [];
        if((@filesize($path)?:0)>16*1024*1024)throw new \RuntimeException('invalid_state');
        $data=json_decode((string)@file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
        if(!is_array($data))throw new \RuntimeException('invalid_state');return $data;
    }

    private static function save(string $path,array $data): void
    {
        if(is_link($path))throw new \RuntimeException('unsafe_state');
        $tmp=@tempnam(dirname($path),'.cleanup-');if(!$tmp)throw new \RuntimeException('state_unwritable');
        try{
            $raw=json_encode($data,JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
            if(@file_put_contents($tmp,$raw)!==strlen($raw)||!@chmod($tmp,0600)||!@rename($tmp,$path))throw new \RuntimeException('state_unwritable');
        }finally{if(is_file($tmp))@unlink($tmp);}
    }

    private static function chunk(string $path,array $entry,array &$slot): bool
    {
        $sig=self::signature($path);
        if(!$sig||$sig[2]!==$entry['size'])throw new \RuntimeException('upload_incomplete');
        if(isset($slot['sig'])&&$slot['sig']!==$sig)throw new \RuntimeException('upload_changed');
        $slot['sig']=$sig;$index=$slot['chunk']??0;
        $stream=@fopen($path,'rb');if(!$stream)throw new \RuntimeException('upload_unreadable');
        try{if(@fseek($stream,$index*self::CHUNK)!==0)throw new \RuntimeException('upload_unreadable');$bytes=@fread($stream,self::CHUNK);}finally{fclose($stream);}
        if(!is_string($bytes)||!hash_equals($entry['chunks'][$index],hash('sha256',$bytes))||self::signature($path)!==$sig)throw new \RuntimeException('upload_incomplete');
        $slot['chunk']=$index+1;return $slot['chunk']===count($entry['chunks']);
    }

    private static function snapshot(string $root,array $fingerprints,array $extra): bool
    {
        foreach($fingerprints as $relative=>$sig){$target=self::target($root,$relative,$extra);if(!$target||self::signature($target)!==$sig)return false;}
        return true;
    }

    /** Each call does a bounded batch. Failures never interrupt application responses. */
    public static function tick(array $config,?int $clock=null,array $limits=[]): array
    {
        $now=$clock??time();$lock=null;$stateDir=null;
        self::$notes=[];self::$notesLoaded=false;self::$notesChanged=false;
        try{
            $root=realpath($config['root']??'');$web=realpath($config['webroot']??'');$state=$config['state']??'';
            if(!$root||!$web||!is_string($state)||!str_starts_with($state,'/')||in_array(basename($state),['.','..'],true))return ['phase'=>'disabled'];
            $parent=realpath(dirname($state));
            if(!$parent||is_link($state))return ['phase'=>'disabled'];
            $state=$parent.'/'.basename($state);
            $actual=realpath($_SERVER['DOCUMENT_ROOT']??'');
            if($state===$web||str_starts_with($state,$web.'/')||($actual&&($state===$actual||str_starts_with($state,$actual.'/'))))return ['phase'=>'disabled'];
            if(!str_starts_with($state,$root.'/'))return ['phase'=>'disabled'];
            $manifestFile=$config['manifest']??__DIR__.'/program-files.php';$stamp=self::stamp($manifestFile);
            if(in_array($stamp,['missing','unreadable'],true))return ['phase'=>'awaiting_manifest'];
            if(!is_dir($state)&&!@mkdir($state,0700))return ['phase'=>'disabled'];
            if(realpath($state)!==$state||!is_writable($state))return ['phase'=>'disabled'];
            $stateDir=$state.'/cleanup';
            if(is_link($stateDir))return ['phase'=>'disabled'];
            $created=false;
            if(!is_dir($stateDir)){$created=@mkdir($stateDir,0700);if(!$created&&!is_dir($stateDir))return ['phase'=>'disabled'];}
            $owner=$stateDir.'/.owner';$identity="portal-suite-cleanup-v1\n".hash('sha256',$root)."\n";
            if($created){
                $handle=@fopen($owner,'x');if(!$handle)return ['phase'=>'disabled'];
                try{$written=@fwrite($handle,$identity);}finally{fclose($handle);}
                if($written!==strlen($identity)||!@chmod($owner,0600))return ['phase'=>'disabled'];
            }
            clearstatcache(true,$stateDir);
            if(is_link($owner)||self::observed($owner)!==$identity||((@fileperms($stateDir)?:0)&0077)!==0)return ['phase'=>'disabled'];
            if((file_exists($state.'/update-in-progress.json')||is_link($state.'/update-in-progress.json'))||is_link($state.'/update.lock'))return ['phase'=>'updater_busy'];
            $lock=@fopen($state.'/update.lock','c');
            if(!$lock||!@flock($lock,LOCK_EX|LOCK_NB))return ['phase'=>'busy'];
            if(is_link($stateDir.'/next-run'))return ['phase'=>'disabled'];
            if((@filemtime($stateDir.'/last-run')?:0)>$now-self::WORK_INTERVAL)return ['phase'=>'throttled'];
            if((@filemtime($stateDir.'/next-run')?:0)>$now&&self::observed($stateDir.'/observed-manifest')===$stamp)return ['phase'=>'throttled'];
            if(is_link($stateDir.'/last-run')||is_link($stateDir.'/observed-manifest')||is_link($stateDir.'/probe-after'))return ['phase'=>'disabled'];
            @touch($stateDir.'/probe-after',$now+self::WORK_INTERVAL);@chmod($stateDir.'/probe-after',0600);
            @touch($stateDir.'/last-run',$now);@chmod($stateDir.'/last-run',0600);
            @file_put_contents($stateDir.'/observed-manifest',$stamp);@chmod($stateDir.'/observed-manifest',0600);
            $manifest=self::decode($manifestFile);$generation=$manifest['generation'];
            $extra=$config['protected_roots']??[];$extra[]=$state;
            $progress=self::read($stateDir.'/progress.json');
            if(($progress['generation']??null)!==$generation)$progress=['generation'=>$generation,'phase'=>'verify','round'=>0,'index'=>0,'fingerprints'=>[],'slot'=>[]];
            $phase=$progress['phase'];$deadline=microtime(true)+($limits['seconds']??0.010);$batch=$limits['chunks']??8;$work=0;
            $paths=array_keys($manifest['files']);$count=count($paths);
            if($phase==='quiet'){
                if($now<($progress['quiet_until']??PHP_INT_MAX))return $progress;
                $progress['phase']='verify';$progress['round']=1;$progress['index']=0;$progress['slot']=[];$phase='verify';
            }
            if($phase==='done'){
                @touch($stateDir.'/next-run',$now+31536000);return $progress;
            }
            if($phase==='verify'){
                while($progress['index']<$count&&$work++<$batch&&microtime(true)<$deadline){
                    $relative=$paths[$progress['index']];$target=self::target($root,$relative,$extra);
                    if(!$target)throw new \RuntimeException('unsafe_program_path');
                    if(self::chunk($target,$manifest['files'][$relative],$progress['slot'])){
                        if($progress['round']===1&&($progress['fingerprints'][$relative]??null)!==$progress['slot']['sig'])throw new \RuntimeException('upload_changed');
                        $progress['fingerprints'][$relative]=$progress['slot']['sig'];$progress['slot']=[];++$progress['index'];
                    }
                }
                if($progress['index']===$count){$progress['phase']='audit';$progress['index']=0;}
            }elseif($phase==='audit'){
                while($progress['index']<$count&&$work++<$batch&&microtime(true)<$deadline){
                    $relative=$paths[$progress['index']++];$target=self::target($root,$relative,$extra);
                    if(!$target||self::signature($target)!==$progress['fingerprints'][$relative])throw new \RuntimeException('upload_changed');
                }
                if($progress['index']===$count){
                    if($progress['round']===0){$progress['phase']='quiet';$progress['quiet_until']=$now+max(120,$limits['quiet']??180);}
                    else{
                        $previous=self::read($stateDir.'/active.json');$retired=$manifest['retired'];
                        if(($previous['repository']??null)===$manifest['repository'])foreach($previous['files']??[] as $relative=>$entry){
                            if(!isset($manifest['files'][$relative])&&self::eligible($relative,$manifest)&&self::entry($entry))$retired[$relative][]=$entry;
                        }
                        $progress['phase']='retire';$progress['retired']=($previous['generation']??null)===$generation?[]:$retired;$progress['index']=0;$progress['slot']=[];
                    }
                }
            }elseif($phase==='retire'){
                // Recheck the complete verified snapshot before any filesystem mutation.
                if(!self::snapshot($root,$progress['fingerprints'],$extra))throw new \RuntimeException('upload_changed');
                $names=array_keys($progress['retired']);
                while($progress['index']<count($names)&&$work++<$batch&&microtime(true)<$deadline){
                    $relative=$names[$progress['index']];$target=self::target($root,$relative,$extra);
                    if(isset($manifest['files'][$relative])||!self::eligible($relative,$manifest)||!$target||!file_exists($target)){++$progress['index'];$progress['slot']=[];continue;}
                    $versions=$progress['retired'][$relative];$version=$progress['slot']['version']??0;
                    if(!isset($versions[$version])||!self::entry($versions[$version])){self::note($stateDir,$relative,'retired_modified');++$progress['index'];$progress['slot']=[];continue;}
                    try{$finished=self::chunk($target,$versions[$version],$progress['slot']);}
                    catch(\RuntimeException){$progress['slot']=['version'=>$version+1];continue;}
                    if(!$finished)continue;
                    // A manifest replaced during this worker cancels the entire operation.
                    if(self::decode($manifestFile)['generation']!==$generation)throw new \RuntimeException('upload_changed');
                    $candidate=self::signature($target);
                    if(!$candidate){++$progress['index'];$progress['slot']=[];continue;}
                    if(max($candidate[3],$candidate[4])>$now-180){$progress['retire_after']=max($candidate[3],$candidate[4])+180;break;}
                    unset($progress['retire_after']);
                    self::quarantine($stateDir,$target,$relative,$versions[$version]);
                    ++$progress['index'];$progress['slot']=[];break;
                }
                if($progress['index']===count($names)){
                    self::save($stateDir.'/active.json',['repository'=>$manifest['repository'],'generation'=>$generation,'files'=>$manifest['files']]);
                    $dirs=[''=>true];foreach($paths as $path){$dir=dirname($path);while($dir!=='.'&&$dir!==''&&!isset($dirs[$dir])){$dirs[$dir]=true;$dir=dirname($dir);}}
                    $progress['phase']='inventory';$progress['dirs']=array_keys($dirs);$progress['index']=0;
                }
            }elseif($phase==='inventory'){
                $dirs=$progress['dirs'];$knownDirs=array_fill_keys($dirs,true);
                while($progress['index']<count($dirs)&&$work++<4&&microtime(true)<$deadline){
                    $dir=$dirs[$progress['index']++];$target=$dir===''?$root:self::target($root,$dir,$extra);
                    if(!$target||!is_dir($target)||is_link($target))continue;
                    $handle=@opendir($target);if(!$handle)continue;$entries=0;
                    try{while(($name=@readdir($handle))!==false){
                        if($name==='.'||$name==='..')continue;
                        $relative=$dir===''?$name:$dir.'/'.$name;
                        if(++$entries>5000){self::note($stateDir,$dir,'directory_limit');break;}
                        if(self::protected($relative,$manifest)||$relative===str_replace($root.'/','',$manifestFile))continue;
                        if(is_link($target.'/'.$name)){self::note($stateDir,$relative,'symlink_ignored');continue;}
                        $path=self::target($root,$relative,$extra);if(!$path)continue;
                        if(!isset($manifest['files'][$relative])&&!isset($knownDirs[$relative]))self::note($stateDir,$relative,is_dir($path)?'unknown_directory':'unknown_file');
                    }}finally{closedir($handle);}
                }
                if($progress['index']===count($dirs)){$progress=['generation'=>$generation,'phase'=>'done'];}
            }
            self::save($stateDir.'/progress.json',$progress);
            $next=$progress['phase']==='quiet'?$progress['quiet_until']:($progress['phase']==='done'?$now+31536000:max($now+self::WORK_INTERVAL,$progress['retire_after']??0));
            @touch($stateDir.'/next-run',$next);@chmod($stateDir.'/next-run',0600);
            return $progress;
        }catch(\Throwable $e){
            if($stateDir&&is_dir($stateDir))try{
                self::save($stateDir.'/progress.json',['phase'=>'waiting','reason'=>in_array($e->getMessage(),['manifest_unavailable','manifest_incomplete','manifest_invalid','unsafe_state','invalid_state','upload_incomplete','upload_changed','upload_unreadable','unsafe_program_path','quarantine_unavailable'],true)?$e->getMessage():'incomplete_or_unsafe_upload','checked_at'=>$now,'path'=>isset($relative)&&is_string($relative)&&self::path($relative)?$relative:null]);
                if(!is_link($stateDir.'/next-run')){@touch($stateDir.'/next-run',$now+60);@chmod($stateDir.'/next-run',0600);}
            }catch(\Throwable){}
            return ['phase'=>'waiting'];
        }finally{if($stateDir&&self::$notesChanged)try{self::save($stateDir.'/inventory.json',self::$notes);}catch(\Throwable){}if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
    }

    private static function note(string $state,string $path,string $reason): void
    {
        if(!self::path($path))return;
        if(!self::$notesLoaded){self::$notes=self::read($state.'/inventory.json');self::$notesLoaded=true;}
        if(count(self::$notes)<2000||isset(self::$notes[$path])){self::$notes[$path]=['reason'=>$reason];self::$notesChanged=true;}
    }

    private static function quarantine(string $state,string $source,string $relative,array $entry): void
    {
        $dir=$state.'/quarantine';
        if(is_link($dir)||(!is_dir($dir)&&!@mkdir($dir,0700)))throw new \RuntimeException('quarantine_unavailable');
        $sig=self::signature($source);$destStat=@stat($dir);
        if(!$sig||!$destStat||$sig[0]!==$destStat['dev']){self::note($state,$relative,'retired_cross_device');return;}
        do{$id=bin2hex(random_bytes(16)).'.bin';$destination=$dir.'/'.$id;}while(file_exists($destination)||is_link($destination));
        $journal=self::read($state.'/quarantine.json');$journal[$id]=['path'=>$relative,'sha256'=>$entry['sha256'],'size'=>$entry['size'],'state'=>'planned'];
        self::save($state.'/quarantine.json',$journal);
        if(!@rename($source,$destination)){self::note($state,$relative,'retired_unwritable');return;}
        $moved=self::signature($destination);
        if(!$moved||$moved[0]!==$sig[0]||$moved[1]!==$sig[1]||$moved[2]!==$entry['size']||!hash_equals($entry['sha256'],(string)@hash_file('sha256',$destination))){
            // Preserve a concurrently replaced file, link or directory without changing permissions.
            if(!file_exists($source)&&!is_link($source))@rename($destination,$source);
            $journal[$id]['state']='changed_preserved';
        }else {@chmod($destination,0600);$journal[$id]['state']='quarantined';}
        self::save($state.'/quarantine.json',$journal);
    }
}
