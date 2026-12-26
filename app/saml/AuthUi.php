<?php
declare(strict_types=1);

namespace PortalSuiteUi;

/** Shared presentation only; callers retain their own session and authorization checks. */
final class AuthUi
{
    public static function logoutUrl(string $issuer): string
    {
        $parts=parse_url($issuer);
        if(!$parts || ($parts['scheme']??'')!=='https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment']) || preg_match('/[\x00-\x20\x7f]/',$issuer))throw new \InvalidArgumentException('Ungültige Portal-Adresse.');
        parse_str($parts['query']??'',$query);$query['page']='logout';
        return explode('?',$issuer,2)[0].'?'.http_build_query($query,'','&',PHP_QUERY_RFC3986);
    }

    public static function logoutPanel(string $login, ?string $issuer=null): void
    {
        $e=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        echo '<section data-portal-logout aria-labelledby="portal-logout-title"><h1 id="portal-logout-title" class="h3">Du bist abgemeldet.</h1><p class="text-body-secondary">Die Sitzung in dieser Anwendung wurde beendet.</p><div class="d-flex flex-wrap gap-2">';
        echo '<a class="btn btn-primary" data-login-again href="'.$e($login).'">Erneut anmelden</a>';
        if($issuer!==null)echo '<a class="btn btn-outline-secondary" data-logout-everywhere href="'.$e(self::logoutUrl($issuer)).'">Überall abmelden</a>';
        echo '</div>';
        if($issuer!==null)echo '<p class="small text-body-secondary mt-3 mb-0">„Überall abmelden“ beendet zusätzlich deine Anmeldung im Produktionsportal. Bereits offene Sitzungen anderer Dienste können bis zu ihrer eigenen Abmeldung oder ihrem Ablauf bestehen bleiben.</p>';
        echo '</section>';
    }
}
