<?php
declare(strict_types=1);
namespace PortalSuitePairing;

/** Small HTTPS client for explicit administrator setup, never for browser-supplied redirects. */
final class Http
{
    public static function url(mixed $url): string
    {
        if(!is_string($url)||strlen($url)>2048||preg_match('~[\\\\\x00-\x20\x7f]~',$url)||!filter_var($url,FILTER_VALIDATE_URL))throw new \DomainException('Bitte eine gültige öffentliche HTTPS-Adresse eingeben.');
        $p=parse_url($url);
        if(($p['scheme']??'')!=='https'||isset($p['user'])||isset($p['pass'])||isset($p['fragment'])||($p['port']??443)!==443)throw new \DomainException('Die Verbindung benötigt HTTPS auf Port 443 ohne Zugangsdaten oder Fragment.');
        return $url;
    }
    public static function query(string $url,array $params): string
    {
        self::url($url);$p=parse_url($url);parse_str($p['query']??'',$query);
        return explode('?',$url,2)[0].'?'.http_build_query(array_replace($query,$params),'','&',PHP_QUERY_RFC3986);
    }
    public static function issuer(string $requested,mixed $reported): string
    {
        self::url($requested);self::url($reported);
        if($requested===$reported)return $requested;
        $parts=explode('?',$requested,2);$suffix=isset($parts[1])?'?'.$parts[1]:'';$base=rtrim($parts[0],'/');
        if(!in_array($reported,[$base.'/'.$suffix,$base.'/index.php'.$suffix],true))throw new \DomainException('Die gemeldete Portal-Adresse stimmt nicht mit dem eingegebenen Anbieter überein.');
        return $reported;
    }
    public static function addresses(array $records): array
    {
        $ips=[];
        foreach($records as $r){$ip=$r['ip']??$r['ipv6']??null;if(!$ip)continue;
            if(!defined('FILTER_FLAG_GLOBAL_RANGE')||!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_GLOBAL_RANGE)||str_starts_with(strtolower($ip),'::ffff:'))throw new \DomainException('Interne oder reservierte Serveradressen sind für die Einrichtung nicht erlaubt.');
            $ips[]=str_contains($ip,':')?'['.$ip.']':$ip;
        }
        if(!$ips)throw new \DomainException('Die Serveradresse konnte nicht öffentlich aufgelöst werden.');return array_values(array_unique($ips));
    }
    public static function request(string $url,?array $post=null): string
    {
        self::url($url);
        if(!function_exists('curl_init'))throw new \DomainException('Für die automatische Einrichtung wird PHP-cURL benötigt.');
        $host=parse_url($url,PHP_URL_HOST);$ips=self::addresses(@dns_get_record($host,DNS_A|DNS_AAAA)?:[]);
        $h=curl_init($url);$body='';
        try{
            curl_setopt_array($h,[CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROXY=>'',CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>10,CURLOPT_RESOLVE=>[$host.':443:'.implode(',',$ips)],CURLOPT_HTTPHEADER=>['Accept: application/json, application/samlmetadata+xml, application/xml'],CURLOPT_WRITEFUNCTION=>static function($h,string $part)use(&$body):int{if(strlen($body)+strlen($part)>1024*1024)return 0;$body.=$part;return strlen($part);}]);
            if($post!==null)curl_setopt_array($h,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($post,'','&',PHP_QUERY_RFC3986)]);
            if(curl_exec($h)===false||(int)curl_getinfo($h,CURLINFO_RESPONSE_CODE)!==200)throw new \DomainException('Der Server hat die Einrichtung nicht bestätigt. Prüfe Adresse und Erreichbarkeit; Weiterleitungen werden nicht verfolgt.');
            return $body;
        }finally{curl_close($h);}
    }
    public static function json(string $url,?array $post=null): array
    {
        try{$result=json_decode(self::request($url,$post),true,64,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new \DomainException('Der Server hat keine gültigen Verbindungsdaten geliefert.');}
        if(!is_array($result))throw new \DomainException('Ungültige Verbindungsantwort.');return $result;
    }
}
