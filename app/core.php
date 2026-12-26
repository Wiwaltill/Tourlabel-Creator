<?php
declare(strict_types=1);

require_once __DIR__ . '/Cases.php';
require_once __DIR__ . '/Portal.php';

const APP_NAME = 'Tourlabel Creator';
const ROLES = ['admin' => 'Admin', 'user' => 'Nutzer', 'freelancer' => 'Freelancer'];
const THEMES = ['system' => 'System', 'light' => 'Hell', 'dark' => 'Dunkel'];
const DEFAULT_BRAND = [
    'company_name' => '', 'primary_color' => '#0d6efd', 'header_color' => '#0d6efd', 'theme' => 'system',
];
const DB_FILE = __DIR__ . '/../storage/tourlabels.sqlite';
require_once __DIR__.'/portal-updater/maintenance.php';
PortalSuiteUpdater\maintenance(dirname(DB_FILE).'/.portal-updater', in_array($_GET['page']??'', ['updates','login','portal-login'], true) || ($_POST['action']??'')==='login' || isset($_GET['local']), 'index.php?page=updates');
if(PHP_SAPI!=='cli' && is_file(__DIR__.'/portal-updater'.'/cleanup.php') && is_file(__DIR__.'/portal-updater'.'/program-files.php'))try{
    require_once __DIR__.'/portal-updater'.'/cleanup.php';
    \PortalSuiteMaintenance\Cleanup::register(['root'=>dirname(__DIR__),'webroot'=>dirname(__DIR__).'/public','state'=>dirname(DB_FILE).'/.portal-updater','protected_roots'=>[]]);
}catch(\Throwable $ignored){}

const IMAGE_MAX_BYTES = 5 * 1024 * 1024;

function esc(string|int $text): string
{
    return htmlspecialchars((string)$text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function value(array $data, string $key): string
{
    return is_string($data[$key] ?? null) ? trim($data[$key]) : '';
}

function rawPost(string $key): string
{
    return is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
}

function shortText(string $text, string $label, int $max = 120): string
{
    if ($text === '' || !mb_check_encoding($text, 'UTF-8') || mb_strlen($text, 'UTF-8') > $max
        || preg_match('/[\x00-\x1f\x7f]/', $text)) {
        throw new DomainException("Bitte prüfe das Feld „{$label}“ (1 bis $max Zeichen).");
    }
    return $text;
}

function secureRequest(): bool
{
    return !empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off';
}

function requestBase(): string
{
    $scheme = secureRequest() ? 'https://' : 'http://';
    return $scheme . ($_SERVER['HTTP_HOST'] ?? '') . rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php'), '/');
}

function startWeb(): void
{
    ini_set('display_errors', '0');
    umask(0077);
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer');
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; object-src 'none'");
    if (!secureRequest() && !(PHP_SAPI === 'cli-server' && in_array($_SERVER['REMOTE_ADDR'], ['127.0.0.1', '::1'], true))) {
        http_response_code(403);
        exit('Bitte öffne Tourlabel Creator über HTTPS.');
    }
    session_name('tourlabels_' . substr(hash('sha256', __DIR__), 0, 12));
    session_start([
        'use_strict_mode' => 1, 'cookie_secure' => secureRequest(), 'cookie_httponly' => true,
        'cookie_samesite' => 'Lax', 'cookie_path' => rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/',
        'gc_maxlifetime' => 28800,
    ]);
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !(($_GET['page']??'')==='portal-login' && isset($_POST['SAMLResponse'])) && !hash_equals($_SESSION['csrf'], rawPost('csrf'))) {
        http_response_code(403);
        exit('Die Sitzung ist abgelaufen oder die Datei ist zu groß. Bitte lade die Seite neu.');
    }
}

function redirect(string $target = 'index.php', string $message = '', string $level = 'success'): never
{
    if ($message !== '') {
        $_SESSION['flash'] = [$message, $level];
    }
    header('Location: ' . $target, true, 303);
    exit;
}

function dbOpen(string $path = DB_FILE): PDO
{
    $db = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $db->exec('PRAGMA foreign_keys = ON');
    $db->exec('PRAGMA busy_timeout = 5000');
    return $db;
}

function query(PDO $db, string $sql, array $params = []): PDOStatement
{
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function setting(PDO $db, string $key, mixed $fallback = null): mixed
{
    $val = query($db, 'SELECT value FROM settings WHERE key=?', [$key])->fetchColumn();
    return $val === false ? $fallback : json_decode($val, true, flags: JSON_THROW_ON_ERROR);
}

function storeSetting(PDO $db, string $key, mixed $value): void
{
    query($db, 'INSERT OR REPLACE INTO settings(key,value) VALUES (?,?)', [$key, json_encode($value, JSON_THROW_ON_ERROR)]);
}

function initialize(PDO $db, string $base, string $company, string $name, string $email, string $password): void
{
    $db->exec(<<<'SQL'
        CREATE TABLE settings(key TEXT PRIMARY KEY, value TEXT NOT NULL);
        CREATE TABLE images(key TEXT PRIMARY KEY, data BLOB NOT NULL);
        CREATE TABLE users(
            id INTEGER PRIMARY KEY,
            name TEXT NOT NULL,
            email TEXT UNIQUE COLLATE NOCASE,
            password_hash TEXT,
            role TEXT NOT NULL CHECK(role IN ('admin','user','freelancer')),
            active INTEGER NOT NULL DEFAULT 1,
            revision INTEGER NOT NULL DEFAULT 1,
            issuer TEXT, subject TEXT, username TEXT,
            UNIQUE(issuer,subject)
        );
        CREATE TABLE attempts(ip TEXT NOT NULL, stamp INTEGER NOT NULL);
        CREATE INDEX attempts_stamp ON attempts(stamp);
        SQL);
    Cases::install($db);
    storeSetting($db, 'base', $base);
    storeSetting($db, 'local_brand', ['company_name' => shortText($company, 'Firma')] + DEFAULT_BRAND);
    addLocalUser($db, $name, $email, $password, 'admin');
}

function installApp(): void
{
    $base = requestBase();
    if (!filter_var($base, FILTER_VALIDATE_URL) || preg_match('/[?#@\\\\]/', $base)) {
        throw new DomainException('Bitte prüfe die Adresse der Installation.');
    }
    if (!hash_equals(rawPost('password'), rawPost('repeat'))) {
        throw new DomainException('Die Passwörter stimmen nicht überein.');
    }
    // Keep an incomplete database private, even if a second installer submits at the same time.
    $lock = fopen(DB_FILE . '.setup-lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX)) {
        throw new DomainException('Bitte prüfe die Schreibrechte für storage/.');
    }
    $temp = DB_FILE . '.' . bin2hex(random_bytes(10));
    try {
        clearstatcache(true, DB_FILE);
        if (file_exists(DB_FILE) || is_link(DB_FILE)) {
            throw new DomainException('Diese Installation ist bereits eingerichtet.');
        }
        $db = dbOpen($temp);
        initialize($db, $base, value($_POST, 'company_name'), value($_POST, 'name'), value($_POST, 'email'), rawPost('password'));
        $db = null;
        if (!rename($temp, DB_FILE)) {
            throw new DomainException('Die Datenbank konnte nicht gespeichert werden.');
        }
    } finally {
        fclose($lock);
        if (is_file($temp)) {
            unlink($temp);
        }
    }
}

function uploaded(string $key): ?string
{
    $file = $_FILES[$key] ?? null;
    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] === UPLOAD_ERR_INI_SIZE) {
        throw new DomainException('Das Bild überschreitet das Uploadlimit des Webservers (' . ini_get('upload_max_filesize') . ').');
    }
    if ($file['error'] === UPLOAD_ERR_FORM_SIZE || $file['size'] > IMAGE_MAX_BYTES) {
        throw new DomainException('Die Bilddatei darf beim Hochladen höchstens 5 MiB groß sein.');
    }
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] < 1 || !is_uploaded_file($file['tmp_name'])) {
        throw new DomainException('Upload fehlgeschlagen. Bitte wähle das Bild erneut aus.');
    }
    $bytes = file_get_contents($file['tmp_name']);
    if ($bytes === false) {
        throw new DomainException('Die Datei ist nicht lesbar.');
    }
    return $bytes;
}

function imageType(string $bytes, string $key = ''): string
{
    if (strlen($bytes) > IMAGE_MAX_BYTES) {
        throw new DomainException('Die Bilddatei darf beim Hochladen höchstens 5 MiB groß sein.');
    }
    $info = @getimagesizefromstring($bytes);
    if (!$info || !in_array($info['mime'], ['image/png','image/jpeg','image/webp'], true) || min($info[0], $info[1]) < 1) {
        throw new DomainException('Bitte wähle ein gültiges Bild im Format PNG, JPEG oder WebP.');
    }
    [$width, $height] = $info;
    if (max($width, $height) > 8192) {
        throw new DomainException("Das Bild hat $width × $height Pixel. Pro Seite sind höchstens 8.192 Pixel möglich.");
    }
    // Only admin-supplied logos get the larger fallback when browser resizing is unavailable.
    $limit = in_array($key, ['local', 'print', 'owner'], true) ? 40 : 25;
    if ($width * $height > $limit * 1_000_000) {
        $mp = number_format($width * $height / 1_000_000, 1, ',', '.');
        throw new DomainException("Das Bild hat $width × $height Pixel ($mp Megapixel). Erlaubt sind bis zu $limit Megapixel.");
    }
    return $info['mime'];
}

function setImage(PDO $db, string $key, ?string $bytes): void
{
    if ($bytes === null) {
        query($db, 'DELETE FROM images WHERE key=?', [$key]);
        return;
    }
    imageType($bytes, $key);
    $write = $db->prepare('INSERT OR REPLACE INTO images(key,data) VALUES (?,?)');
    $write->bindValue(1, $key);
    $write->bindValue(2, $bytes, PDO::PARAM_LOB);
    $write->execute();
}

function sendImage(?string $bytes, string $key = ''): never
{
    if (!$bytes) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: ' . imageType($bytes, $key));
    header('Content-Length: ' . strlen($bytes));
    echo $bytes;
    exit;
}

function branding(PDO $db): array
{
    $portal = setting($db, 'portal');
    $source = !empty($portal['use_brand']) ? 'portal' : 'local';
    $local = setting($db, 'local_brand');
    $brand = setting($db, $source . '_brand', $local);
    $brand['company_name'] = $brand['company_name'] ?: $local['company_name'];
    $images = $db->query("SELECT key FROM images WHERE key IN ('portal','local','print')")->fetchAll(PDO::FETCH_COLUMN);
    $brand['logo'] = in_array($source, $images, true) ? $source : '';
    $brand['print_logo'] = in_array('print', $images, true) ? 'print' : $brand['logo'];
    $brand['print_owner'] = setting($db, 'print_owner', '') ?: $brand['company_name'];
    return $brand;
}

function saveBrand(PDO $db): void
{
    $brand = setting($db, 'local_brand');
    $local = empty(setting($db, 'portal')['use_brand']);
    if ($local) {
        $brand['company_name'] = shortText(value($_POST, 'company_name'), 'Firma');
        foreach (['primary_color', 'header_color'] as $key) {
            $brand[$key] = value($_POST, $key);
            if (!preg_match('/^#[a-f0-9]{6}$/iD', $brand[$key])) {
                throw new DomainException('Bitte wähle eine gültige Farbe.');
            }
        }
        $brand['theme'] = value($_POST, 'theme');
        if (!isset(THEMES[$brand['theme']])) {
            throw new DomainException('Ungültige Darstellung.');
        }
    }
    $owner = value($_POST, 'print_owner');
    $db->beginTransaction();
    storeSetting($db, 'local_brand', $brand);
    storeSetting($db, 'print_owner', $owner === '' ? '' : shortText($owner, 'Owner'));
    foreach ($local ? ['local', 'print'] : ['print'] as $key) {
        $bytes = uploaded($key);
        if ($bytes || isset($_POST['remove_' . $key])) {
            setImage($db, $key, $bytes);
        }
    }
    $db->commit();
}
