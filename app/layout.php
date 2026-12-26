<?php
declare(strict_types=1);

function csrf(string $action): void
{
    echo '<input type="hidden" name="csrf" value="' . esc($_SESSION['csrf']) . '">';
    echo '<input type="hidden" name="action" value="' . esc($action) . '">';
}

function options(array $list, string $selected): void
{
    foreach ($list as $key => $title) {
        echo '<option value="' . esc($key) . '"' . ($key === $selected ? ' selected' : '') . '>' . esc($title) . '</option>';
    }
}

function icon(string $name): string
{
    return '<i class="bi bi-' . esc($name) . '" aria-hidden="true"></i>';
}

function imageUrl(string $key): string
{
    return $key === '' ? '' : 'index.php?page=image&key=' . rawurlencode($key);
}

function ink(string $hex): string
{
    $rgb = array_map(fn($v) => hexdec($v) / 255, str_split(substr($hex, 1), 2));
    $linear = array_map(fn($v) => $v <= .04045 ? $v / 12.92 : (($v + .055) / 1.055) ** 2.4, $rgb);
    $luminance = .2126 * $linear[0] + .7152 * $linear[1] + .0722 * $linear[2];
    return 1.05 / ($luminance + .05) >= 4.5 ? '#ffffff' : '#111111';
}

function themeMenu(): void { ?>
<div class="dropdown">
    <button class="nav-link dropdown-toggle" type="button" data-bs-toggle="dropdown" data-theme-toggle aria-label="Darstellung" title="Darstellung wählen">
        <?php foreach (['system'=>'circle-half','light'=>'sun','dark'=>'moon-stars'] as $mode=>$icon): ?>
            <span data-theme-current-icon="<?= $mode ?>" hidden><?= icon($icon) ?></span>
        <?php endforeach ?>
        <span class="d-xl-none" data-theme-current-label></span>
    </button>
    <div class="dropdown-menu dropdown-menu-end">
        <?php foreach (THEMES as $mode=>$title): ?>
            <button type="button" class="dropdown-item" data-theme="<?= $mode ?>"><?= icon(['system'=>'circle-half','light'=>'sun','dark'=>'moon-stars'][$mode]) ?> <?= $title ?></button>
        <?php endforeach ?>
    </div>
</div>
<?php }

function servicesMenu(array $config): void {
    $symbols = ['bolt'=>'lightning-charge-fill', 'cloud'=>'cloud-fill', 'users'=>'people-fill', 'calendar'=>'calendar3',
        'folder'=>'folder-fill', 'film'=>'film', 'music'=>'music-note-beamed', 'lightbulb'=>'lightbulb-fill',
        'microphone'=>'mic-fill', 'plug'=>'plug-fill', 'server'=>'server', 'toolbox'=>'tools', 'tv'=>'tv-fill',
        'school'=>'building-fill', 'exclamation-triangle'=>'exclamation-triangle-fill', 'box'=>'box-seam-fill', 'link'=>'link-45deg'];
    ?>
    <div class="dropdown">
        <button type="button" class="nav-link dropdown-toggle" data-bs-toggle="dropdown"><?= icon('grid-3x3-gap-fill') ?> Dienste</button>
        <div class="dropdown-menu dropdown-menu-end portal-services-menu" aria-label="Dienste">
            <a class="dropdown-item" href="<?= esc($config['issuer']) ?>" target="_blank" rel="noopener noreferrer"><?= icon('house-door') ?> Produktionsportal</a>
            <?php if (!empty($_SESSION['services'])): ?><hr class="dropdown-divider"><?php endif ?>
            <?php foreach ($_SESSION['services'] ?? [] as $link): ?>
                <a class="dropdown-item" href="<?= esc($link['url']) ?>" target="_blank" rel="noopener noreferrer"><?= icon($symbols[$link['icon']] ?? 'globe') ?><span dir="auto"><?= esc($link['name']) ?></span></a>
            <?php endforeach ?>
        </div>
    </div>
<?php }

function top(string $title, string $page, array $brand = DEFAULT_BRAND, ?array $user = null, array $config = []): void {
    $editor = in_array($page, ['cases', 'archive'], true);
    $links = ['cases'=>['box-seam','Cases'], 'archive'=>['archive','Archiv']];
    $admin = ($user['role'] ?? '') === 'admin';
    if ($admin) $links['team'] = ['person-gear', 'Team'];
    $accent = $brand['primary_color'];
    $header = $brand['header_color'];
    $name = ($brand['company_name'] !== '' ? $brand['company_name'] . ' · ' : '') . APP_NAME;
    $documentTitle = ($title !== '' && $title !== APP_NAME ? $title . ' · ' : '') . APP_NAME . ($brand['company_name'] !== '' ? ' · ' . $brand['company_name'] : '');
    ?>
<!doctype html>
<html lang="de" data-theme-default="<?= esc($brand['theme']) ?>">
<head><?php if($user&&$user['issuer']!==null&&!empty($config['enabled'])): ?><meta name="portal-session-watch" content="1"><script src="assets/session-watch.js?v=<?= filemtime(__DIR__.'/../public/assets/session-watch.js') ?>" defer></script><?php endif ?><link rel="stylesheet" href="assets/suite-ui.css?v=<?= filemtime(__DIR__.'/../public/assets/suite-ui.css') ?>"><script src="assets/suite-ui.js?v=<?= filemtime(__DIR__.'/../public/assets/suite-ui.js') ?>" defer></script><link rel="stylesheet" href="assets/password-visibility.css?v=2"><script src="assets/password-visibility.js?v=2" defer></script>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= esc($documentTitle) ?></title>
    <script src="assets/theme.js"></script>
    <link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="assets/vendor/bootstrap-icons/bootstrap-icons.css">
    <link rel="stylesheet" href="assets/app.css?v=<?= filemtime(__DIR__ . '/../public/assets/app.css') ?>">
    <link rel="icon" href="assets/tourlabel.svg">
    <style>:root {
        --brand: <?= esc($accent) ?>;
        --brand-ink: <?= ink($accent) ?>;
        --brand-rgb: <?= implode(',', array_map('hexdec',str_split(substr($accent,1),2))) ?>;
        --header: <?= esc($header) ?>;
        --header-ink: <?= ink($header) ?>;
    }</style>
    <script defer src="assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
    <script defer src="assets/app.js?v=<?= filemtime(__DIR__ . '/../public/assets/app.js') ?>"></script>
    <?php if ($editor): ?>
        <script defer src="assets/vendor/jspdf/jspdf.umd.min.js"></script>
        <script type="module" src="assets/editor.mjs?v=<?= filemtime(__DIR__ . '/../public/assets/editor.mjs') ?>"></script>
    <?php elseif ($page === 'import'): ?>
        <script type="module" src="assets/import.mjs?v=<?= filemtime(__DIR__ . '/../public/assets/import.mjs') ?>"></script>
    <?php elseif (in_array($page, ['team', 'share'], true) && !empty($config['enabled'])): ?>
        <script type="module" src="assets/portal-directory.mjs?v=<?= filemtime(__DIR__ . '/../public/assets/portal-directory.mjs') ?>"></script>
    <?php endif ?>
    <?php if ($page === 'system' || ($admin && $page === 'cases')): ?>
        <script type="module" src="assets/logo-upload.mjs?v=<?= filemtime(__DIR__ . '/../public/assets/logo-upload.mjs') ?>"></script>
    <?php endif ?>
</head>
<body class="bg-body-tertiary d-flex flex-column min-vh-100">
<a class="visually-hidden-focusable p-2" href="#content">Zum Inhalt</a>
<nav class="navbar navbar-expand-xl shadow-sm sticky-top" aria-label="Hauptnavigation">
    <div class="container-xxl">
        <a class="navbar-brand suite-brand" href="index.php">
            <?php require_once __DIR__.'/portal-updater/brand.php'; PortalSuiteUi\brand($brand['company_name'],!empty($brand['logo'])?imageUrl($brand['logo']):'',APP_NAME,'assets/tourlabel.svg'); ?>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavbar" aria-controls="mainNavbar" aria-expanded="false" aria-label="Navigation öffnen"><?= icon('list') ?></button>
        <div class="collapse navbar-collapse" id="mainNavbar">
            <?php if ($user): ?>
                <div class="navbar-nav me-auto">
                    <?php foreach ($links as $key=>[$symbol, $text]): ?>
                        <a class="nav-link<?= $key === $page ? ' active' : '' ?>" <?= $key === $page ? 'aria-current="page"' : '' ?> href="index.php?page=<?= $key ?>"><?= icon($symbol) ?><?= $text ?></a>
                    <?php endforeach ?>
                </div>
            <?php endif ?>
            <div class="navbar-nav ms-auto align-items-xl-center gap-xl-2">
                <?php if ($admin): ?><a href="index.php?page=system" class="nav-link<?= $page === 'system' ? ' active' : '' ?>"><?= icon('gear') ?>System</a><?php endif ?>
                <?php if ($user && !empty($config['enabled'])) servicesMenu($config) ?>
                <?php themeMenu() ?>
                <?php if ($user): ?>
                    <a href="index.php?page=profile" class="nav-link<?= $page === 'profile' ? ' active' : '' ?>" title="<?= esc($user['name']) ?>">
                        <?php if ($user['avatar']): ?><img class="avatar" alt="" src="<?= esc(imageUrl('avatar')) ?>"><?php else: ?><span class="avatar"><?= esc(mb_strtoupper(mb_substr($user['name'], 0, 1))) ?></span><?php endif ?>
                        Profil
                    </a>
                    <form method="post"><?php csrf('logout') ?><button type="submit" class="nav-link" title="Abmelden" aria-label="Abmelden"><?= icon('box-arrow-right') ?><span class="d-xl-none">Abmelden</span></button></form>
                <?php endif ?>
            </div>
        </div>
    </div>
</nav>
<main id="content" class="container-xxl flex-grow-1 py-4<?= $editor ? '' : ' narrow' ?>">
    <?php if (isset($_SESSION['flash'])):
        [$message, $level] = $_SESSION['flash'];
        unset($_SESSION['flash']); ?>
        <div role="alert" class="alert alert-<?= esc($level) ?> alert-dismissible"><?= esc($message) ?><button class="btn-close" data-bs-dismiss="alert" aria-label="Schließen"></button></div>
    <?php endif ?>
<?php }

function bottom(): void { global $user; ?>
</main>
<?php require_once __DIR__.'/portal-updater/footer.php'; \PortalSuiteUi\footer(APP_NAME,'Wiwaltill/Tourlabel-Creator',($user['role']??'')==='admin'?'index.php?page=updates':null); ?>
</body>
</html>
<?php }

function setupView(?string $error): void {
    $checks = [
        'PHP 8.2 oder neuer' => PHP_VERSION_ID >= 80200,
        'PDO SQLite' => extension_loaded('pdo_sqlite'),
        'Mehrbyte-Zeichen (mbstring)' => extension_loaded('mbstring'),
        'Privater Speicher beschreibbar' => is_writable(dirname(DB_FILE)),
    ];
    $sso = function_exists('curl_init') && function_exists('dns_get_record') && secureRequest();
    top('Einrichtung', 'install'); ?>
    <h1 class="h3 mb-4">Tourlabel Creator einrichten</h1>
    <div class="row g-4 align-items-start">
        <section class="col-md-5">
            <div class="card card-body">
                <h2 class="h5 mb-3">Serverprüfung</h2>
                <ul class="list-unstyled vstack gap-3 mb-0">
                    <?php foreach ($checks as $text => $ok): ?>
                        <li><span class="badge <?= $ok ? 'text-bg-success' : 'text-bg-danger' ?>"><?= $ok ? 'Bereit' : 'Fehlt' ?></span> <?= esc($text) ?></li>
                    <?php endforeach ?>
                    <li><span class="badge <?= $sso ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= $sso ? 'Bereit' : 'Optional' ?></span> HTTPS, cURL und DNS für SSO</li>
                </ul>
                <hr>
                <p class="mb-0 small text-body-secondary">Die Installation legt eine private SQLite-Datenbank in <code>storage/</code> an. Das Produktionsportal kannst du später unter „System“ verbinden.</p>
            </div>
        </section>
        <section class="col-md-7">
            <div class="card card-body">
                <h2 class="h5 mb-3">Firma und erster Admin</h2>
                <?php if ($error): ?><div class="alert alert-danger" role="alert"><?= esc($error) ?></div><?php endif ?>
                <form method="post" action="install.php"><?php csrf('install') ?>
                    <fieldset class="vstack gap-3" <?= in_array(false, $checks, true) ? 'disabled' : '' ?>>
                        <label>Firmenname<input class="form-control" name="company_name" autocomplete="organization" value="<?= esc(value($_POST,'company_name')) ?>" required maxlength="120"><span class="form-text">Erscheint als „Owner“ auf den Labels.</span></label>
                        <label>Dein Name<input class="form-control" name="name" autocomplete="name" required maxlength="120" value="<?= esc(value($_POST,'name')) ?>"></label>
                        <label>E-Mail<input type="email" name="email" class="form-control" autocomplete="username" required maxlength="190" value="<?= esc(value($_POST,'email')) ?>"></label>
                        <label>Passwort<input type="password" name="password" class="form-control" required minlength="12" maxlength="72" autocomplete="new-password"><span class="form-text">Mindestens 12 Zeichen</span></label>
                        <label>Passwort wiederholen<input type="password" name="repeat" class="form-control" required minlength="12" maxlength="72" autocomplete="new-password"></label>
                        <button class="btn btn-primary align-self-start"><?= icon('check-lg') ?> Installation abschließen</button>
                    </fieldset>
                </form>
            </div>
        </section>
    </div>
    <?php bottom();
}

function loginView(array $brand, array $config): void {
    if(isset($_GET['login']))unset($_SESSION['portal_signed_out']);
    require_once __DIR__.'/saml/AuthUi.php';
    top('Anmelden', 'login', $brand); ?>
    <div class="card card-body mx-auto my-md-5 login suite-auth shadow-sm">
        <?php if(!empty($_SESSION['portal_signed_out'])): PortalSuiteUi\AuthUi::logoutPanel(!empty($config['enabled'])?'portal-login.php':'index.php?page=login&login=1',!empty($config['enabled'])?$config['issuer']:null); else: ?>
        <?php PortalSuiteUi\AuthUi::heading('Anmelden','Melde dich mit deinem persönlichen Zugang an.'); ?>
        <?php if (!empty($config['enabled'])): ?>
            <a href="portal-login.php" class="btn btn-primary"><?= icon('box-arrow-in-right') ?> Mit dem Produktionsportal anmelden</a>
        <?php endif ?>
        <?php if(empty($config['enabled'])): ?><form method="post" class="vstack gap-3" action="index.php?page=login"><?php csrf('login') ?>
            <label>Benutzername oder E-Mail<input class="form-control" type="text" name="email" value="<?= esc(value($_POST,'email')) ?>" autocomplete="username" autocapitalize="none" spellcheck="false" required maxlength="190" autofocus></label>
            <label>Passwort<input type="password" class="form-control" name="password" required autocomplete="current-password"></label>
            <button class="btn <?= !empty($config['enabled']) ? 'btn-outline-secondary' : 'btn-primary' ?>">Anmelden</button>
        </form><?php endif ?>
        <?php endif ?>
    </div>
    <?php bottom();
}
