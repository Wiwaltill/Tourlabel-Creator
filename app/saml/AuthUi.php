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

    public static function header(string $company,string $logo,string $app,string $appLogo): void
    {
        require_once __DIR__.'/../portal-updater/brand.php';
        echo '<header class="suite-auth-header pc-header portal-navbar py-3 shadow-sm"><div class="container"><div class="navbar-brand suite-brand">';
        brand($company,$logo,$app,$appLogo);
        echo '</div></div></header>';
    }

    public static function heading(string $title,string $description,string $icon='box-arrow-in-right'): void
    {
        $e=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $icons=['box-arrow-in-right'=>'<svg aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="suite-auth-icon bi bi-box-arrow-in-right" viewBox="0 0 16 16">
  <path fill-rule="evenodd" d="M6 3.5a.5.5 0 0 1 .5-.5h8a.5.5 0 0 1 .5.5v9a.5.5 0 0 1-.5.5h-8a.5.5 0 0 1-.5-.5v-2a.5.5 0 0 0-1 0v2A1.5 1.5 0 0 0 6.5 14h8a1.5 1.5 0 0 0 1.5-1.5v-9A1.5 1.5 0 0 0 14.5 2h-8A1.5 1.5 0 0 0 5 3.5v2a.5.5 0 0 0 1 0z"/>
  <path fill-rule="evenodd" d="M11.854 8.354a.5.5 0 0 0 0-.708l-3-3a.5.5 0 1 0-.708.708L10.293 7.5H1.5a.5.5 0 0 0 0 1h8.793l-2.147 2.146a.5.5 0 0 0 .708.708z"/>
</svg>','box-arrow-right'=>'<svg aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="suite-auth-icon bi bi-box-arrow-right" viewBox="0 0 16 16">
  <path fill-rule="evenodd" d="M10 12.5a.5.5 0 0 1-.5.5h-8a.5.5 0 0 1-.5-.5v-9a.5.5 0 0 1 .5-.5h8a.5.5 0 0 1 .5.5v2a.5.5 0 0 0 1 0v-2A1.5 1.5 0 0 0 9.5 2h-8A1.5 1.5 0 0 0 0 3.5v9A1.5 1.5 0 0 0 1.5 14h8a1.5 1.5 0 0 0 1.5-1.5v-2a.5.5 0 0 0-1 0z"/>
  <path fill-rule="evenodd" d="M15.854 8.354a.5.5 0 0 0 0-.708l-3-3a.5.5 0 0 0-.708.708L14.293 7.5H5.5a.5.5 0 0 0 0 1h8.793l-2.147 2.146a.5.5 0 0 0 .708.708z"/>
</svg>'];
        echo '<div class="text-center">'.($icons[$icon]??$icons['box-arrow-in-right']).'<h1 class="h4" tabindex="-1">'.$e($title).'</h1><p class="small text-body-secondary mb-0">'.$e($description).'</p></div><hr>';
    }

    public static function logoutPanel(string $login, ?string $issuer=null): void
    {
        $e=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        echo '<section class="suite-auth" data-portal-logout aria-label="Abmeldung">';
        self::heading('Du bist abgemeldet.','Die Sitzung in dieser Anwendung wurde beendet.','box-arrow-right');
        echo '<div class="row g-2"><div class="col-sm-6"><a class="btn btn-primary w-100" data-login-again href="'.$e($login).'">Erneut anmelden</a></div>';
        if($issuer!==null)echo '<div class="col-sm-6"><a class="btn btn-secondary w-100" data-logout-everywhere href="'.$e(self::logoutUrl($issuer)).'">Überall abmelden</a></div>';
        echo '</div>';
        if($issuer!==null)echo '<p class="small text-body-secondary mt-3 mb-0">„Überall abmelden“ beendet zusätzlich deine Anmeldung im Produktionsportal. Bereits offene Sitzungen anderer Dienste können bis zu ihrer eigenen Abmeldung oder ihrem Ablauf bestehen bleiben.</p>';
        echo '</section>';
    }
}
