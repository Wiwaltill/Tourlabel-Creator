<?php
declare(strict_types=1);
namespace PortalSuitePairing;
require_once __DIR__.'/Http.php';

/** Shared setup UI. Saves through each application's existing validated adapter. */
final class Wizard
{
    private static array $options=[];
    private static ?string $error=null;
    public static function token(mixed $value): bool{return is_string($value)&&preg_match('/\A[a-f0-9]{64}\z/',$value)===1;}
    private static function binding(array $o): string{return hash('sha256',json_encode([$o['actor'],$o['current']],JSON_THROW_ON_ERROR));}
    private static function redirect(string $url): never{header('Location: '.$url,true,303);exit;}
    public static function handle(array $o): void
    {
        self::$options=$o;self::$error=$_SESSION['portal_pair_error']??null;unset($_SESSION['portal_pair_error']);
        $request=$o['request']??[Http::class,'json'];
        $action=$_POST['action']??'';
        $callback=isset($_GET['portal_pair_code'])||isset($_GET['portal_pair_state']);
        if(!$callback&&!in_array($action,['_portal_pair_start','_portal_pair_finish','_portal_pair_cancel'],true))return;
        header('Cache-Control: no-store');header('Referrer-Policy: no-referrer');
        try{
            if(!$o['admin'])throw new \DomainException('Die Einrichtung ist nur für angemeldete Administratoren verfügbar.');
            if(!$callback){
                $csrf=$_POST[$o['csrf_name']]??null;
                if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!is_string($csrf)||!hash_equals($o['csrf'],$csrf))throw new \DomainException('Die Sitzung ist abgelaufen. Bitte die Einrichtung neu starten.');
            }elseif(($_SERVER['REQUEST_METHOD']??'')!=='GET')throw new \DomainException('Ungültige Rückkehr zur Einrichtung.');
            if($action==='_portal_pair_cancel'){unset($_SESSION['portal_pair_setup']);self::redirect($o['return']);}
            if($action==='_portal_pair_start'){
                $issuer=Http::url(trim(is_string($_POST['pair_portal']??null)?$_POST['pair_portal']:''));
                parse_str(parse_url($issuer,PHP_URL_QUERY)??'',$query);
                if(array_intersect(['api','page','pair','client_id','code','state','challenge','saml'],array_keys($query)))throw new \DomainException('Bitte die Portal-Basisadresse ohne Anmeldeparameter verwenden.');
                $discovery=$request(Http::query($issuer,['api'=>'v1']));
                if(($discovery['version']??null)!==1||($discovery['pairing_supported']??false)!==true)throw new \DomainException('Dieses Portal unterstützt die geführte Einrichtung noch nicht. Bitte zuerst das Portal aktualisieren oder die manuelle Kopplung verwenden.');
                $issuer=Http::issuer($issuer,$discovery['issuer']??null);
                if($o['current']&&$o['current']['issuer']!==$issuer)throw new \DomainException('Eine bestehende Kopplung wird nicht durch einen anderen Anbieter ersetzt. Verwende dafür die manuellen Verbindungseinstellungen.');
                $key=$o['current']['key']??bin2hex(random_bytes(32));
                $pending=['issuer'=>$issuer,'state'=>bin2hex(random_bytes(32)),'verifier'=>bin2hex(random_bytes(32)),'key'=>$key,'binding'=>self::binding($o),'expires'=>time()+600];
                $_SESSION['portal_pair_setup']=$pending;
                $url=Http::query($issuer,['pair'=>'start','state'=>$pending['state'],'challenge'=>hash('sha256',$pending['verifier']),'key_hash'=>hash('sha256',$key),'application'=>$o['application'],'callback'=>$o['callback'],'return_uri'=>$o['return_absolute'],'name'=>$o['name'],'url'=>$o['start']]);
                // A same-origin POST must finish before leaving form-action 'self'.
                $_SESSION['portal_pair_setup']['continue']=$url;self::redirect($o['return']);
            }
            $p=$_SESSION['portal_pair_setup']??null;
            if(!is_array($p)||($p['expires']??0)<=time()||($p['binding']??'')!==self::binding($o))throw new \DomainException('Die Einrichtung ist abgelaufen oder die Verbindung wurde inzwischen geändert. Bitte neu starten.');
            if($callback){
                if(!self::token($_GET['portal_pair_state']??null)||!hash_equals($p['state'],$_GET['portal_pair_state'])||!self::token($_GET['portal_pair_code']??null))throw new \DomainException('Die Rückkehr gehört nicht zu dieser Einrichtung.');
                $_SESSION['portal_pair_setup']['code']=$_GET['portal_pair_code'];unset($_SESSION['portal_pair_setup']['continue']);
                self::redirect($o['return']);
            }
            if($action==='_portal_pair_finish'){
                if(!self::token($p['code']??null))throw new \DomainException('Bitte zuerst die Verbindung im Portal bestätigen.');
                // Consume only once locally as well; do not retry an uncertain exchange.
                unset($_SESSION['portal_pair_setup']['code']);
                $reply=$request(Http::query($p['issuer'],['api'=>'v1/pairing']),['code'=>$p['code'],'verifier'=>$p['verifier']]);
                if(($reply['issuer']??null)!==$p['issuer']||($reply['redirect_uri']??null)!==$o['callback']||($reply['key_hash']??null)!==hash('sha256',$p['key'])||!self::token($reply['client_id']??null))throw new \DomainException('Die Verbindung wurde nicht für dieses Tool bestätigt.');
                if($o['current']&&$o['current']['client_id']!==$reply['client_id'])throw new \DomainException('Die bestehende Dienst-ID darf durch die Einrichtung nicht geändert werden.');
                if(!$o['current'])($o['save'])(['issuer'=>$p['issuer'],'client_id'=>$reply['client_id'],'key'=>$p['key']]);
                unset($_SESSION['portal_pair_setup']);$_SESSION['portal_pair_done']=true;self::redirect($o['return']);
            }
        }catch(\Throwable $e){self::$error=$e instanceof \DomainException?$e->getMessage():'Die Verbindung konnte nicht gespeichert werden. Bestehende Einstellungen bleiben erhalten.';$_SESSION['portal_pair_error']=self::$error;self::redirect($o['return']);}
    }
    public static function render(): void
    {
        $o=self::$options;if(!$o||!$o['admin'])return;
        $e=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $p=$_SESSION['portal_pair_setup']??null;$csrf='<input type="hidden" name="'.$e($o['csrf_name']).'" value="'.$e($o['csrf']).'">';
        ?>
        <section class="border rounded p-3 mb-3" aria-label="Geführte Portal-Einrichtung" data-portal-pairing data-return="<?= $e($o['return']) ?>" data-pending="<?= is_array($p)?'1':'0' ?>" data-issuer="<?= $e($o['current']['issuer']??'') ?>" data-client="<?= $e($o['current']['client_id']??'') ?>">
        <h3 class="h6">Portal verbinden – Schritt für Schritt</h3>
        <ol class="small text-body-secondary"><li>Portal-Adresse eingeben.</li><li>Verbindung und persönliche Freigaben im Portal bestätigen.</li><li>Verbindung übernehmen, Kontozuordnungen prüfen und SSO aktivieren.</li></ol>
        <?php if(self::$error): ?><p class="text-danger" role="alert"><?= $e(self::$error) ?></p><?php endif ?>
        <?php if(!empty($_SESSION['portal_pair_done'])):unset($_SESSION['portal_pair_done']); ?><p role="status">Verbindung bestätigt. Bestehende Kopplungen und Zuordnungen bleiben erhalten. Bei einer neuen Verbindung bleibt SSO zunächst ausgeschaltet: Prüfe jetzt die Konten unter Team und aktiviere danach die Portalanmeldung in den Verbindungseinstellungen.</p><?php endif ?>
        <?php if(is_array($p)&&($p['expires']??0)>time()&&($p['binding']??'')===self::binding($o)): ?>
            <?php if(isset($p['continue'])): ?><a class="btn btn-primary" target="_blank" rel="noopener noreferrer" href="<?= $e($p['continue']) ?>">Im Portal bestätigen (neuer Tab) <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
            <?php elseif(isset($p['code'])): ?><form method="post" action="<?= $e($o['return']) ?>" data-pairing-form><?= $csrf ?><button class="btn btn-primary" name="action" value="_portal_pair_finish">Geprüfte Verbindung übernehmen</button></form>
            <?php else: ?><p class="text-warning">Der einmalige Austausch wurde bereits versucht. Prüfe die Verbindungseinstellungen; falls nötig, starte die Einrichtung neu.</p><?php endif ?>
            <form method="post" action="<?= $e($o['return']) ?>" class="mt-2" data-pairing-form><?= $csrf ?><button class="btn btn-outline-secondary" name="action" value="_portal_pair_cancel">Einrichtung schließen</button></form>
        <?php else: ?>
            <form method="post" action="<?= $e($o['return']) ?>" class="vstack gap-2" data-pairing-form><?= $csrf ?><label class="form-label">Portal-Adresse<input class="form-control" type="url" name="pair_portal" required maxlength="2048" value="<?= $e($o['current']['issuer']??(is_string($_GET['portal_setup_issuer']??null)?$_GET['portal_setup_issuer']:'')) ?>" placeholder="https://portal.example.org/index.php"></label><button class="btn btn-primary align-self-start" name="action" value="_portal_pair_start">Einrichtung starten</button></form>
        <?php endif ?>
        <a class="small d-block mt-2" href="<?= $e($o['team']) ?>">Kontozuordnungen unter Team prüfen</a>
        </section>
        <script src="<?= $e($o['script']) ?>" defer></script>
        <?php
    }
}
