<?php
declare(strict_types=1);

namespace PortalSuiteSaml;

/** Shared SP transport. Trust comes only from the authenticated portal connection. */
final class SamlSp
{
    public static function supported(): bool
    {
        return PHP_VERSION_ID>=80200 && extension_loaded('openssl') && extension_loaded('dom') && extension_loaded('zlib');
    }

    // Run before session_start: a cross-site POST omits a SameSite=Lax cookie.
    // The second POST originates on this application and restores that cookie.
    public static function bridge(): void
    {
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST' || !isset($_POST['SAMLResponse']) || isset($_POST['portal_saml_bridge'])) return;
        $response=$_POST['SAMLResponse']; $relay=$_POST['RelayState']??'';
        if (!is_string($response) || strlen($response)>262144 || !is_string($relay) || !preg_match('/\A[a-f0-9]{64}\z/',$relay)) {http_response_code(400);exit('Ungültige SAML-Antwort.');}
        $nonce=base64_encode(random_bytes(24));
        header('X-Robots-Tag: noindex, nofollow'); header('Cache-Control: no-store'); header('Referrer-Policy: no-referrer');
        header('Content-Type: text/html; charset=utf-8');
        header("Content-Security-Policy: default-src 'none'; script-src 'nonce-$nonce'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
        $e=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        echo '<!doctype html><html lang="de"><meta charset="utf-8"><title>Anmeldung fortsetzen</title><body><form method="post"><input type="hidden" name="portal_saml_bridge" value="1"><input type="hidden" name="SAMLResponse" value="'.$e($response).'"><input type="hidden" name="RelayState" value="'.$e($relay).'"><noscript><button>Anmeldung fortsetzen</button></noscript></form><script nonce="'.$nonce.'">document.forms[0].submit()</script></body></html>';
        exit;
    }

    public static function returnTarget(mixed $value, string $fallback): string
    {
        if(!is_string($value)||strlen($value)>2048||preg_match('/[\\\\\x00-\x20\x7f]/',$value)||str_starts_with($value,'//'))return $fallback;
        $parts=parse_url($value);
        if(!$parts||isset($parts['scheme'])||isset($parts['host'])||preg_match('~(?:^|/)(?:login|portal-login)(?:\.php)?$~',$parts['path']??'')||preg_match('/(?:^|&)page=(?:login|portal-login)(?:&|$)/',$parts['query']??''))return $fallback;
        return $value;
    }

    public static function settings(string $issuer, string $callback, array $metadata): array
    {
        if (!self::supported()) throw new \DomainException('SAML benötigt PHP 8.2+, OpenSSL, DOM und zlib.');
        $expected=self::query($issuer,['saml'=>'sso']);
        if (($metadata['entity_id']??null)!==$issuer || ($metadata['sso_url']??null)!==$expected
            || ($metadata['acs_url']??null)!==$callback || !is_string($metadata['sp_entity_id']??null)
            || !is_string($metadata['certificate']??null) || strlen($metadata['certificate'])>16384
            || !openssl_x509_read($metadata['certificate'])) throw new \DomainException('Das Portal hat keine gültige SAML-Konfiguration bestätigt. Bitte zuerst das Portal aktualisieren.');
        $cert=openssl_x509_parse($metadata['certificate']);
        if(!$cert || ($cert['validFrom_time_t']??PHP_INT_MAX)>time() || ($cert['validTo_time_t']??0)<=time())throw new \DomainException('Das SAML-Zertifikat des Portals ist abgelaufen oder noch nicht gültig.');
        $url=parse_url($callback);
        if (($url['scheme']??'')!=='https' || isset($url['query']) || isset($url['fragment']) || isset($url['user'])) throw new \DomainException('Die SAML-Rücksprungadresse muss HTTPS verwenden.');
        return ['strict'=>true, 'debug'=>false,
            'sp'=>['entityId'=>$metadata['sp_entity_id'], 'assertionConsumerService'=>['url'=>$callback,'binding'=>'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST'], 'NameIDFormat'=>'urn:oasis:names:tc:SAML:2.0:nameid-format:persistent'],
            'idp'=>['entityId'=>$issuer,'singleSignOnService'=>['url'=>$expected,'binding'=>'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect'],'x509cert'=>$metadata['certificate']],
            'security'=>['authnRequestsSigned'=>false,'wantMessagesSigned'=>true,'wantAssertionsSigned'=>true,
                'wantNameId'=>true,'wantXMLValidation'=>true,'rejectUnsolicitedResponsesWithInResponseTo'=>true,
                'destinationStrictlyMatches'=>true,'relaxDestinationValidation'=>false,'requestedAuthnContext'=>false,
                'signatureAlgorithm'=>'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256',
                'digestAlgorithm'=>'http://www.w3.org/2001/04/xmlenc#sha256',
                'allowRSA15KeyTransport'=>false]];
    }

    private static function load(): void { require_once __DIR__.'/vendor/autoload.php'; }
    private static function query(string $url, array $params): string { return $url.(str_contains($url,'?')?'&':'?').http_build_query($params,'','&',PHP_QUERY_RFC3986); }

    public static function begin(string $issuer, string $callback, array $metadata, string $fingerprint, string $returnTo='', array $context=[]): string
    {
        $settings=self::settings($issuer,$callback,$metadata); self::load();
        $request=new \OneLogin\Saml2\AuthnRequest(new \OneLogin\Saml2\Settings($settings));
        $state=bin2hex(random_bytes(32));
        $pending=array_filter($_SESSION['portal_saml']??[],static fn($p)=>is_array($p)&&($p['expires']??0)>time());
        $pending[$state]=['id'=>$request->getId(),'expires'=>time()+600,'connection'=>$fingerprint,'settings'=>$settings,'return_to'=>$returnTo,'context'=>$context];
        $_SESSION['portal_saml']=array_slice($pending,-5,null,true);
        return self::query($metadata['sso_url'],['SAMLRequest'=>$request->getRequest(),'RelayState'=>$state]);
    }

    public static function consume(string $fingerprint, ?array $post=null): array
    {
        $post??=$_POST;
        $state=$post['RelayState']??null;
        $pending=is_string($state)?($_SESSION['portal_saml'][$state]??null):null;
        if(is_string($state))unset($_SESSION['portal_saml'][$state]);
        if (!is_array($pending) || ($pending['expires']??0)<=time() || !hash_equals($pending['connection'],$fingerprint)
            || !is_string($post['SAMLResponse']??null) || strlen($post['SAMLResponse'])>262144) throw new \DomainException('Die SAML-Anmeldung ist abgelaufen oder ungültig. Bitte erneut starten.');
        self::load();
        $response=new \OneLogin\Saml2\Response(new \OneLogin\Saml2\Settings($pending['settings']),$post['SAMLResponse']);
        $xpath=new \DOMXPath($response->document);$xpath->registerNamespace('ds','http://www.w3.org/2000/09/xmldsig#');
        foreach($xpath->query('//ds:SignatureMethod') as $method)if($method->getAttribute('Algorithm')!=='http://www.w3.org/2001/04/xmldsig-more#rsa-sha256')throw new \DomainException('Das SAML-Signaturverfahren ist nicht zugelassen.');
        foreach($xpath->query('//ds:DigestMethod') as $method)if($method->getAttribute('Algorithm')!=='http://www.w3.org/2001/04/xmlenc#sha256')throw new \DomainException('Das SAML-Prüfsummenverfahren ist nicht zugelassen.');
        if(!$response->isValid($pending['id']))throw new \DomainException('Die SAML-Antwort konnte nicht bestätigt werden. Bitte erneut anmelden.');
        $sub=$response->getNameId(); $attributes=$response->getAttributes();
        $code=$attributes['portal_api_code']??[];
        if(!is_string($sub)||!preg_match('/\A[1-9][0-9]{0,18}\z/',$sub)||count($code)!==1||!is_string($code[0])||!preg_match('/\A[a-f0-9]{64}\z/',$code[0]))throw new \DomainException('Die SAML-Antwort enthält keine gültige Portalidentität.');
        return ['sub'=>$sub,'code'=>$code[0],'return_to'=>$pending['return_to'],'context'=>$pending['context']??[]];
    }

    public static function identity(array $claim, array $identity, string $issuer): array
    {
        if(($identity['iss']??null)!==$issuer || ($identity['sub']??null)!==$claim['sub'])throw new \DomainException('SAML- und Portalidentität stimmen nicht überein.');
        return $identity;
    }
}
