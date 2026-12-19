<?php
declare(strict_types=1);

namespace TourlabelPortalIntegration;

use Closure;
use DomainException;
use LogicException;
use Portal;
use ProductionPortal as Sso;
use RuntimeException;

// Optional interoperability test. Only source modules are used from the portal checkout.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
ini_set('zend.exception_ignore_args', '1');
$child = ($argv[1] ?? '') === '--api';
$root = $child ? $argv[2] : realpath(getenv('SSO_ROOT') ?: __DIR__ . '/../../sso');
if (!$root || !is_file($root . '/src/connected-api.php')) {
    echo "SKIP: Set SSO_ROOT to a Produktionsportal checkout.\n";
    exit(0);
}
require_once __DIR__ . '/../app/Portal.php';
foreach (['local', 'settings', 'profile', 'email', 'connected-services', 'connected-api'] as $module) {
    require_once $root . '/src/' . $module . '.php';
}

// connectedApi() exits after writing JSON. Run each request in a fresh CLI process.
if ($child) {
    $dir = getcwd();
    if (!preg_match('/\Atourlabel-sso-[0-9a-f]{32}\z/', basename($dir))) {
        exit(1);
    }
    [$url, $headers, $post] = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
    parse_str(parse_url($url, PHP_URL_QUERY), $_GET);
    parse_str($post ?? '', $_POST);
    $_SERVER['HTTPS'] = 'on';
    $_SERVER['REQUEST_METHOD'] = $post === null ? 'GET' : 'POST';
    unset($_SERVER['HTTP_X_PORTAL_KEY']);
    foreach ($headers as $header) {
        if (str_starts_with($header, 'X-Portal-Key: ')) {
            $_SERVER['HTTP_X_PORTAL_KEY'] = substr($header, strlen('X-Portal-Key: '));
        }
    }
    register_shutdown_function(static fn() => fwrite(STDERR, (string) http_response_code()));
    Sso\connectedApi($dir, $dir . '/test-config.php', $_GET['api']);
}

function check(bool $ok, string $test): void
{
    if (!$ok) {
        throw new LogicException($test);
    }
}

function denied(Closure $operation, int $status): void
{
    try {
        $operation();
    } catch (DomainException|RuntimeException $error) {
        check($error->getCode() === $status, 'Unexpected portal rejection');
        return;
    }
    throw new LogicException('An invalid grant was accepted');
}

umask(0077);
$dir = sys_get_temp_dir() . '/tourlabel-sso-' . bin2hex(random_bytes(16));
check(mkdir($dir, 0700), 'Could not create private test directory');
try {
    $config = [
        'portal_url' => 'https://portal.example.org/sso/index.php?tenant=test',
        'apps' => ['production-cloud' => ['url' => 'https://cloud.example.org/']],
    ];
    file_put_contents($dir . '/test-config.php', '<?php return ' . var_export($config, true) . ';');
    Sso\initializePortal($dir, 'alex', Sso\passwordHash(Sso\token()));
    $db = Sso\portalDb($dir);
    Sso\initializeConnectedServices($db);
    Sso\initializeProfiles($db);
    Sso\saveProfile($db, 1, ['first_name' => 'Alex', 'last_name' => 'Müller']);
    $avatar = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
    $db->prepare("UPDATE portal_profiles SET avatar=?, avatar_type='image/png' WHERE user_id=1")->execute([$avatar]);
    Sso\portalSettings($db);
    Sso\saveDesign($db, ['company_name' => 'Testbühne'] + Sso\defaultDesign(), []);
    $url = 'https://labels.example.org/tour/';
    $credentials = Sso\saveConnectedService($db, ['name' => 'Tourlabel Creator', 'url' => $url, 'icon' => 'box']);
    $id = $credentials['id'];
    $transport = static function (string $url, array $headers, ?string $post) use ($dir, $root): array {
        // Pass the request via stdin, never through command line arguments or logs.
        $process = proc_open([PHP_BINARY, __FILE__, '--api', $root],
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, $dir);
        check(is_resource($process), 'Cannot launch local API process');
        fwrite($pipes[0], json_encode([$url, $headers, $post], JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        $body = stream_get_contents($pipes[1]);
        $status = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        check(proc_close($process) === 0 && ctype_digit($status), 'Local API process failed');
        return [(int) $status, $body];
    };
    $_SESSION = [];
    $portal = new Portal($config['portal_url'], $id, $credentials['secret'], $transport);
    $brand = $portal->verify($url . 'portal-login');
    check($brand['company_name'] === 'Testbühne' && $portal->accounts() === [], 'Connection or initial access');
    parse_str(parse_url($portal->begin(), PHP_URL_QUERY), $params);
    check($params['tenant'] === 'test' && $params['client_id'] === $id && Sso\validToken($params['state'])
        && Sso\validToken($params['challenge']), 'Invalid login parameters');
    $request = [$id, $params['state'], $params['challenge'], time() + 600, Sso\connectedServiceCallback($db, $id)];
    denied(fn() => Sso\issueConnectedGrant($db, $request, 1), 403);
    Sso\saveConnectedServiceAccess($db, ['client_id' => $id, 'users' => ['1']]);
    $account = $portal->accounts()[0];
    check($account['sub'] === '1' && $account['is_admin'] && $account['name'] === 'Alex Müller', 'Account data');
    $code = Sso\issueConnectedGrant($db, $request, 1);
    $pending = $_SESSION;
    $identity = $portal->exchange($params['state'], $code);
    check($identity['sub'] === '1' && $identity['username'] === 'alex', 'Code exchange');
    $_SESSION = $pending; // Verify one-time consumption by the portal independently of client state.
    denied(fn() => $portal->exchange($params['state'], $code), 400);
    $ticket = $identity['services_ticket'];
    $links = $portal->services('1', $ticket);
    check(count($links) === 1 && $links[0]['name'] === 'Production Cloud', 'Service list');
    check($portal->avatar('1', $ticket) === $avatar, 'Profile picture');
    Sso\saveConnectedServiceAccess($db, ['client_id' => $id, 'users' => []]);
    check($portal->accounts() === [], 'Grant removal');
    denied(fn() => $portal->services('1', $ticket), 403);
    denied(fn() => $portal->avatar('1', $ticket), 403);
    Sso\changeConnectedServiceKey($db, $id, false);
    denied(fn() => $portal->accounts(), 401);
} finally {
    unset($db);
    foreach (glob($dir . '/*') as $file) {
        unlink($file);
    }
    rmdir($dir);
}
echo "Produktionsportal API integration OK\n";
