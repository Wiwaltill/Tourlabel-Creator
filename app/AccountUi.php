<?php
declare(strict_types=1);
namespace PortalSuiteUi;

/** Shared account presentation. Callers keep their own authorization and persistence. */
final class AccountUi
{
    private static function e(string $value): string {return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
    public static function identity(array $account,bool $profile=false): void
    {
        $e=self::e(...);$name=(string)($account['name']??'Konto');
        echo '<div class="suite-account-identity">';
        if($profile){
            $avatar=(string)($account['avatar']??'');
            if($avatar!=='')echo '<img class="suite-profile-avatar" src="'.$e($avatar).'" alt="" decoding="async">';
            else echo '<span class="suite-profile-avatar suite-profile-initial" aria-hidden="true">'.$e(preg_match('/\A\X/u',$name,$match)?strtoupper($match[0]):'?').'</span>';
        }
        echo '<div class="suite-account-text"><'.($profile?'h2 class="h5 mb-1"':'strong').'>'.$e($name).(!empty($account['self'])?' (Du)':'').'</'.($profile?'h2':'strong').'>';
        $details=[];
        foreach(['username','email'] as $field){$value=trim((string)($account[$field]??''));if($field==='email'&&str_ends_with($value,'@sso.invalid'))$value='';if($value!==''&&!in_array(strtolower($value),array_map('strtolower',$details),true))$details[]=$value;}
        echo '<div class="small text-body-secondary">'.$e(implode(' · ',$details)).'</div>';
        if($profile)echo '<div class="small text-body-secondary">'.$e((string)($account['role']??'')).' · '.(!empty($account['sso'])?'Portalkonto':'Lokales Konto').'</div>';
        echo '</div></div>';
    }
    public static function row(array $account,callable $controls): void
    {
        echo '<div class="suite-account-line">';self::identity($account);
        echo '<div class="suite-account-controls">';$controls();echo '</div></div>';
    }
    public static function controls(array $options): void
    {
        $e=self::e(...);$disabled=!empty($options['disabled']);
        $roleName=$options['role_name']??'role';$statusName=$options['status_name']??'active';
        echo '<label class="suite-role-field"><span class="visually-hidden">Rolle für '.$e($options['name']).'</span><select class="form-select form-select-sm" name="'.$e($roleName).'"'.($disabled?' disabled':'').'>';
        foreach($options['roles'] as $value=>$label)echo '<option value="'.$e((string)$value).'"'.((string)$value===(string)$options['role']?' selected':'').(in_array((string)$value,$options['disabled_roles']??[],true)?' disabled':'').'>'.$e($label).'</option>';
        echo '</select></label><label class="form-check mb-0 suite-status-field"><input class="form-check-input" type="checkbox" name="'.$e($statusName).'" value="1"'.(!empty($options['active'])?' checked':'').(($disabled||!empty($options['status_disabled']))?' disabled':'').'><span class="form-check-label">Aktiv</span></label>';
        echo '<button class="btn btn-sm btn-outline-secondary suite-account-save" type="submit"'.($disabled?' disabled':'').'>Speichern</button>';
    }
    public static function profileHeader(array $account): void
    {
        echo '<h1 class="h3 mb-3">Mein Profil</h1><section class="card card-body suite-profile-card">';self::identity($account,true);echo '</section>';
    }
    public static function profile(array $account,?string $issuer): void
    {
        echo '<div class="suite-profile" data-suite-profile>';self::profileHeader($account);
        if($issuer!==null){
            echo '<section class="card card-body suite-profile-card"><h2 class="h5">Kontoverwaltung</h2>';
            $parts=parse_url($issuer);
            if(!$parts||($parts['scheme']??'')!=='https'||empty($parts['host'])||isset($parts['user'])||isset($parts['pass']))throw new \InvalidArgumentException('Ungültige Portal-Adresse.');
            parse_str($parts['query']??'',$query);$query['page']='profile';
            $url=explode('?',$issuer,2)[0].'?'.http_build_query($query,'','&',PHP_QUERY_RFC3986);
            echo '<p class="small text-body-secondary">Name, Benutzername, E-Mail-Adresse, Profilbild und Passwort werden zentral im Produktionsportal verwaltet.</p><a class="btn btn-outline-primary align-self-start" href="'.self::e($url).'" target="_blank" rel="noopener noreferrer">Profil im Produktionsportal verwalten<span class="visually-hidden"> (öffnet in einem neuen Tab)</span></a>';
            echo '</section>';
        }
        echo '</div>';
    }
}
