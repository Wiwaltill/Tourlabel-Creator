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
check($admin['role'] === 'admin', 'Initial admin missing');
$_POST = ['name' => 'Alex', 'password' => 'neues Testpasswort', 'repeat' => 'neues Testpasswort', 'current' => 'incorrect'];
denied(fn() => changeProfile($db, $admin));
$_POST['current'] = $password;
$session = session_id();
changeProfile($db, $admin);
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
$transport = static function (string $url) use ($config, $issuer, $base, $expires, $png, &$subject, &$granted): array {
    $logo = 'https://portal.example.org/brand-logo.php';
    if ($url === $logo) {
        return [200, $png];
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
    $reply = match ($params['api']) {
        'v1' => $discovery,
        'v1/connection' => $id + ['version' => 1, 'redirect_uri' => $base . '/portal-login',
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
$login = static function () use ($client, $db, $config): void {
    parse_str(parse_url($client->begin(), PHP_URL_QUERY), $params);
    portalLogin($db, $config, $client, $params['state'], bin2hex(random_bytes(32)));
};
updateConnection($db, $config, $client);
$brand = branding($db);
check($brand['print_owner'] === 'Portal GmbH' && $brand['print_logo'] === 'portal' && $brand['logo'] === 'portal',
    'Portal owner or logo missing');
check($brand['primary_color'] === '#0c62ab' && $brand['header_color'] === '#2e3b40' && $brand['theme'] === 'dark',
    'Portal colors or theme missing');
setImage($db, 'print', $png);
check(branding($db)['print_logo'] === 'print' && branding($db)['logo'] === 'portal', 'Print override changed the portal logo');
setImage($db, 'print', null);
check(setting($db, 'granted') === ['42'], 'Grant not imported');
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
updateConnection($db, $config, $client);
$_SESSION['checked'] = time() - 61;
check(setting($db, 'granted') === [] && currentUser($db, $config, $client) === null, 'Revoked session still active');
check(!isset($_SESSION['ticket']) && !isset($_SESSION['avatar']), 'Private data left after logout');
$granted = true;
updateAccount($db, $user['id'], 'user', false, '');
updateConnection($db, $config, $client);
denied($login);
updateAccount($db, $user['id'], 'user', true, '');
$login();
$off = ['enabled' => false, 'use_brand' => false, 'revision' => 'two'] + $config;
updateConnection($db, $off, $client);
check(currentUser($db, $off, $client) === null && branding($db)['print_owner'] === 'Lokale Firma', 'Local fallback failure');
check(branding($db)['primary_color'] === DEFAULT_BRAND['primary_color'] && branding($db)['theme'] === DEFAULT_BRAND['theme'],
    'Portal design overwrote local settings');
denied($login);
localLogin($db, $email, 'neues Testpasswort');
check(currentUser($db, $off)['id'] === $admin['id'], 'No local admin fallback');
session_destroy();
echo "Local and portal accounts OK\n";
