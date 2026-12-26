<?php
declare(strict_types=1);

namespace TourlabelAuthTest;

use Closure;
use DomainException;
use LogicException;
use Portal;
use RuntimeException;

require_once __DIR__ . '/../app/core.php';
require_once __DIR__ . '/../app/auth.php';

function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new LogicException($message);
    }
}

function denied(Closure $operation): void
{
    try {
        $operation();
    } catch (DomainException|RuntimeException) {
        return;
    }
    throw new LogicException('Expected account operation to be denied');
}

session_start(['use_cookies' => 0, 'cache_limiter' => '']);
$db = dbOpen(':memory:');
$base = 'https://labels.example.org/tour';
$email = 'admin@example.org';
$password = 'lokaler Testzugang';
initialize($db, $base, 'Lokale Firma', 'Alex', $email, $password);
denied(fn() => localLogin($db, $email, 'incorrect'));
localLogin($db, $email, $password);
$admin = currentUser($db, []);
\PortalLocalLogin\saveUsername($db, (int)$admin['id'], 'alex');
clearLogin();
localLogin($db, ' ALEX ', $password);
check(currentUser($db, [])['id'] === $admin['id'], 'Username login must establish the same session');
check($admin['role'] === 'admin', 'Initial admin missing');
$_POST = ['name' => 'Alex', 'password' => 'neues Testpasswort', 'repeat' => 'neues Testpasswort', 'current' => 'incorrect'];
denied(fn() => changeProfile($db, $admin));
$_POST['current'] = $password;
$_POST['local_username'] = 'alex.new';
$session = session_id();
changeProfile($db, $admin);
check(\PortalLocalLogin\username($db, (int)$admin['id']) === 'alex.new', 'Profile saves the local username');
check(session_id() !== $session && currentUser($db, [])['revision'] > $admin['revision'], 'Profile session not renewed');
clearLogin();
denied(fn() => localLogin($db, $email, $password));

$issuer = 'https://portal.example.org/index.php';
$config = ['issuer' => $issuer, 'client_id' => str_repeat('a', 64), 'key' => str_repeat('b', 64),
    'use_brand' => true, 'enabled' => true, 'revision' => 'one'];
$subject = ['sub' => '42', 'name' => 'Alex', 'username' => 'alex'];
$expires = time() + 1800;
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
$granted = true;
$notify = false;
$failAccounts = false;
$failLogo = false;
$transport = static function (string $url) use ($config, $issuer, $base, $expires, $png, &$subject, &$granted,
    &$notify, &$failAccounts, &$failLogo): array {
    $logo = 'https://portal.example.org/brand-logo.php';
    if ($url === $logo) {
        return [$failLogo ? 503 : 200, $png];
    }
    parse_str(parse_url($url, PHP_URL_QUERY), $params);
    $id = ['issuer' => $issuer, 'client_id' => $config['client_id']];
    $discovery = ['version' => 1, 'issuer' => $issuer, 'authorization_endpoint' => $issuer];
    foreach (['connection', 'accounts', 'exchange', 'services', 'avatar'] as $name) {
        $discovery[$name . '_endpoint'] = $issuer . '?api=v1/' . $name;
    }
    if (!$granted && $params['api'] === 'v1/services') {
        return [403, '{"error":"invalid_services_ticket"}'];
    }
    if ($failAccounts && $params['api'] === 'v1/accounts') {
        return [503, ''];
    }
    $reply = match ($params['api']) {
        'v1' => $discovery,
        'v1/connection' => $id + ['version' => 1, 'redirect_uri' => $base . '/portal-login',
            'notify_uri' => $notify ? $base . '/portal-sync' : null,
            'branding' => ['company_name' => 'Portal GmbH', 'logo_url' => $logo,
                'primary_color' => '#0c62ab', 'header_color' => '#2e3b40', 'theme' => 'dark']],
        'v1/accounts' => $id + ['accounts' => $granted ? [$subject + ['is_admin' => 1]] : []],
        'v1/exchange' => $subject + ['iss' => $issuer, 'services_ticket' => $expires . '.' . str_repeat('c', 64), 'services_expires' => $expires],
        'v1/services' => $id + ['services' => [['name' => 'Cloud', 'url' => 'https://cloud.example.org/']]],
        'v1/avatar' => $id + ['sub' => $subject['sub'], 'avatar' => ['type' => 'image/png', 'data' => base64_encode($png)]],
    };
    return [200, json_encode($reply, JSON_THROW_ON_ERROR)];
};
$client = new Portal($issuer, $config['client_id'], $config['key'], $transport);
$login = static function () use ($db, $config, &$subject, $issuer, $expires): void {
    finishPortalLogin($db,$config,$subject+['iss'=>$issuer,'services_ticket'=>$expires.'.'.str_repeat('c',64),'services_expires'=>$expires]);
};
updateConnection($db, $config, $client);
denied(fn()=>localLogin($db,$email,'neues Testpasswort'));
establishSession($admin);
check(currentUser($db,$config,$client)===null,'Enabled SSO must invalidate an existing local session');
$brand = branding($db);
check($brand['print_owner'] === 'Portal GmbH' && $brand['print_logo'] === 'portal' && $brand['logo'] === 'portal',
    'Portal owner or logo missing');
check($brand['primary_color'] === '#0c62ab' && $brand['header_color'] === '#2e3b40' && $brand['theme'] === 'dark',
    'Portal colors or theme missing');
setImage($db, 'print', $png);
check(branding($db)['print_logo'] === 'print' && branding($db)['logo'] === 'portal', 'Print override changed the portal logo');
setImage($db, 'print', null);
check(setting($db, 'granted') === ['42'], 'Grant not imported');
// Portals without notifications must still work, even inside the normal one-minute cache.
check(!setting($db, 'portal_notify')['registered'], 'Unsupported notifications shown as active');
$granted = false;
refreshPortal($db, $config, true, $client);
check(setting($db, 'granted') === [], 'Directory did not refresh inside cache interval');
$granted = true;
$failLogo = true;
storeSetting($db, 'brand_time', 0);
refreshPortal($db, $config, true, $client);
check(setting($db, 'granted') === ['42'], 'Logo failure blocked new grants');
$failLogo = false;
$notify = true;
updateConnection($db, $config, $client);
$subscription = setting($db, 'portal_notify');
check($subscription['registered'] && $subscription['token'] !== $config['key'], 'Missing notification registration');
$token = $subscription['token'];
$notice = ['issuer' => $issuer, 'client_id' => $config['client_id'], 'event' => str_repeat('d', 64)];
denied(fn() => receivePortalNotice($db, $config['key'], json_encode($notice)));
foreach ([['issuer' => 'https://other.example.org'], ['client_id' => str_repeat('1', 64)], ['event' => 'bad']] as $invalid) {
    denied(fn() => receivePortalNotice($db, $token, json_encode($invalid + $notice)));
}
check(setting($db, 'portal_notice') === null, 'Invalid events changed the account cache');
check(receivePortalNotice($db, $token, json_encode($notice)), 'Notification was lost');
$failAccounts = true;
refreshPortal($db, $config, false, $client);
check(setting($db, 'portal_notice')['pending'] && setting($db, 'granted') === ['42'], 'Failed pull lost grants or pending refresh');
$failAccounts = false;
refreshPortal($db, $config, false, $client);
check(!setting($db, 'portal_notice')['pending'], 'The next visit did not retry the pending notice');
// A newer event arriving during an accounts request must survive the older response.
$newer = ['event' => str_repeat('f', 64)] + $notice;
$delayed = new Portal($issuer, $config['client_id'], $config['key'],
    static function (string $url) use ($db, $token, $newer, $transport): array {
        if (str_ends_with($url, 'v1/accounts')) {
            receivePortalNotice($db, $token, json_encode($newer));
        }
        return $transport($url);
    });
$granted = false;
denied(fn() => pullPortalAccounts($db, $config, $delayed));
check(setting($db, 'portal_notice')['pending'] && setting($db, 'granted') === ['42'], 'Older response won a race');
$granted = true;
refreshPortal($db, $config, false, $client);
$login();
$user = currentUser($db, $config, $client);
check($user['role'] === 'freelancer' && $user['id'] !== $admin['id'] && !$user['password_hash'], 'Unsafe portal provisioning');
check($_SESSION['avatar'] === $png && $_SESSION['services'][0]['name'] === 'Cloud', 'No services or avatar');
denied(fn() => changeProfile($db, $user));
denied(fn() => updateAccount($db, $user['id'], 'admin', true, 'local password'));
updateAccount($db, $user['id'], 'admin', true, '');
check(currentUser($db, $config, $client) === null, 'Role change retained an old session');
denied(fn() => updateAccount($db, $admin['id'], 'user', true, ''));
denied(fn() => updateAccount($db, $admin['id'], 'admin', false, ''));
$subject['name'] = 'Alex Neu';
updateConnection($db, $config, $client);
$login();
$renamed = currentUser($db, $config, $client);
check($renamed['id'] === $user['id'] && $renamed['name'] === 'Alex Neu' && $renamed['role'] === 'admin', 'Identity or local role lost');
$granted = false;
$notice['event'] = str_repeat('e', 64);
receivePortalNotice($db, $token, json_encode($notice));
refreshPortal($db, $config, false, $client);
check($_SESSION['checked'] > time() - 60, 'Expected a recently checked ticket');
check(setting($db, 'granted') === [] && currentUser($db, $config, $client) === null, 'Revoked session still active');
check(!isset($_SESSION['ticket']) && !isset($_SESSION['avatar']), 'Private data left after logout');
$granted = true;
$login();
check(currentUser($db, $config, $client) !== null, 'Re-granted account could not sign in');
$granted = false;
$_SESSION['checked'] = time() - 61;
check(currentUser($db, $config, $client) === null, 'Missed notice bypassed periodic session check');
$granted = true;
denied(fn()=>addLocalUser($db,'Local','new@example.org','valid test password','user'));
denied(fn()=>updateAccount($db,$user['id'],'user',false,''));
query($db,"INSERT INTO users(name,issuer,subject,role,active) VALUES('Second portal admin',?,'second-admin','admin',1)",[$issuer]);
updateAccount($db, $user['id'], 'user', false, '');
updateConnection($db, $config, $client);
denied($login);
updateAccount($db, $user['id'], 'user', true, '');
$login();
$off = ['enabled' => false, 'use_brand' => false, 'revision' => 'two'] + $config;
updateConnection($db, $off, $client);
denied(fn() => receivePortalNotice($db, $token, json_encode($notice)));
check(setting($db, 'portal_notice') === null, 'Obsolete connection retained events');
check(currentUser($db, $off, $client) === null && branding($db)['print_owner'] === 'Lokale Firma', 'Local fallback failure');
check(branding($db)['primary_color'] === DEFAULT_BRAND['primary_color'] && branding($db)['theme'] === DEFAULT_BRAND['theme'],
    'Portal design overwrote local settings');
denied($login);
localLogin($db, $email, 'neues Testpasswort');
check(currentUser($db, $off)['id'] === $admin['id'], 'No local admin fallback');
session_destroy();
echo "Local and portal accounts OK\n";
