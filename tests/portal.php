<?php
declare(strict_types=1);

namespace TourlabelPortalTest;

use Closure;
use InvalidArgumentException;
use LogicException;
use Portal;
use RuntimeException;

require_once __DIR__ . '/../app/Portal.php';

function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new LogicException($message);
    }
}

function rejects(Closure $operation, ?int $status = null): void
{
    try {
        $operation();
    } catch (RuntimeException|InvalidArgumentException $e) {
        check($status === null || $e->getCode() === $status, 'Unexpected error status');
        return;
    }
    throw new LogicException('An invalid portal request or response was accepted');
}

function login(Portal $portal): array
{
    parse_str(parse_url($portal->begin(), PHP_URL_QUERY), $params);
    check(array_keys($params) === ['tenant', 'client_id', 'state', 'challenge'], 'Unexpected login parameters');
    check($params['tenant'] === 'test' && $params['client_id'] === str_repeat('a', 64), 'Lost portal query');
    return $params;
}

$_SESSION = [];
$issuer = 'https://portal.example.org/produktion/index.php?tenant=test';
$callback = 'https://labels.example.org/app/portal-login';
$client = str_repeat('a', 64);
$secret = str_repeat('b', 64);
$code = str_repeat('c', 64);
$expires = time() + 3600;
$ticket = $expires . '.' . str_repeat('d', 64);
$logo = 'https://portal.example.org/produktion/brand-logo.php';
$png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';
$account = ['sub' => '42', 'name' => 'Mara Müller', 'username' => 'mara'];
$identity = ['issuer' => $issuer, 'client_id' => $client];
$brand = ['company_name' => 'Bühne', 'primary_color' => '#dc3545', 'header_color' => '#123abc',
    'theme' => 'system', 'logo_url' => $logo];
$responses = [
    'v1' => ['issuer' => $issuer, 'version' => 1, 'authorization_endpoint' => $issuer],
    'v1/connection' => $identity + ['version' => 1, 'redirect_uri' => $callback, 'branding' => $brand],
    'v1/accounts' => $identity + ['accounts' => [$account + ['is_admin' => 1, 'email' => 'unused@example.org']]],
    'v1/exchange' => $account + ['iss' => $issuer, 'services_ticket' => $ticket, 'services_expires' => $expires],
    'v1/avatar' => $identity + ['sub' => '42', 'avatar' => ['data' => $png, 'type' => 'image/png']],
    'v1/services' => $identity + ['services' => [
        ['name' => 'Cloud', 'url' => 'https://cloud.example.org/', 'icon' => 'cloud-fill'],
        ['name' => 'Team', 'url' => 'https://team.example.org/', 'icon' => 'x" onclick="'],
        ['name' => 'Invalid', 'url' => 'javascript:alert(1)'],
        ['name' => 'Invalid', 'url' => 'https://user:password@example.org/'],
    ]],
];
foreach (['connection', 'accounts', 'exchange', 'avatar', 'services'] as $name) {
    $responses['v1'][$name . '_endpoint'] = $issuer . '&api=v1%2F' . $name;
}
$original = $responses;
$calls = [];
$image = base64_decode($png);
$status = 200;
$transport = static function (string $url, array $headers, ?string $post) use (
    &$responses, &$calls, &$status, &$image, $secret, $client, $logo, $issuer
): array {
    check(!str_contains($url, $secret), 'Key in URL');
    $auth = in_array('X-Portal-Key: ' . $secret, $headers, true);
    if ($url === $logo) {
        check(!$auth && $post === null, 'Key sent with logo');
        $calls[] = ['logo'];
        return [$status, $image];
    }
    check(str_starts_with($url, $issuer . '&api='), 'Untrusted portal endpoint');
    parse_str(parse_url($url, PHP_URL_QUERY), $query);
    $api = $query['api'];
    parse_str($post ?? '', $fields);
    if ($api === 'v1') {
        check(!$auth && $post === null, 'Key sent with discovery');
    } else {
        check($auth && $fields['client_id'] === $client, 'Missing API credentials');
        check(in_array('Content-Type: application/x-www-form-urlencoded', $headers, true), 'Incorrect form encoding');
    }
    $calls[] = [$api, $fields];
    $reply = $responses[$api];
    return [$status, is_string($reply) ? $reply : json_encode($reply, JSON_THROW_ON_ERROR)];
};
$newPortal = static fn() => new Portal($issuer, $client, $secret, $transport);
$portal = $newPortal();
check($portal->verify($callback) === $brand, 'Branding mismatch');
check($portal->logo($logo) === $image && $portal->logo(null) === null, 'Logo mismatch');
check($portal->accounts() === [$account + ['is_admin' => true]], 'Wrong account mapping');
$responses['v1/accounts']['accounts'] = [$account];
check($portal->accounts()[0]['is_admin'] === false, 'Missing admin flag must not grant admin');
$responses['v1/accounts']['accounts'] = [];
check($portal->accounts() === [], 'Access removal not reflected');
$responses = $original;

// Two tabs can finish out of order. Neither a foreign nor a consumed state triggers HTTP.
$first = login($portal);
$second = login($portal);
check($first['state'] !== $second['state'] && $first['challenge'] !== $second['challenge'], 'Reused nonce');
foreach ([$second, $first] as $pending) {
    $before = count($calls);
    rejects(fn() => $newPortal()->exchange(str_repeat('f', 64), $code));
    check(count($calls) === $before, 'HTTP on foreign state');
    $user = $newPortal()->exchange($pending['state'], $code);
    check($user === $original['v1/exchange'], 'Identity mismatch');
    [$api, $fields] = end($calls);
    check($api === 'v1/exchange' && $fields['code'] === $code
        && hash('sha256', $fields['verifier']) === $pending['challenge'], 'Wrong verifier or code');
    $before = count($calls);
    rejects(fn() => $newPortal()->exchange($pending['state'], $code));
    check(count($calls) === $before, 'HTTP on state replay');
}
$pending = login($portal);
$_SESSION['portal_pending'][0]['expires'] = time() - 1;
$before = count($calls);
rejects(fn() => $newPortal()->exchange($pending['state'], $code));
$rotated = new Portal($issuer, $client, str_repeat('1', 64), $transport);
$pending = login($portal);
rejects(fn() => $rotated->exchange($pending['state'], $code));
check(count($calls) === $before, 'HTTP on expired state or rotated connection');
$pending = login($portal);
$status = 400;
rejects(fn() => $portal->exchange($pending['state'], $code), 400);
$status = 200;
rejects(fn() => $portal->exchange($pending['state'], $code));
$responses['v1/exchange']['iss'] = 'https://wrong.example.org/';
$pending = login($portal);
rejects(fn() => $portal->exchange($pending['state'], $code));
$responses = $original;

$links = $portal->services('42', $ticket);
check(count($links) === 2 && $links[0]['icon'] === 'cloud-fill' && $links[1]['icon'] === 'globe', 'Unsafe link or icon');
check(end($calls)[1] === ['client_id' => $client, 'sub' => '42', 'ticket' => $ticket], 'Wrong service ticket');
rejects(fn() => $portal->services('42', '1.' . str_repeat('d', 64)), 403);
check($portal->avatar('42', $ticket) === $image, 'Avatar mismatch');
rejects(fn() => $portal->avatar('43', $ticket));
$responses['v1/avatar']['avatar']['type'] = 'image/jpeg';
rejects(fn() => $portal->avatar('42', $ticket));
$responses['v1/avatar']['avatar'] = null;
check($portal->avatar('42', $ticket) === null, 'Missing avatar rejected');
$image = '<svg></svg>';
rejects(fn() => $portal->logo($logo));
rejects(fn() => $portal->logo('https://outside.example.org/logo.png'));

foreach (['http://portal.example.org/', 'https://127.0.0.1/', 'https://[::1]/', 'https://user@portal.example.org/',
          'https://portal.example.org:8080/', $issuer . '#test', $issuer . '&api=v1'] as $url) {
    rejects(fn() => new Portal($url, $client, $secret, $transport));
}
foreach (['issuer' => 'https://other.example.org/', 'version' => 2,
          'exchange_endpoint' => 'https://other.example.org/?api=v1/exchange',
          'avatar_endpoint' => 'https://portal.example.org/other/index.php?tenant=test&api=v1/avatar',
          'accounts_endpoint' => 'https://portal.example.org/produktion/index.php?tenant=other&api=v1/accounts'] as $k => $v) {
    $responses = $original;
    $responses['v1'][$k] = $v;
    $before = count($calls);
    rejects(fn() => $newPortal()->verify($callback));
    check(count($calls) === $before + 1 && end($calls)[0] === 'v1', 'Sent key despite bad discovery');
}
$responses = $original;
rejects(fn() => $portal->verify('https://labels.example.org/portal-login'));
$responses['v1/connection']['branding']['header_color'] = 'red';
rejects(fn() => $portal->verify($callback));
$responses['v1/accounts']['accounts'][0]['is_admin'] = '1';
rejects(fn() => $portal->accounts());
$responses['v1/accounts']['accounts'] = [$account, $account];
rejects(fn() => $portal->accounts());
$responses['v1/accounts']['accounts'] = [['sub' => 42] + $account];
rejects(fn() => $portal->accounts());
$responses['v1/accounts']['accounts'] = [$account];
$responses['v1/accounts']['client_id'] = 'other';
rejects(fn() => $portal->accounts());
$responses['v1/accounts'] = '{bad json';
rejects(fn() => $portal->accounts());
foreach ([302, 401, 403, 503] as $status) {
    rejects(fn() => $portal->accounts(), $status);
}
echo "Portal API v1 OK\n";
