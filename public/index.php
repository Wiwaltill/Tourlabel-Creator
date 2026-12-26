<?php
declare(strict_types=1);
header('X-Robots-Tag: noindex, nofollow');

require_once __DIR__.'/../app/saml/SamlSp.php';
if(($_GET['page']??'')==='portal-login')PortalSuiteSaml\SamlSp::bridge();
require_once __DIR__ . '/../app/core.php';
require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/actions.php';
require_once __DIR__ . '/../app/layout.php';
require_once __DIR__ . '/../app/admin.php';
require_once __DIR__ . '/../app/editor.php';
require_once __DIR__ . '/../app/catalog.php';
require_once __DIR__ . '/../app/owners.php';
require_once __DIR__ . '/../app/import.php';

startWeb();
$page = value($_GET, 'page') ?: 'cases';
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$action = $post ? value($_POST, 'action') : '';
$json = in_array($action, [
    'save', 'numbered_names', 'archive', 'restore', 'delete', 'bulk_archive', 'bulk_restore', 'bulk_delete',
    'bulk_printed', 'bulk_unprinted', 'import_pdf', 'save_template', 'delete_template', 'create_owner_profile',
], true);

if (!file_exists(DB_FILE)) {
    $error = null;
    if ($post && $action === 'install') {
        try {
            installApp();
            clearLogin();
            redirect('index.php?page=login', 'Einrichtung abgeschlossen. Melde dich mit deinem Admin-Konto an.');
        } catch (Throwable $e) {
            $error = safeError($e);
            http_response_code(422);
        }
    }
    setupView($error);
    exit;
}
if ($page === 'install') {
    redirect();
}
if ($action === 'logout') {
    clearLogin();
    $_SESSION['portal_signed_out']=true;
    redirect('index.php?page=login');
}

try {
    $db = dbOpen();
    Cases::upgrade($db);
    $config = setting($db, 'portal', []);
    if(($_SERVER['HTTP_X_PORTAL_SESSION_CHECK']??'')==='1')$_SESSION['checked']=0;
    $user = currentUser($db, $config);
    if(($_SERVER['HTTP_X_PORTAL_SESSION_CHECK']??'')==='1'){header('Cache-Control: no-store');header('Content-Type: application/json');echo json_encode(['active'=>$user!==null,'sso'=>$user!==null&&$user['issuer']!==null]);exit;}
    if ($page === 'image') {
        deliverImage($db, $user, branding($db), value($_GET, 'key'));
    }
    if ($page === 'portal-login') {
        if (empty($config['enabled']) || !secureRequest()) {
            throw new DomainException('Die Portalanmeldung ist nicht aktiv oder HTTPS fehlt.');
        }
        if(!$post)unset($_SESSION['portal_signed_out']);
        $client = portalClient($config);
        if (!$post) {
            redirect($client->begin(setting($db,'base').'/portal-login'));
        }
        portalLogin($db, $config, $client, '', '');
        $return=PortalSuiteSaml\SamlSp::returnTarget($_SESSION['portal_return_to']??null,'index.php');unset($_SESSION['portal_return_to']);
        redirect($return);
    }
    if (!$user) {
        if ($json) {
            respond(['error' => 'Sitzung abgelaufen. Melde dich in einem zweiten Tab an und lade die Seite neu.'], 401);
        }
        if ($action === 'login' && empty($config['enabled'])) {
            localLogin($db, value($_POST, 'email'), rawPost('password'));
            redirect();
        }
        if (!empty($config['enabled']) && empty($_SESSION['portal_signed_out']) && !isset($_SESSION['flash'])) {
            $_SESSION['portal_return_to']=PortalSuiteSaml\SamlSp::returnTarget($_SERVER['REQUEST_URI']??null,'index.php');
            redirect('portal-login.php');
        }
        loginView(branding($db), $config);
        exit;
    }
    if($page==='system')require __DIR__.'/../app/portal-pairing-adapter.php';
    $cases = new Cases($db, $user);
    if ($post && $page !== 'updates') {
        handlePost($db, $cases, $user, $config, $action);
    }
    if ($page === 'login') {
        redirect();
    }
    if (in_array($page, ['team','system','import','updates'], true) && $user['role'] !== 'admin') {
        throw new DomainException('Diese Seite ist nur für Administratoren verfügbar.');
    }
    $user['avatar'] = $user['issuer'] !== null
        ? !empty($_SESSION['avatar'])
        : (bool)query($db, 'SELECT 1 FROM images WHERE key=?', ['avatar' . $user['id']])->fetchColumn();
    $titles = ['cases'=>'Cases', 'archive'=>'Archiv', 'team'=>'Team', 'system'=>'System', 'profile'=>'Profil',
        'share'=>'Freigaben', 'import'=>'PDF importieren', 'updates'=>'Updates'];
    if (!isset($titles[$page])) {
        redirect();
    }
    if ($page === 'share') {
        $case = $cases->get((int)value($_GET, 'case'));
        $grants = $cases->grants($case['id']);
        if ($case['archived']) {
            throw new DomainException('Reaktiviere das Case vor dem Bearbeiten der Freigaben.');
        }
    }
    if ($config) {
        $directory = in_array($page, ['team', 'share'], true);
        refreshPortal($db, $config, $directory && ($_SERVER['HTTP_X_DIRECTORY_REFRESH'] ?? '') !== 'poll');
    }
    $brand = branding($db);
    if ($page === 'updates') { require __DIR__.'/../app/updater.php'; exit; }
    ob_start();
    top($titles[$page], $page, $brand, $user, $config);
    match ($page) {
        'team' => teamView($db, $config, $user['id']),
        'system' => systemView($db, $brand, $config),
        'profile' => profileView($user, $config, $db),
        'share' => sharingView($db, $case, $grants),
        'import' => importView($db, $brand),
        default => editorView($cases->listing($page === 'archive'), $brand, $page === 'archive',
            $user['role'] === 'admin', itemCatalog($db), ownerProfiles($db)),
    };
    bottom();
    ob_end_flush();
} catch (Throwable $error) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    $message = safeError($error);
    if ($json) {
        respond(['error' => $message], 422);
    }
    if (($post && $page !== 'updates') || $page === 'portal-login' || $page === 'share') {
        $target = match (true) {
            $action === 'login', $page === 'portal-login' => 'index.php?page=login&local=1',
            $page === 'team', $page === 'system', $page === 'profile' => 'index.php?page=' . $page,
            default => 'index.php',
        };
        redirect($target, $message, 'danger');
    }
    if (ob_get_level()) {
        ob_clean();
    }
    http_response_code($error instanceof DomainException ? 403 : 500);
    top('Fehler', 'error');
    echo '<div class="alert alert-danger" role="alert">' . esc($message) . '</div><a href="index.php">Zurück zur Startseite</a>';
    bottom();
}
